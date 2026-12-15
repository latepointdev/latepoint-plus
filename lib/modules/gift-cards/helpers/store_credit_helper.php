<?php
/**
 * Store credit and cashback.
 *
 * A customer's store credit is one special gift card (kind "credit") that is never
 * used up and never expires, so it uses exactly the same ledger, checkout and
 * refund code as gift cards.
 *
 * @package LatePointPlus
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class OsStoreCreditHelper {

	public static function init_hooks() {
		// A payment is the moment an order can become fully paid; an order update can too.
		add_action( 'latepoint_transaction_created', array( __CLASS__, 'on_transaction_created' ), 30 );
		add_action( 'latepoint_order_updated', array( __CLASS__, 'on_order_updated' ), 30, 2 );
	}

	/**
	 * Percentage of money paid that comes back as store credit (0 = off).
	 *
	 * @return float
	 */
	public static function get_cashback_percent() {
		return max( 0, min( 100, round( floatval( get_option( 'latepoint_plus_cashback_percent', 0 ) ), 2 ) ) );
	}

	/**
	 * The customer's store credit account.
	 *
	 * @param int  $customer_id Customer.
	 * @param bool $create      Create it when missing.
	 * @return OsGiftCardModel|null
	 */
	public static function get_account( $customer_id, $create = false ) {
		$customer_id = intval( $customer_id );
		if ( $customer_id < 1 ) {
			return null;
		}

		$account = self::find_account( $customer_id );
		if ( $account || ! $create ) {
			return $account;
		}

		$account                  = new OsGiftCardModel();
		$account->code            = OsGiftCardsHelper::generate_unique_code( 'CREDIT' );
		$account->name            = __( 'Store credit', 'latepoint-plus' );
		$account->kind            = 'credit';
		$account->customer_id     = $customer_id;
		$account->initial_balance = 0;
		$account->current_balance = 0;
		$account->status          = LATEPOINT_GIFT_CARD_STATUS_ACTIVE;
		if ( ! $account->save( false, true ) ) {
			return null;
		}

		// If two requests made an account at the same moment, the oldest one wins.
		$oldest = self::find_account( $customer_id );
		if ( $oldest && intval( $oldest->id ) !== intval( $account->id ) ) {
			$account->delete();
			return $oldest;
		}

		return $account;
	}

	private static function find_account( $customer_id ) {
		$query   = new OsGiftCardModel();
		$account = $query->where( array( 'customer_id' => $customer_id, 'kind' => 'credit' ) )->order_by( 'id asc' )->set_limit( 1 )->get_results_as_models();

		return ( $account && $account->id ) ? $account : null;
	}

	public static function get_balance( $customer_id ) {
		$account = self::get_account( $customer_id );

		return $account ? floatval( $account->current_balance ) : 0.0;
	}

	/**
	 * Put money on a customer's credit account.
	 *
	 * @param int    $customer_id Customer.
	 * @param float  $amount      Amount (> 0).
	 * @param string $type        Ledger type.
	 * @param int    $order_id    Related order.
	 * @param string $notes       Ledger note.
	 * @return bool
	 */
	public static function add_credit( $customer_id, $amount, $type = LATEPOINT_GIFT_CARD_TRANSACTION_ADJUSTMENT, $order_id = null, $notes = '' ) {
		$amount  = round( floatval( $amount ), 2 );
		$account = self::get_account( $customer_id, true );
		if ( $amount <= 0 || ! $account ) {
			return false;
		}
		if ( $account->add_balance( $amount, $type, $order_id, $customer_id, $notes ) ) {
			// Keep "value" meaningful: the total ever put on the account.
			global $wpdb;
			$wpdb->query( $wpdb->prepare( 'UPDATE ' . LATEPOINT_TABLE_GIFT_CARDS . ' SET initial_balance = initial_balance + %f WHERE id = %d', $amount, $account->id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
			return true;
		}

		return false;
	}

	/**
	 * Sum of all store credit balances.
	 *
	 * @return float
	 */
	public static function get_total_credit() {
		global $wpdb;

		return floatval( $wpdb->get_var( 'SELECT SUM(current_balance) FROM ' . LATEPOINT_TABLE_GIFT_CARDS . " WHERE kind = 'credit'" ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
	}

	// -- Cashback -----------------------------------------------------------

	public static function on_transaction_created( $transaction ) {
		if ( ! empty( $transaction->order_id ) ) {
			self::sync_order( new OsOrderModel( $transaction->order_id ) );
		}
	}

	public static function on_order_updated( $order, $old_order = null ) {
		self::sync_order( $order );
	}

	/**
	 * Real money (not gift cards or store credit) an order has taken, net of refunds.
	 *
	 * @param int $order_id Order.
	 * @return float
	 */
	public static function get_money_paid( $order_id ) {
		global $wpdb;
		$sum = $wpdb->get_var(
			$wpdb->prepare(
				'SELECT SUM(amount) FROM ' . LATEPOINT_TABLE_TRANSACTIONS . " WHERE order_id = %d AND status = %s AND processor <> 'gift_card'", // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
				$order_id,
				LATEPOINT_TRANSACTION_STATUS_SUCCEEDED
			)
		);

		return max( 0, round( floatval( $sum ), 4 ) );
	}

	/**
	 * Cashback already given for an order, minus what was taken back.
	 */
	private static function get_cashback_given( $order_id ) {
		global $wpdb;
		$table = LATEPOINT_TABLE_GIFT_CARD_TRANSACTIONS;
		$row   = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT SUM(CASE WHEN transaction_type = %s THEN amount WHEN transaction_type = %s THEN -amount ELSE 0 END) AS net FROM {$table} WHERE order_id = %d", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				LATEPOINT_GIFT_CARD_TRANSACTION_LOYALTY,
				LATEPOINT_GIFT_CARD_TRANSACTION_LOYALTY_REVERSAL,
				$order_id
			)
		);

		return $row ? round( floatval( $row->net ), 4 ) : 0.0;
	}

	/**
	 * Bring an order's cashback in line with what it has really paid.
	 *
	 * The rule is "cashback = percent of real money paid, once the order is paid in
	 * full, and none for cancelled orders". Because it is a comparison with what has
	 * already been given, running it twice never pays twice.
	 *
	 * @param OsOrderModel $order Order.
	 */
	public static function sync_order( $order ) {
		$percent = self::get_cashback_percent();
		if ( $percent <= 0 || ! $order || empty( $order->id ) || empty( $order->customer_id ) ) {
			return;
		}
		// Buying a gift card earns nothing; that would be a way to print money.
		if ( class_exists( 'OsGiftCardSalesHelper' ) && OsGiftCardSalesHelper::is_sale_order( $order->id ) ) {
			return;
		}

		$given = self::get_cashback_given( $order->id );

		$paid_in_full = floatval( $order->total ) > 0 && round( $order->get_total_amount_paid_from_transactions(), 2 ) >= round( floatval( $order->total ), 2 );
		$cancelled    = defined( 'LATEPOINT_ORDER_STATUS_CANCELLED' ) && LATEPOINT_ORDER_STATUS_CANCELLED === $order->status;
		$target       = ( $paid_in_full && ! $cancelled ) ? round( self::get_money_paid( $order->id ) * $percent / 100, 2 ) : 0.0;
		$difference   = round( $target - $given, 2 );

		if ( $difference >= 0.01 ) {
			self::add_credit(
				$order->customer_id,
				$difference,
				LATEPOINT_GIFT_CARD_TRANSACTION_LOYALTY,
				$order->id,
				/* translators: %s: order confirmation code */
				sprintf( __( 'Cashback on order %s', 'latepoint-plus' ), $order->confirmation_code )
			);
		} elseif ( $difference <= -0.01 ) {
			// Take back at most what is still there.
			$account = self::get_account( $order->customer_id );
			if ( $account ) {
				$account->deduct_balance(
					abs( $difference ),
					$order->id,
					$order->customer_id,
					/* translators: %s: order confirmation code */
					sprintf( __( 'Cashback reversed for order %s', 'latepoint-plus' ), $order->confirmation_code )
				);
				self::mark_last_charge_as_reversal( $account->id, $order->id );
			}
		}
	}

	/**
	 * deduct_balance() writes a "charge"; relabel it so the cashback ledger balances.
	 */
	private static function mark_last_charge_as_reversal( $card_id, $order_id ) {
		global $wpdb;
		$table = LATEPOINT_TABLE_GIFT_CARD_TRANSACTIONS;
		$id    = $wpdb->get_var(
			$wpdb->prepare(
				"SELECT id FROM {$table} WHERE gift_card_id = %d AND order_id = %d AND transaction_type = %s ORDER BY id DESC LIMIT 1", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$card_id,
				$order_id,
				LATEPOINT_GIFT_CARD_TRANSACTION_CHARGE
			)
		);
		if ( $id ) {
			$wpdb->update( $table, array( 'transaction_type' => LATEPOINT_GIFT_CARD_TRANSACTION_LOYALTY_REVERSAL ), array( 'id' => $id ) );
		}
	}
}
