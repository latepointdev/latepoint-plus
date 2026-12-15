<?php
/**
 * Gift Cards Helper
 *
 * Core logic and utility functions for gift cards.
 *
 * @package LatePointPlus
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class OsGiftCardsHelper
 */
class OsGiftCardsHelper {

	/**
	 * Generate a unique gift card code.
	 *
	 * @param string $prefix Optional prefix for the code.
	 * @return string
	 */
	public static function generate_unique_code( $prefix = 'GC' ) {
		$characters = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789';
		$code_length = 12;
		$max_attempts = 100;
		$attempt = 0;

		do {
			$random_part = '';
			for ( $i = 0; $i < $code_length; $i++ ) {
				$random_part .= $characters[ wp_rand( 0, strlen( $characters ) - 1 ) ];
			}

			$clean = substr( preg_replace( '/[^A-Z0-9]/', '', strtoupper( (string) $prefix ) ), 0, 10 );
			$code  = ( '' === $clean ? 'GC' : $clean ) . '-' . $random_part;

			// Check if code already exists.
			$gift_card = new OsGiftCardModel();
			$existing = $gift_card->where( array( 'code' => $code ) )->set_limit( 1 )->get_results_as_models();

			$attempt++;
		} while ( $existing && $existing->id && $attempt < $max_attempts );

		return $code;
	}

	/**
	 * Find a gift card by code.
	 *
	 * @param string $code Code.
	 * @return OsGiftCardModel|null
	 */
	public static function find_by_code( $code ) {
		$code = strtoupper( trim( (string) $code ) );
		if ( '' === $code ) {
			return null;
		}
		$gift_card = new OsGiftCardModel();
		$gift_card = $gift_card->load_by_code( $code );

		return ( $gift_card && $gift_card->id ) ? $gift_card : null;
	}

	/**
	 * Who is booking right now.
	 *
	 * @param int $customer_id Known customer ID, if any.
	 * @return int
	 */
	public static function get_current_customer_id( $customer_id = 0 ) {
		if ( ! $customer_id && class_exists( 'OsAuthHelper' ) ) {
			$customer_id = OsAuthHelper::get_logged_in_customer_id();
		}
		if ( ! $customer_id && class_exists( 'OsStepsHelper' ) ) {
			$customer_id = OsStepsHelper::get_customer_object_id();
		}

		return intval( $customer_id );
	}

	/**
	 * The gift card applied to a cart and how much of the total it pays.
	 *
	 * @param OsCartModel $cart        Cart.
	 * @param int         $customer_id Customer, if known.
	 * @return array|null { gift_card, credit }
	 */
	public static function get_credit_for_cart( $cart, $customer_id = 0 ) {
		if ( ! $cart || empty( $cart->uuid ) ) {
			return null;
		}

		$code = self::get_gift_card_code_from_cart( $cart->uuid );
		if ( ! $code ) {
			return null;
		}

		$validation = self::validate_gift_card_for_use( $code, $cart, $customer_id );
		if ( empty( $validation['is_valid'] ) ) {
			return null;
		}

		$credit = self::calculate_credit_to_apply( $validation['gift_card'], $cart->get_total(), $cart );
		if ( $credit <= 0 ) {
			return null;
		}

		return array(
			'gift_card' => $validation['gift_card'],
			'credit'    => round( $credit, 4 ),
		);
	}

