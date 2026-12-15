<?php
/**
 * Gift Card Model
 *
 * @package LatePointPlus
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class OsGiftCardModel
 */
class OsGiftCardModel extends OsModel {

	public $id,
		$code,
		$name,
		$initial_balance,
		$current_balance,
		$status,
		$customer_id,
		$expires_at,
		$notes,
		$kind,
		$service_ids,
		$reminded_at,
		$created_at,
		$updated_at;

	/**
	 * Constructor.
	 *
	 * @param int $id Gift card ID.
	 */
	public function __construct( $id = false ) {
		parent::__construct();
		$this->table_name = LATEPOINT_TABLE_GIFT_CARDS;
		$this->nice_names = array(
			'code'            => __( 'Code', 'latepoint-plus' ),
			'name'            => __( 'Name', 'latepoint-plus' ),
			$this->table_name => __( 'Gift Card', 'latepoint-plus' ),
		);

		if ( $id ) {
			$this->load_by_id( $id );
		}
	}

	/**
	 * Get default statuses.
	 *
	 * @return array
	 */
	public static function get_statuses() {
		return apply_filters(
			'latepoint_gift_card_statuses',
			array(
				LATEPOINT_GIFT_CARD_STATUS_ACTIVE   => __( 'Active', 'latepoint-plus' ),
				LATEPOINT_GIFT_CARD_STATUS_INACTIVE => __( 'Inactive', 'latepoint-plus' ),
				LATEPOINT_GIFT_CARD_STATUS_DEPLETED => __( 'Depleted', 'latepoint-plus' ),
				LATEPOINT_GIFT_CARD_STATUS_EXPIRED  => __( 'Expired', 'latepoint-plus' ),
			)
		);
	}

	/**
	 * Get nice status name.
	 *
	 * @return string
	 */
	public function get_nice_status() {
		$statuses = self::get_statuses();
		return isset( $statuses[ $this->status ] ) ? $statuses[ $this->status ] : $this->status;
	}

	/**
	 * Get status CSS class.
	 *
	 * @return string
	 */
	public function get_status_class() {
		$classes = array(
			LATEPOINT_GIFT_CARD_STATUS_ACTIVE   => 'status-green',
			LATEPOINT_GIFT_CARD_STATUS_INACTIVE => 'status-grey',
			LATEPOINT_GIFT_CARD_STATUS_DEPLETED => 'status-red',
			LATEPOINT_GIFT_CARD_STATUS_EXPIRED  => 'status-red',
		);
		return isset( $classes[ $this->status ] ) ? $classes[ $this->status ] : '';
	}

	/**
	 * Load gift card by code.
	 *
	 * @param string $code Gift card code.
	 * @return OsGiftCardModel|false
	 */
	public function load_by_code( $code ) {
		$code = strtoupper( trim( $code ) );
		return $this->where( array( 'code' => $code ) )->set_limit( 1 )->get_results_as_models();
	}

	/**
	 * Is this a customer's store credit account (as opposed to a gift card)?
	 *
	 * @return bool
	 */
	/**
	 * Services this card is limited to (a "package"); empty means any service.
	 *
	 * @return int[]
	 */
	public function get_service_ids() {
		return OsGiftCardsHelper::parse_service_ids( $this->service_ids );
	}

	public function is_restricted() {
		return (bool) $this->get_service_ids();
	}

	public function is_credit() {
		return 'credit' === $this->kind;
	}

	/**
	 * Check if gift card is valid for use.
	 *
	 * @return bool
	 */
	public function is_valid() {
		// Must be active.
		if ( $this->status !== LATEPOINT_GIFT_CARD_STATUS_ACTIVE ) {
			return false;
		}

		// Store credit never expires.
		if ( ! $this->is_credit() && self::is_past_date( $this->expires_at ) ) {
			return false;
		}

		// Must have balance.
		if ( ! $this->has_balance() ) {
			return false;
		}

		return true;
	}

	/**
	 * Is this date (Y-m-d) before today in the site's timezone? A card is usable through its
	 * whole expiry day.
	 *
	 * @param string $date Date.
	 * @return bool
	 */
	public static function is_past_date( $date ) {
		if ( empty( $date ) || '0000-00-00' === substr( (string) $date, 0, 10 ) ) {
			return false;
		}
		return substr( (string) $date, 0, 10 ) < wp_date( 'Y-m-d' );
	}

	/**
	 * Check if gift card has balance.
	 *
	 * @return bool
	 */
	public function has_balance() {
		return floatval( $this->current_balance ) > 0;
	}

	/**
	 * Get available balance.
	 *
	 * @return float
	 */
	public function get_available_balance() {
		return floatval( $this->current_balance );
	}

	/**
	 * Get formatted balance.
	 *
	 * @return string
	 */
	public function get_formatted_balance() {
		if ( class_exists( 'OsMoneyHelper' ) ) {
			return OsMoneyHelper::format_price( $this->current_balance, true, false );
		}
		return number_format( floatval( $this->current_balance ), 2 );
	}

	/**
	 * Get formatted initial balance.
	 *
	 * @return string
	 */
	public function get_formatted_initial_balance() {
		if ( class_exists( 'OsMoneyHelper' ) ) {
			return OsMoneyHelper::format_price( $this->initial_balance, true, false );
		}
		return number_format( floatval( $this->initial_balance ), 2 );
	}

	/**
	 * Deduct balance from gift card. The update is atomic, so two bookings
	 * made at the same moment cannot spend the same money.
	 *
	 * @param float       $amount      Amount to deduct.
	 * @param int|null    $order_id    Order ID (optional).
	 * @param int|null    $customer_id Customer ID (optional).
	 * @param string|null $notes       Notes (optional).
	 * @return float Amount actually deducted (the remaining balance if it was less).
	 */
	public function deduct_balance( $amount, $order_id = null, $customer_id = null, $notes = null ) {
		global $wpdb;
		$amount = round( floatval( $amount ), 4 );
		$table  = $this->table_name;

		for ( $attempt = 0; $attempt < 3 && $amount > 0; $attempt++ ) {
			$before = floatval( $wpdb->get_var( $wpdb->prepare( "SELECT current_balance FROM {$table} WHERE id = %d", $this->id ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$take   = min( $amount, $before );
			if ( $take <= 0 ) {
				break;
			}

			$updated = $wpdb->query(
				$wpdb->prepare(
					"UPDATE {$table} SET current_balance = current_balance - %f, updated_at = %s WHERE id = %d AND ROUND(current_balance, 4) = ROUND(%f, 4)", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
					$take,
					current_time( 'mysql', true ),
					$this->id,
					$before
				)
			);

			if ( ! $updated ) {
				continue; // Someone else changed the balance; read it again.
			}

			$after                 = round( $before - $take, 4 );
			$this->current_balance = $after;
			// A store credit account stays open when it reaches zero; only gift cards are used up.
			if ( $after <= 0 && ! $this->is_credit() ) {
				$this->status = LATEPOINT_GIFT_CARD_STATUS_DEPLETED;
				$wpdb->update( $table, array( 'status' => $this->status ), array( 'id' => $this->id ) );
			}

			$transaction                   = new OsGiftCardTransactionModel();
			$transaction->gift_card_id     = $this->id;
			$transaction->order_id         = $order_id;
			$transaction->customer_id      = $customer_id;
			$transaction->amount           = $take;
			$transaction->balance_before   = $before;
			$transaction->balance_after    = $after;
			$transaction->transaction_type = LATEPOINT_GIFT_CARD_TRANSACTION_CHARGE;
			$transaction->notes            = $notes;
			$transaction->save();

			do_action( 'latepoint_gift_card_balance_deducted', $this, $take, $transaction );

			return $take;
		}

		return 0;
	}

	/**
	 * Add balance to gift card (refund or top-up).
	 *
	 * @param float       $amount           Amount to add.
	 * @param string      $transaction_type Transaction type.
	 * @param int|null    $order_id         Order ID (optional).
	 * @param int|null    $customer_id      Customer ID (optional).
	 * @param string|null $notes            Notes (optional).
	 * @return bool
	 */
	public function add_balance( $amount, $transaction_type = LATEPOINT_GIFT_CARD_TRANSACTION_ADJUSTMENT, $order_id = null, $customer_id = null, $notes = null ) {
		global $wpdb;
		$amount = round( floatval( $amount ), 4 );

		if ( $amount <= 0 || ! $this->id ) {
			return false;
		}

		$table  = $this->table_name;
		$before = floatval( $wpdb->get_var( $wpdb->prepare( "SELECT current_balance FROM {$table} WHERE id = %d", $this->id ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared

		// Increment in SQL so two refunds at the same moment both land.
		$updated = $wpdb->query(
			$wpdb->prepare(
				"UPDATE {$table} SET current_balance = current_balance + %f, status = CASE WHEN status = %s THEN %s ELSE status END, updated_at = %s WHERE id = %d", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$amount,
				LATEPOINT_GIFT_CARD_STATUS_DEPLETED,
				LATEPOINT_GIFT_CARD_STATUS_ACTIVE,
				current_time( 'mysql', true ),
				$this->id
			)
		);

		if ( ! $updated ) {
			return false;
		}

		$after                 = floatval( $wpdb->get_var( $wpdb->prepare( "SELECT current_balance FROM {$table} WHERE id = %d", $this->id ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$this->current_balance = $after;
		if ( LATEPOINT_GIFT_CARD_STATUS_DEPLETED === $this->status ) {
			$this->status = LATEPOINT_GIFT_CARD_STATUS_ACTIVE;
		}

		$transaction                   = new OsGiftCardTransactionModel();
		$transaction->gift_card_id     = $this->id;
		$transaction->order_id         = $order_id;
		$transaction->customer_id      = $customer_id;
		$transaction->amount           = $amount;
		$transaction->balance_before   = $before;
		$transaction->balance_after    = $after;
		$transaction->transaction_type = $transaction_type;
		$transaction->notes            = $notes;
		$transaction->save();

		do_action( 'latepoint_gift_card_balance_added', $this, $amount, $transaction );

		return true;
	}

	/**
	 * Get transactions for this gift card.
	 *
	 * @return array
	 */
	public function get_transactions() {
		$transaction = new OsGiftCardTransactionModel();
		return $transaction->where( array( 'gift_card_id' => $this->id ) )->order_by( 'created_at DESC' )->get_results_as_models();
	}

	/**
	 * Get customer object.
	 *
	 * @return OsCustomerModel|null
	 */
	public function get_customer() {
		if ( ! empty( $this->customer_id ) && class_exists( 'OsCustomerModel' ) ) {
			$customer = new OsCustomerModel( $this->customer_id );
			if ( $customer->id ) {
				return $customer;
			}
		}
		return null;
	}

	/**
	 * Get display name.
	 *
	 * @return string
	 */
	public function get_display_name() {
		if ( ! empty( $this->name ) ) {
			return $this->name;
		}
		return $this->code;
	}

	/**
	 * Get properties to validate.
	 *
	 * @return array
	 */
	protected function properties_to_validate( $alternative_validation = false ) {
		$validations = array(
			'code'            => array( 'presence', 'uniqueness' ),
			'initial_balance' => array( 'presence' ),
			'current_balance' => array( 'presence' ),
			'status'          => array( 'presence' ),
		);
		return $validations;
	}

	/**
	 * Get allowed params for mass assignment.
	 *
	 * @return array
	 */
	protected function allowed_params( $role = 'admin' ) {
		$allowed = array(
			'id',
			'code',
			'name',
			'initial_balance',
			'current_balance',
			'status',
			'customer_id',
			'expires_at',
			'notes',
			'service_ids',
		);
		return $allowed;
	}

	/**
	 * Get params to save to database.
	 *
	 * @return array
	 */
	protected function params_to_save( $role = 'admin' ) {
		$params_to_save = array(
			'id',
			'code',
			'name',
			'initial_balance',
			'current_balance',
			'status',
			'customer_id',
			'expires_at',
			'notes',
			'kind',
			'service_ids',
			'reminded_at',
			'created_at',
			'updated_at',
		);
		return $params_to_save;
	}

	/**
	 * Before save hook. Also keeps money fields within range.
	 */
	protected function before_save() {
		// Normalize code to uppercase.
		if ( ! empty( $this->code ) ) {
			$this->code = strtoupper( trim( $this->code ) );
		}

		// Set initial balance equal to current if new.
		if ( $this->is_new_record() && ( null === $this->current_balance || '' === $this->current_balance ) ) {
			$this->current_balance = $this->initial_balance;
		}

		// Money can never be negative, and a typo like "-50" must not turn into 50.
		foreach ( array( 'initial_balance', 'current_balance' ) as $field ) {
			if ( null !== $this->$field && '' !== $this->$field ) {
				$this->$field = max( 0, round( floatval( $this->$field ), 4 ) );
			}
		}

		if ( empty( $this->expires_at ) || '0000-00-00' === $this->expires_at ) {
			$this->expires_at = null;
		}
		if ( empty( $this->customer_id ) ) {
			$this->customer_id = null;
		}

		if ( empty( $this->kind ) ) {
			$this->kind = 'gift';
		}
		if ( 'credit' === $this->kind ) {
			$this->expires_at = null;
			$this->status     = LATEPOINT_GIFT_CARD_STATUS_ACTIVE === $this->status || empty( $this->status ) || LATEPOINT_GIFT_CARD_STATUS_DEPLETED === $this->status ? LATEPOINT_GIFT_CARD_STATUS_ACTIVE : $this->status;
		}
		if ( empty( $this->reminded_at ) ) {
			$this->reminded_at = null;
		}

		// Set default status.
		if ( empty( $this->status ) ) {
			$this->status = LATEPOINT_GIFT_CARD_STATUS_ACTIVE;
		}
	}

	/**
	 * After create hook.
	 */
	protected function after_create() {
		// Log initial load transaction (an empty store credit account has nothing to log yet).
		if ( floatval( $this->initial_balance ) > 0 ) {
			$transaction                   = new OsGiftCardTransactionModel();
			$transaction->gift_card_id     = $this->id;
			$transaction->amount           = $this->initial_balance;
			$transaction->balance_before   = 0;
			$transaction->balance_after    = $this->current_balance;
			$transaction->transaction_type = LATEPOINT_GIFT_CARD_TRANSACTION_INITIAL_LOAD;
			$transaction->notes            = __( 'Initial gift card load', 'latepoint-plus' );
			$transaction->save();
		}

		do_action( 'latepoint_gift_card_created', $this );
	}

	/**
	 * After save hook.
	 */
	protected function after_save() {
		do_action( 'latepoint_gift_card_saved', $this );
	}
}

// Define status constants.
if ( ! defined( 'LATEPOINT_GIFT_CARD_STATUS_ACTIVE' ) ) {
	define( 'LATEPOINT_GIFT_CARD_STATUS_ACTIVE', 'active' );
}
if ( ! defined( 'LATEPOINT_GIFT_CARD_STATUS_INACTIVE' ) ) {
	define( 'LATEPOINT_GIFT_CARD_STATUS_INACTIVE', 'inactive' );
}
if ( ! defined( 'LATEPOINT_GIFT_CARD_STATUS_DEPLETED' ) ) {
	define( 'LATEPOINT_GIFT_CARD_STATUS_DEPLETED', 'depleted' );
}
if ( ! defined( 'LATEPOINT_GIFT_CARD_STATUS_EXPIRED' ) ) {
	define( 'LATEPOINT_GIFT_CARD_STATUS_EXPIRED', 'expired' );
}

// Define transaction type constants.
if ( ! defined( 'LATEPOINT_GIFT_CARD_TRANSACTION_CHARGE' ) ) {
	define( 'LATEPOINT_GIFT_CARD_TRANSACTION_CHARGE', 'charge' );
}
if ( ! defined( 'LATEPOINT_GIFT_CARD_TRANSACTION_REFUND' ) ) {
	define( 'LATEPOINT_GIFT_CARD_TRANSACTION_REFUND', 'refund' );
}
if ( ! defined( 'LATEPOINT_GIFT_CARD_TRANSACTION_LOYALTY' ) ) {
	define( 'LATEPOINT_GIFT_CARD_TRANSACTION_LOYALTY', 'loyalty' );
}
if ( ! defined( 'LATEPOINT_GIFT_CARD_TRANSACTION_LOYALTY_REVERSAL' ) ) {
	define( 'LATEPOINT_GIFT_CARD_TRANSACTION_LOYALTY_REVERSAL', 'loyalty_reversal' );
}
if ( ! defined( 'LATEPOINT_GIFT_CARD_TRANSACTION_ADJUSTMENT' ) ) {
	define( 'LATEPOINT_GIFT_CARD_TRANSACTION_ADJUSTMENT', 'adjustment' );
}
if ( ! defined( 'LATEPOINT_GIFT_CARD_TRANSACTION_INITIAL_LOAD' ) ) {
	define( 'LATEPOINT_GIFT_CARD_TRANSACTION_INITIAL_LOAD', 'initial_load' );
}