	/**
	 * Net amount each gift card has paid on an order (charges minus refunds).
	 *
	 * @param int $order_id Order ID.
	 * @return array gift_card_id => amount.
	 */
	public static function get_order_charges( $order_id ) {
		global $wpdb;
		$table = LATEPOINT_TABLE_GIFT_CARD_TRANSACTIONS;

		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT gift_card_id, SUM(CASE WHEN transaction_type = 'charge' THEN amount WHEN transaction_type = 'refund' THEN -amount ELSE 0 END) AS net FROM {$table} WHERE order_id = %d GROUP BY gift_card_id", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$order_id
			)
		);

		$charges = array();
		foreach ( $rows as $row ) {
			$charges[ intval( $row->gift_card_id ) ] = round( floatval( $row->net ), 4 );
		}

		return $charges;
	}

	/**
	 * Apply a code to the visitor's own cart.
	 *
	 * @param string $code Code.
	 * @return array { is_valid, message }
	 */
	public static function apply_code_to_current_cart( $code ) {
		if ( self::too_many_attempts() ) {
			return array(
				'is_valid' => false,
				'message'  => __( 'Too many attempts. Please try again in 15 minutes.', 'latepoint-plus' ),
			);
		}

		$validation = self::validate_gift_card_for_use( $code );
		if ( empty( $validation['is_valid'] ) ) {
			self::too_many_attempts( true );
			return array(
				'is_valid' => false,
				'message'  => $validation['message'],
			);
		}

		$cart = OsCartsHelper::get_or_create_cart( true );
		$card = $validation['gift_card'];

		if ( $card->is_restricted() && self::eligible_amount_for_cart( $card, $cart ) <= 0 ) {
			return array(
				'is_valid' => false,
				/* translators: %s: names of services */
				'message'  => sprintf( __( 'This package is only valid for: %s. Add one of them to your booking first.', 'latepoint-plus' ), self::service_names_text( $card->get_service_ids() ) ),
			);
		}

		self::apply_gift_card_to_cart( $card, $cart->uuid );

		$message = sprintf(
			/* translators: %s: gift card balance */
			__( 'Gift card applied. Balance: %s', 'latepoint-plus' ),
			$card->get_formatted_balance()
		);
		if ( $card->is_restricted() ) {
			/* translators: %s: names of services */
			$message .= ' ' . sprintf( __( 'Valid for: %s.', 'latepoint-plus' ), self::service_names_text( $card->get_service_ids() ) );
		}

		return array(
			'is_valid' => true,
			'message'  => $message,
		);
	}

	/**
	 * Use the signed-in customer's store credit on their cart.
	 *
	 * @return array { is_valid, message }
	 */
	public static function apply_credit_to_current_cart() {
		$customer_id = class_exists( 'OsAuthHelper' ) ? intval( OsAuthHelper::get_logged_in_customer_id() ) : 0;
		if ( ! $customer_id ) {
			return array(
				'is_valid' => false,
				'message'  => __( 'Please sign in to use your store credit.', 'latepoint-plus' ),
			);
		}
		$account = OsStoreCreditHelper::get_account( $customer_id );
		if ( ! $account || ! $account->has_balance() ) {
			return array(
				'is_valid' => false,
				'message'  => __( 'You have no store credit.', 'latepoint-plus' ),
			);
		}

		$cart = OsCartsHelper::get_or_create_cart( true );
		self::apply_gift_card_to_cart( $account, $cart->uuid );

		return array(
			'is_valid' => true,
			/* translators: %s: store credit balance */
			'message'  => sprintf( __( 'Store credit applied. Balance: %s', 'latepoint-plus' ), $account->get_formatted_balance() ),
		);
	}

	/**
	 * Allow a limited number of wrong codes per visitor.
	 *
	 * @param bool $failed Record a failed attempt.
	 * @return bool True when the visitor must wait.
	 */
	public static function too_many_attempts( $failed = false ) {
		$ip    = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
		$key   = 'lpgc_tries_' . md5( $ip );
		$tries = intval( get_transient( $key ) );

		if ( $failed ) {
			set_transient( $key, $tries + 1, 15 * MINUTE_IN_SECONDS );
		}

		return $tries >= 10;
	}

	/**
	 * Check if a code is a gift card code.
	 *
	 * @param string $code Code to check.
	 * @return array
	 */
	public static function is_gift_card_code( $code ) {
		$code = strtoupper( trim( $code ) );

		$gift_card = new OsGiftCardModel();
		$gift_card = $gift_card->load_by_code( $code );

		return array(
			'is_gift_card' => ( $gift_card && $gift_card->id ),
			'gift_card'    => $gift_card,
		);
	}

	/**
	 * Validate gift card for use.
	 *
	 * @param string $code Gift card code.
	 * @param object $cart Optional cart object.
	 * @param int    $customer_id Optional customer making the booking.
	 * @return array
	 */
	public static function validate_gift_card_for_use( $code, $cart = null, $customer_id = 0 ) {
		$code = strtoupper( trim( $code ) );

		// Load gift card.
		$gift_card = new OsGiftCardModel();
		$gift_card = $gift_card->load_by_code( $code );

		if ( ! $gift_card || ! $gift_card->id ) {
			return array(
				'is_valid' => false,
				'message'  => __( 'Gift card not found.', 'latepoint-plus' ),
			);
		}

		// Check status.
		if ( $gift_card->status === LATEPOINT_GIFT_CARD_STATUS_INACTIVE ) {
			return array(
				'is_valid' => false,
				'message'  => __( 'This gift card is inactive.', 'latepoint-plus' ),
			);
		}

		if ( $gift_card->status === LATEPOINT_GIFT_CARD_STATUS_DEPLETED ) {
			return array(
				'is_valid' => false,
				'message'  => __( 'This gift card has no remaining balance.', 'latepoint-plus' ),
			);
		}

		if ( $gift_card->status === LATEPOINT_GIFT_CARD_STATUS_EXPIRED ) {
			return array(
				'is_valid' => false,
				'message'  => __( 'This gift card has expired.', 'latepoint-plus' ),
			);
		}

		// Check expiration date (store credit never expires).
		if ( ! $gift_card->is_credit() && ! empty( $gift_card->expires_at ) ) {
			if ( OsGiftCardModel::is_past_date( $gift_card->expires_at ) ) {
				// Update status to expired.
				$gift_card->status = LATEPOINT_GIFT_CARD_STATUS_EXPIRED;
				$gift_card->save();

				return array(
					'is_valid' => false,
					'message'  => __( 'This gift card has expired.', 'latepoint-plus' ),
				);
			}
		}

		// Check balance.
		if ( ! $gift_card->has_balance() ) {
			return array(
				'is_valid' => false,
				'message'  => __( 'This gift card has no remaining balance.', 'latepoint-plus' ),
			);
		}

		// Store credit is money the customer already holds, so it needs a signed-in customer;
		// an email typed into the booking form is not proof of who is booking.
		if ( $gift_card->is_credit() ) {
			$logged_in = class_exists( 'OsAuthHelper' ) ? intval( OsAuthHelper::get_logged_in_customer_id() ) : 0;
			if ( ! $logged_in || intval( $gift_card->customer_id ) !== $logged_in ) {
				return array(
					'is_valid' => false,
					'message'  => __( 'Please sign in to use your store credit.', 'latepoint-plus' ),
				);
			}
		}

		// A card assigned to a customer can only be used by that customer.
		if ( ! empty( $gift_card->customer_id ) && intval( $gift_card->customer_id ) !== self::get_current_customer_id( $customer_id ) ) {
			return array(
				'is_valid' => false,
				'message'  => __( 'This gift card is assigned to another customer. Please sign in as that customer.', 'latepoint-plus' ),
			);
		}

		// Allow filtering for additional validation.
		$validation = apply_filters( 'latepoint_gift_card_validation', array(
			'is_valid'   => true,
			'message'    => '',
			'gift_card'  => $gift_card,
		), $gift_card, $cart );

		return $validation;
	}

	/**
	 * Get applied gift card from cart.
	 *
	 * @param string $cart_uuid Cart UUID.
	 * @return OsGiftCardModel|null
	 */
	public static function get_applied_gift_card_from_cart( $cart_uuid ) {
		if ( empty( $cart_uuid ) ) {
			return null;
		}

		$gift_card_code = self::get_gift_card_code_from_cart( $cart_uuid );

		if ( empty( $gift_card_code ) ) {
			return null;
		}

		$gift_card = new OsGiftCardModel();
		return $gift_card->load_by_code( $gift_card_code );
	}

	/**
	 * Get gift card code from cart meta.
	 *
	 * @param string $cart_uuid Cart UUID.
	 * @return string
	 */
	public static function get_gift_card_code_from_cart( $cart_uuid ) {
		if ( empty( $cart_uuid ) ) {
			return '';
		}

		// Use transient for cart gift card storage.
		$transient_key = 'lp_gc_cart_' . sanitize_key( $cart_uuid );
		$data = get_transient( $transient_key );

		if ( $data && isset( $data['gift_card_code'] ) ) {
			return $data['gift_card_code'];
		}

		return '';
	}

	/**
	 * Apply gift card to cart.
	 *
	 * @param OsGiftCardModel $gift_card Gift card object.
	 * @param string          $cart_uuid Cart UUID.
	 * @return bool
	 */
	public static function apply_gift_card_to_cart( $gift_card, $cart_uuid ) {
		if ( empty( $cart_uuid ) || ! $gift_card || ! $gift_card->id ) {
			return false;
		}

		$transient_key = 'lp_gc_cart_' . sanitize_key( $cart_uuid );

		$data = array(
			'gift_card_code'    => $gift_card->code,
			'gift_card_id'      => $gift_card->id,
			'gift_card_balance' => $gift_card->current_balance,
		);

		// Store for 24 hours.
		set_transient( $transient_key, $data, DAY_IN_SECONDS );

		do_action( 'latepoint_gift_card_applied_to_cart', $gift_card, $cart_uuid );

		return true;
	}

	/**
	 * Remove gift card from cart.
	 *
	 * @param string $cart_uuid Cart UUID.
	 * @return bool
	 */
	public static function remove_gift_card_from_cart( $cart_uuid ) {
		if ( empty( $cart_uuid ) ) {
			return false;
		}

		$transient_key = 'lp_gc_cart_' . sanitize_key( $cart_uuid );
		delete_transient( $transient_key );

		do_action( 'latepoint_gift_card_removed_from_cart', $cart_uuid );

		return true;
	}

	/**
	 * Calculate gift card credit to apply.
	 *
	 * @param OsGiftCardModel $gift_card Gift card object.
	 * @param float           $total     Cart/order total.
	 * @return float Amount to apply (cannot exceed balance or total).
	 */
	public static function calculate_credit_to_apply( $gift_card, $total, $cart = null ) {
		$balance = floatval( $gift_card->current_balance );
		$total = floatval( $total );

		// A package only pays for the services it is limited to.
		if ( $cart && $gift_card->is_restricted() ) {
			$total = min( $total, self::eligible_amount_for_cart( $gift_card, $cart ) );
		}

		// Apply the lesser of balance or total.
		return (float) max( 0.0, min( $balance, $total ) );
	}

	/**
	 * Turn "3, 7,x,3" (or an array) into a clean list of service ids.
	 *
	 * @param string|array $raw Raw value.
	 * @return int[]
	 */
	public static function parse_service_ids( $raw ) {
		if ( is_string( $raw ) ) {
			$raw = preg_split( '/[\s,;]+/', $raw );
		}
		if ( ! is_array( $raw ) ) {
			return array();
		}
		$ids = array();
		foreach ( $raw as $id ) {
			$id = (int) $id;
			if ( $id > 0 ) {
				$ids[ $id ] = $id;
			}
		}
		return array_values( $ids );
	}

	/**
	 * Comma list for the database column.
	 *
	 * @param string|array $raw Raw value.
	 * @return string
	 */
	public static function service_ids_to_string( $raw ) {
		return substr( implode( ',', self::parse_service_ids( $raw ) ), 0, 255 );
	}

	/**
	 * How much of the cart a package may pay for: the booking lines for its services.
	 *
	 * @param OsGiftCardModel $gift_card Card.
	 * @param object          $cart      Cart.
	 * @return float
	 */
	public static function eligible_amount_for_cart( $gift_card, $cart ) {
		$allowed = $gift_card->get_service_ids();
		if ( ! $allowed || ! $cart || ! method_exists( $cart, 'get_items' ) ) {
			return 0.0;
		}

		$sum = 0.0;
		foreach ( $cart->get_items() as $item ) {
			if ( ! $item->is_booking() ) {
				continue;
			}
			$data = json_decode( (string) $item->item_data, true );
			if ( is_array( $data ) && isset( $data['service_id'] ) && in_array( (int) $data['service_id'], $allowed, true ) ) {
				$sum += max( 0, floatval( $item->get_total() ) );
			}
		}
		return round( $sum, 4 );
	}

	/**
	 * Services as select options for the "only valid for" fields.
	 *
	 * @return array
	 */
	public static function service_options() {
		$options  = array();
		$services = new OsServiceModel();
		foreach ( $services->order_by( 'name asc' )->get_results_as_models() as $service ) {
			$options[] = array( 'value' => $service->id, 'label' => $service->name );
		}
		return $options;
	}

	/**
	 * Readable list of the services a card is limited to ("" for any service).
	 *
	 * @param int[] $ids Service ids.
	 * @return string
	 */
	public static function service_names_text( $ids ) {
		$names = array();
		foreach ( self::parse_service_ids( $ids ) as $id ) {
			$service = new OsServiceModel( $id );
			if ( ! empty( $service->id ) ) {
				$names[] = $service->name;
			}
		}
		return implode( ', ', $names );
	}

	/**
	 * Refund gift card credit.
	 *
	 * @param OsGiftCardModel $gift_card   Gift card object.
	 * @param object          $order       Order object.
	 * @param float           $amount      Amount to refund.
	 * @param int|null        $customer_id Customer ID.
	 * @return array Result with status and message.
	 */
	public static function refund_to_gift_card( $gift_card, $order, $amount, $customer_id = null ) {
		$amount = floatval( $amount );

		if ( $amount <= 0 ) {
			return array(
				'success' => false,
				'message' => __( 'Invalid refund amount.', 'latepoint-plus' ),
			);
		}

		$notes = sprintf(
			/* translators: %s: order confirmation code */
			__( 'Refund for order %s', 'latepoint-plus' ),
			$order->confirmation_code
		);

		$result = $gift_card->add_balance( $amount, LATEPOINT_GIFT_CARD_TRANSACTION_REFUND, $order->id, $customer_id, $notes );

		if ( $result ) {
			do_action( 'latepoint_gift_card_refund_processed', $gift_card, $order, $amount );

			return array(
				'success' => true,
				'message' => __( 'Gift card refund processed successfully.', 'latepoint-plus' ),
				'amount'  => $amount,
			);
		}

		return array(
			'success' => false,
			'message' => __( 'Failed to process gift card refund.', 'latepoint-plus' ),
		);
	}

	/**
	 * Get gift card usage statistics.
	 *
	 * @param int $gift_card_id Gift card ID.
	 * @return array
	 */
	public static function get_usage_stats( $gift_card_id ) {
		global $wpdb;

		$stats = array(
			'total_charges'  => 0,
			'total_refunds'  => 0,
			'usage_count'    => 0,
			'last_used_date' => '',
		);

		$table = LATEPOINT_TABLE_GIFT_CARD_TRANSACTIONS;

		// Get charge totals.
		$charges = $wpdb->get_var( $wpdb->prepare(
			"SELECT SUM(amount) FROM {$table} WHERE gift_card_id = %d AND transaction_type = %s",
			$gift_card_id,
			LATEPOINT_GIFT_CARD_TRANSACTION_CHARGE
		) );
		$stats['total_charges'] = floatval( $charges );

		// Get refund totals.
		$refunds = $wpdb->get_var( $wpdb->prepare(
			"SELECT SUM(amount) FROM {$table} WHERE gift_card_id = %d AND transaction_type = %s",
			$gift_card_id,
			LATEPOINT_GIFT_CARD_TRANSACTION_REFUND
		) );
		$stats['total_refunds'] = floatval( $refunds );

		// Get usage count (charges only).
		$count = $wpdb->get_var( $wpdb->prepare(
			"SELECT COUNT(*) FROM {$table} WHERE gift_card_id = %d AND transaction_type = %s",
			$gift_card_id,
			LATEPOINT_GIFT_CARD_TRANSACTION_CHARGE
		) );
		$stats['usage_count'] = intval( $count );

		// Get last used date.
		$last_used = $wpdb->get_var( $wpdb->prepare(
			"SELECT MAX(created_at) FROM {$table} WHERE gift_card_id = %d AND transaction_type = %s",
			$gift_card_id,
			LATEPOINT_GIFT_CARD_TRANSACTION_CHARGE
		) );
		$stats['last_used_date'] = $last_used ? $last_used : '';

		return $stats;
	}

	/**
	 * Get all active gift cards count.
	 *
	 * @return int
	 */
	public static function get_active_gift_cards_count() {
		$gift_card = new OsGiftCardModel();
		return $gift_card->where( array( 'status' => LATEPOINT_GIFT_CARD_STATUS_ACTIVE, 'kind' => 'gift' ) )->count();
	}

	/**
	 * Money still owed on gift cards: active cards that have not passed their expiry date.
	 * Cards that have expired but were not yet marked by the hourly job are left out, and
	 * so is customers' store credit (see OsStoreCreditHelper::get_total_credit()).
	 *
	 * @return float
	 */
	public static function get_total_active_balance() {
		global $wpdb;
		$table = LATEPOINT_TABLE_GIFT_CARDS;

		$total = $wpdb->get_var( $wpdb->prepare(
			"SELECT SUM(current_balance) FROM {$table} WHERE status = %s AND kind = 'gift' AND (expires_at IS NULL OR expires_at >= %s)", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			LATEPOINT_GIFT_CARD_STATUS_ACTIVE,
			wp_date( 'Y-m-d' )
		) );

		return floatval( $total );
	}

	/**
	 * Mark active cards whose expiry date has passed as expired (site timezone).
	 *
	 * @return int Number of cards updated.
	 */
	public static function expire_old_cards() {
		global $wpdb;
		return (int) $wpdb->query(
			$wpdb->prepare(
				'UPDATE ' . LATEPOINT_TABLE_GIFT_CARDS . ' SET status = %s WHERE status = %s AND expires_at IS NOT NULL AND expires_at < %s AND expires_at > %s', // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
				LATEPOINT_GIFT_CARD_STATUS_EXPIRED,
				LATEPOINT_GIFT_CARD_STATUS_ACTIVE,
				wp_date( 'Y-m-d' ),
				'0000-00-00'
			)
		);
	}

	/**
	 * Does this look like one of our generated codes (PREFIX-XXXXXXXX)? Used by other modules
	 * to decide whether a wrong code should count as a guess.
	 *
	 * @param string $code Code.
	 * @return bool
	 */
	public static function looks_like_gift_card_code( $code ) {
		return (bool) preg_match( '/^[A-Z0-9]{1,10}-[A-Z0-9]{8,16}$/', strtoupper( trim( (string) $code ) ) );
	}

	/**
	 * Has this visitor used up their wrong-code allowance? (Shared by checkout and Courses.)
	 *
	 * @param string $bucket Unused; kept so callers can name what they are limiting.
	 * @return bool
	 */
	public static function throttle_blocked( $bucket = 'apply' ) {
		return self::too_many_attempts();
	}

	/**
	 * Count a wrong code against this visitor.
	 *
	 * @param string $bucket Unused.
	 */
	public static function throttle_hit( $bucket = 'apply' ) {
		self::too_many_attempts( true );
	}

	/**
	 * Message shown when the visitor must wait.
	 *
	 * @return string
	 */
	public static function throttle_message() {
		return __( 'Too many attempts. Please try again in 15 minutes.', 'latepoint-plus' );
	}

	/**
	 * Take gift card credit for an order that was created with its total already reduced
	 * (course enrolments). The full amount must be available: if only part could be taken,
	 * that part is put back and the call fails.
	 *
	 * @param OsGiftCardModel $gift_card   Card.
	 * @param OsOrderModel    $order       Order.
	 * @param float           $amount      Amount.
	 * @param int             $customer_id Customer.
	 * @return array { success, amount }
	 */
	public static function process_gift_card_payment( $gift_card, $order, $amount, $customer_id = null ) {
		$amount = round( floatval( $amount ), 4 );
		$taken  = $gift_card->deduct_balance(
			$amount,
			$order->id,
			$customer_id,
			/* translators: %s: order id */
			sprintf( __( 'Payment for order #%s', 'latepoint-plus' ), $order->id )
		);

		if ( $taken + 0.0001 < $amount ) {
			if ( $taken > 0 ) {
				$gift_card->add_balance( $taken, LATEPOINT_GIFT_CARD_TRANSACTION_REFUND, $order->id, $customer_id, __( 'Could not take the full amount', 'latepoint-plus' ) );
			}
			return array(
				'success' => false,
				'amount'  => 0,
			);
		}

		do_action( 'latepoint_gift_card_payment_processed', $gift_card, $order, $taken );

		return array(
			'success' => true,
			'amount'  => $taken,
		);
	}

	/**
	 * Put gift card credit back for an order (all that is still out, or up to $amount).
	 *
	 * @param int        $order_id Order.
	 * @param float|null $amount   Maximum to return; null for everything still out.
	 * @param string     $reason   Note for the ledger.
	 * @return float Amount returned.
	 */
	public static function refund_order_credit( $order_id, $amount = null, $reason = '' ) {
		$order    = new OsOrderModel( $order_id );
		$returned = 0;
		$left     = null === $amount ? null : floatval( $amount );

		foreach ( self::get_order_charges( $order_id ) as $gift_card_id => $net ) {
			if ( $net <= 0 || ( null !== $left && $left <= 0 ) ) {
				continue;
			}
			$give      = null === $left ? $net : min( $net, $left );
			$gift_card = new OsGiftCardModel( $gift_card_id );
			if ( ! $gift_card->id ) {
				continue;
			}
			$notes = '' !== $reason ? $reason : sprintf(
				/* translators: %s: order id */
				__( 'Refund for order #%s', 'latepoint-plus' ),
				$order_id
			);
			if ( $gift_card->add_balance( $give, LATEPOINT_GIFT_CARD_TRANSACTION_REFUND, $order_id, $order->customer_id, $notes ) ) {
				$returned += $give;
				if ( null !== $left ) {
					$left -= $give;
				}
			}
		}

		return $returned;
	}
}
