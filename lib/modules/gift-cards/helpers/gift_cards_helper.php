<?php
/**
 * Gift Cards Helper
 *
 * Core logic and utility functions for gift cards.
 *
 * @package LatePointGiftCards
 */

if (!defined('ABSPATH')) {
	exit;
}

/**
 * Class OsGiftCardsHelper
 */
class OsGiftCardsHelper
{

	const THROTTLE_MAX_FAILURES = 10;
	const THROTTLE_WINDOW = 900; // 15 minutes.
	const RESERVATION_TTL = 7200; // 2 hours.

	/**
	 * One neutral message for every unusable code, so a failed attempt never reveals whether
	 * a code exists, is expired, empty or assigned to someone else.
	 *
	 * @return string
	 */
	public static function invalid_message()
	{
		return __('This gift card code is not valid or cannot be used.', 'latepoint-plus');
	}

	/**
	 * @return string
	 */
	public static function throttle_message()
	{
		return __('Too many attempts. Please wait a few minutes and try again.', 'latepoint-plus');
	}

	/**
	 * Does a string have the shape of a generated gift card code (PREFIX-XXXXXXXX)?
	 *
	 * @param string $code Code.
	 * @return bool
	 */
	public static function looks_like_gift_card_code($code)
	{
		return (bool) preg_match('/^[A-Z0-9]{1,10}-[A-Z0-9]{8,}$/', strtoupper(trim((string) $code)));
	}

	/**
	 * Cart UUIDs are only ever used as part of a transient key: allow nothing else.
	 *
	 * @param string $cart_uuid Raw UUID.
	 * @return string
	 */
	public static function clean_cart_uuid($cart_uuid)
	{
		$cart_uuid = sanitize_key((string) $cart_uuid);
		return strlen($cart_uuid) > 64 ? '' : $cart_uuid;
	}

	/**
	 * Transient key for the per-visitor failure counter. Uses REMOTE_ADDR only: forwarded
	 * headers can be set by the client and would let an attacker pick a fresh bucket.
	 *
	 * @param string $bucket Counter name.
	 * @return string
	 */
	private static function throttle_key($bucket)
	{
		$ip = isset($_SERVER['REMOTE_ADDR']) ? (string) $_SERVER['REMOTE_ADDR'] : 'unknown';
		return 'lp_gc_thr_' . substr(md5($bucket . '|' . $ip), 0, 24);
	}

	/**
	 * Has this visitor used up their failed attempts?
	 *
	 * @param string $bucket Counter name.
	 * @return bool
	 */
	public static function throttle_blocked($bucket)
	{
		return (int) get_transient(self::throttle_key($bucket)) >= self::THROTTLE_MAX_FAILURES;
	}

	/**
	 * Record one failed attempt.
	 *
	 * @param string $bucket Counter name.
	 */
	public static function throttle_hit($bucket)
	{
		$key = self::throttle_key($bucket);
		$count = (int) get_transient($key);
		set_transient($key, $count + 1, self::THROTTLE_WINDOW);
	}

	/**
	 * Customer ID of the person using the site right now (0 when unknown / guest).
	 *
	 * @param object|null $cart Optional cart object.
	 * @return int
	 */
	public static function current_customer_id($cart = null)
	{
		if ($cart && !empty($cart->customer_id)) {
			return (int) $cart->customer_id;
		}
		if (class_exists('OsAuthHelper')) {
			$customer = OsAuthHelper::get_logged_in_customer();
			if ($customer && !empty($customer->id)) {
				return (int) $customer->id;
			}
		}
		return 0;
	}


	/**
	 * Generate a unique gift card code.
	 *
	 * @param string $prefix Optional prefix for the code.
	 * @return string
	 */
	public static function generate_unique_code($prefix = 'GC')
	{
		$characters = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789';
		// 12 characters from 36 symbols: about 4.7e18 combinations, far beyond guessing.
		$code_length = 12;
		$prefix = substr(preg_replace('/[^A-Z0-9]/', '', strtoupper((string) $prefix)), 0, 10);
		if ($prefix === '') {
			$prefix = 'GC';
		}
		$max_attempts = 100;
		$attempt = 0;

		do {
			$random_part = '';
			for ($i = 0; $i < $code_length; $i++) {
				$random_part .= $characters[wp_rand(0, strlen($characters) - 1)];
			}

			$code = $prefix . '-' . $random_part;

			// Check if code already exists.
			$gift_card = new OsGiftCardModel();
			$existing = $gift_card->where(array('code' => $code))->set_limit(1)->get_results_as_models();

			$attempt++;
		} while ($existing && $existing->id && $attempt < $max_attempts);

		return $code;
	}

	/**
	 * Check if a code is a gift card code.
	 *
	 * @param string $code Code to check.
	 * @return array
	 */
	public static function is_gift_card_code($code)
	{
		$code = strtoupper(trim($code));

		$gift_card = new OsGiftCardModel();
		$gift_card = $gift_card->load_by_code($code);

		return array(
			'is_gift_card' => ($gift_card && $gift_card->id),
			'gift_card' => $gift_card,
		);
	}

	/**
	 * Validate gift card for use.
	 *
	 * Read-only: validation never changes the card. Every failure returns the same neutral
	 * message, except a card that is restricted to a customer and used while nobody is
	 * signed in, where the shopper is told to sign in.
	 *
	 * @param string      $code        Gift card code.
	 * @param object|null $cart        Optional cart object.
	 * @param int|null    $customer_id Customer ID, when the caller already knows it.
	 * @return array
	 */
	public static function validate_gift_card_for_use($code, $cart = null, $customer_id = null)
	{
		$code = strtoupper(trim($code));

		$invalid = array(
			'is_valid' => false,
			'message' => self::invalid_message(),
		);

		$gift_card = new OsGiftCardModel();
		$gift_card = $gift_card->load_by_code($code);

		if (!$gift_card || !$gift_card->id) {
			return $invalid;
		}

		// Active, unexpired (site timezone) and with credit left.
		if (!$gift_card->is_valid()) {
			return $invalid;
		}

		// Customer restriction: a card assigned to a customer is only usable by that customer.
		if (!empty($gift_card->customer_id)) {
			$current_customer_id = $customer_id ? (int) $customer_id : self::current_customer_id($cart);

			if ($current_customer_id <= 0) {
				return array(
					'is_valid' => false,
					'message' => __('Please sign in to the account this gift card belongs to.', 'latepoint-plus'),
				);
			}
			if ((int) $gift_card->customer_id !== $current_customer_id) {
				return $invalid;
			}
		}

		// Allow filtering for additional validation.
		return apply_filters('latepoint_gift_card_validation', array(
			'is_valid' => true,
			'message' => '',
			'gift_card' => $gift_card,
		), $gift_card, $cart);
	}

	/**
	 * Get applied gift card from cart.
	 *
	 * @param string $cart_uuid Cart UUID.
	 * @return OsGiftCardModel|null
	 */
	public static function get_applied_gift_card_from_cart($cart_uuid)
	{
		if (empty($cart_uuid)) {
			return null;
		}

		$gift_card_code = self::get_gift_card_code_from_cart($cart_uuid);

		if (empty($gift_card_code)) {
			return null;
		}

		$gift_card = new OsGiftCardModel();
		return $gift_card->load_by_code($gift_card_code);
	}

	/**
	 * Get gift card code from cart meta.
	 *
	 * @param string $cart_uuid Cart UUID.
	 * @return string
	 */
	public static function get_gift_card_code_from_cart($cart_uuid)
	{
		if (empty($cart_uuid)) {
			return '';
		}

		// Use transient for cart gift card storage.
		$transient_key = 'lp_gc_cart_' . self::clean_cart_uuid($cart_uuid);
		$data = get_transient($transient_key);

		if ($data && isset($data['gift_card_code'])) {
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
	public static function apply_gift_card_to_cart($gift_card, $cart_uuid)
	{
		if (empty($cart_uuid) || !$gift_card || !$gift_card->id) {
			return false;
		}

		$transient_key = 'lp_gc_cart_' . self::clean_cart_uuid($cart_uuid);

		$data = array(
			'gift_card_code' => $gift_card->code,
			'gift_card_id' => $gift_card->id,
			'gift_card_balance' => $gift_card->current_balance,
		);

		// Store for 24 hours.
		set_transient($transient_key, $data, DAY_IN_SECONDS);

		do_action('latepoint_gift_card_applied_to_cart', $gift_card, $cart_uuid);

		return true;
	}

	/**
	 * Remove gift card from cart.
	 *
	 * @param string $cart_uuid Cart UUID.
	 * @return bool
	 */
	public static function remove_gift_card_from_cart($cart_uuid)
	{
		if (empty($cart_uuid)) {
			return false;
		}

		$transient_key = 'lp_gc_cart_' . self::clean_cart_uuid($cart_uuid);
		delete_transient($transient_key);

		do_action('latepoint_gift_card_removed_from_cart', $cart_uuid);

		return true;
	}

	/**
	 * Calculate gift card credit to apply.
	 *
	 * @param OsGiftCardModel $gift_card Gift card object.
	 * @param float           $total     Cart/order total.
	 * @return float Amount to apply (cannot exceed balance or total).
	 */
	public static function calculate_credit_to_apply($gift_card, $total)
	{
		$balance = floatval($gift_card->current_balance);
		$total = floatval($total);

		// Apply the lesser of balance or total.
		return max(0, round(min($balance, $total), 4));
	}

	/**
	 * The gift card credit that applies to a cart, and whether it is already reserved.
	 *
	 * Once credit has been reserved at checkout the card's live balance no longer shows it,
	 * so every later calculation (amount to charge, price breakdown) must use the reserved
	 * amount instead of the balance, or the customer would be charged for it twice.
	 *
	 * @param string $cart_uuid Cart UUID.
	 * @param float  $total     Amount the credit is applied against.
	 * @return array|null {gift_card, credit, reserved} or null when no credit applies.
	 */
	public static function get_cart_credit($cart_uuid, $total)
	{
		$cart_uuid = self::clean_cart_uuid($cart_uuid);
		if (empty($cart_uuid)) {
			return null;
		}

		$total = floatval($total);
		$reservation = get_transient('lp_gc_resv_' . $cart_uuid);
		if (is_array($reservation) && !empty($reservation['gift_card_id'])) {
			$card = new OsGiftCardModel((int) $reservation['gift_card_id']);
			if (!$card->id) {
				return null;
			}
			$credit = max(0, round(min(floatval($reservation['amount']), $total), 4));
			return $credit > 0 ? array('gift_card' => $card, 'credit' => $credit, 'reserved' => true) : null;
		}

		$gift_card = self::get_applied_gift_card_from_cart($cart_uuid);
		if (!$gift_card || !$gift_card->id || !$gift_card->is_valid()) {
			return null;
		}
		$credit = self::calculate_credit_to_apply($gift_card, $total);
		return $credit > 0 ? array('gift_card' => $gift_card, 'credit' => $credit, 'reserved' => false) : null;
	}

	/**
	 * Take credit from a gift card for an order (atomic; see OsGiftCardModel).
	 *
	 * @param OsGiftCardModel $gift_card   Gift card object.
	 * @param object          $order       Order object.
	 * @param float           $amount      Amount to charge.
	 * @param int|null        $customer_id Customer ID.
	 * @return array Result with status and message.
	 */
	public static function process_gift_card_payment($gift_card, $order, $amount, $customer_id = null)
	{
		$amount = floatval($amount);

		if ($amount <= 0) {
			return array(
				'success' => false,
				'message' => __('Invalid amount.', 'latepoint-plus'),
			);
		}

		$notes = sprintf(
			/* translators: %s: order confirmation code */
			__('Payment for order %s', 'latepoint-plus'),
			isset($order->confirmation_code) ? $order->confirmation_code : ('#' . $order->id)
		);

		// The model enforces balance, status, expiry and customer inside one SQL statement.
		$result = $gift_card->deduct_balance($amount, $order->id, $customer_id, $notes);

		if ($result) {
			self::record_order_payment_meta($order->id, $gift_card->code, $amount);

			do_action('latepoint_gift_card_payment_processed', $gift_card, $order, $amount);

			return array(
				'success' => true,
				'message' => __('Gift card payment processed successfully.', 'latepoint-plus'),
				'amount' => $amount,
			);
		}

		return array(
			'success' => false,
			'message' => __('Failed to process gift card payment.', 'latepoint-plus'),
		);
	}

	/**
	 * Store which gift card paid how much on an order. Adds to any earlier amount so an
	 * order paid by several deductions shows the right total.
	 */
	public static function record_order_payment_meta($order_id, $code, $amount)
	{
		if (!class_exists('OsMetaHelper') || empty($order_id)) {
			return;
		}
		$previous = floatval(OsMetaHelper::get_order_meta_by_key('gift_card_amount', $order_id));
		OsMetaHelper::save_order_meta_by_key('gift_card_code', $code, $order_id);
		OsMetaHelper::save_order_meta_by_key('gift_card_amount', $previous + floatval($amount), $order_id);
	}

	/**
	 * Reserve credit while the shopper is checking out (before the order exists).
	 *
	 * The money is taken straight away and written to the ledger with the cart as its
	 * reference. When the order is created it is attached to it; if no order ever appears
	 * the hourly maintenance job gives the credit back.
	 *
	 * @return array {success, message, transaction_id}
	 */
	public static function reserve_credit($gift_card, $amount, $customer_id, $cart_uuid)
	{
		$cart_uuid = self::clean_cart_uuid($cart_uuid);
		if (empty($cart_uuid) || floatval($amount) <= 0) {
			return array('success' => false, 'message' => __('Invalid amount.', 'latepoint-plus'));
		}

		// One reservation per cart: a retried checkout reuses the credit already taken.
		$existing = get_transient('lp_gc_resv_' . $cart_uuid);
		if (is_array($existing) && !empty($existing['transaction_id'])) {
			return array('success' => true, 'message' => '', 'transaction_id' => (int) $existing['transaction_id'], 'amount' => floatval($existing['amount']));
		}

		$ok = $gift_card->deduct_balance(
			floatval($amount),
			null,
			$customer_id,
			__('Reserved at checkout', 'latepoint-plus'),
			'cart:' . $cart_uuid
		);

		if (!$ok || empty($gift_card->last_result['transaction_id'])) {
			return array('success' => false, 'message' => self::invalid_message());
		}

		$data = array(
			'transaction_id' => (int) $gift_card->last_result['transaction_id'],
			'gift_card_id' => (int) $gift_card->id,
			'code' => $gift_card->code,
			'amount' => floatval($amount),
		);
		set_transient('lp_gc_resv_' . $cart_uuid, $data, self::RESERVATION_TTL);

		return array('success' => true, 'message' => '', 'transaction_id' => $data['transaction_id'], 'amount' => $data['amount']);
	}

	/**
	 * Take (and forget) the reservation held for a cart, if any.
	 *
	 * @return array|null
	 */
	public static function claim_reservation($cart_uuid)
	{
		$cart_uuid = self::clean_cart_uuid($cart_uuid);
		if (empty($cart_uuid)) {
			return null;
		}
		$data = get_transient('lp_gc_resv_' . $cart_uuid);
		if (!is_array($data) || empty($data['transaction_id'])) {
			return null;
		}
		delete_transient('lp_gc_resv_' . $cart_uuid);
		return $data;
	}

	/**
	 * Attach a reservation's ledger row to the order that was created.
	 */
	public static function attach_reservation_to_order($reservation, $order, $customer_id = null)
	{
		global $wpdb;

		$wpdb->update(
			LATEPOINT_TABLE_GIFT_CARD_TRANSACTIONS,
			array(
				'order_id' => (int) $order->id,
				'customer_id' => $customer_id ? (int) $customer_id : null,
				'reference' => 'order:' . (int) $order->id,
				'notes' => sprintf(
					/* translators: %s: order confirmation code */
					__('Payment for order %s', 'latepoint-plus'),
					isset($order->confirmation_code) ? $order->confirmation_code : ('#' . $order->id)
				),
			),
			array('id' => (int) $reservation['transaction_id'])
		);

		self::record_order_payment_meta($order->id, $reservation['code'], $reservation['amount']);
	}

	/**
	 * Give one reserved ledger row back to its card. The row is claimed first (its
	 * reference changes from "cart:" to "released:"), so overlapping calls can never refund
	 * the same reservation twice.
	 *
	 * @return bool True when the credit was returned by this call.
	 */
	private static function release_reservation_row($transaction_id, $gift_card_id, $amount)
	{
		global $wpdb;

		$claimed = $wpdb->query($wpdb->prepare(
			"UPDATE " . LATEPOINT_TABLE_GIFT_CARD_TRANSACTIONS . " SET reference = %s WHERE id = %d AND order_id IS NULL AND reference LIKE %s",
			'released:' . (int) $transaction_id,
			(int) $transaction_id,
			'cart:%'
		));
		if (!$claimed) {
			return false;
		}

		$card = new OsGiftCardModel((int) $gift_card_id);
		return (bool) ($card->id && $card->add_balance(
			floatval($amount),
			LATEPOINT_GIFT_CARD_TRANSACTION_REFUND,
			null,
			null,
			__('Released unused checkout reservation', 'latepoint-plus')
		));
	}

	/**
	 * Release the credit reserved for a cart right now (the shopper removed the card).
	 *
	 * @return bool
	 */
	public static function release_reservation($cart_uuid)
	{
		$reservation = self::claim_reservation($cart_uuid);
		if (!$reservation) {
			return false;
		}
		return self::release_reservation_row((int) $reservation['transaction_id'], (int) $reservation['gift_card_id'], floatval($reservation['amount']));
	}

	/**
	 * Give back credit that was reserved at checkout but never became an order.
	 *
	 * @return int Number of reservations released.
	 */
	public static function release_orphaned_reservations()
	{
		global $wpdb;

		$ledger = LATEPOINT_TABLE_GIFT_CARD_TRANSACTIONS;
		$cutoff = gmdate('Y-m-d H:i:s', time() - self::RESERVATION_TTL - 300);

		$rows = $wpdb->get_results($wpdb->prepare(
			"SELECT id, gift_card_id, amount FROM {$ledger}
			WHERE order_id IS NULL AND reference LIKE %s AND transaction_type = %s AND created_at < %s
			LIMIT 100",
			'cart:%',
			LATEPOINT_GIFT_CARD_TRANSACTION_CHARGE,
			$cutoff
		));

		$released = 0;
		foreach ((array) $rows as $row) {
			if (self::release_reservation_row((int) $row->id, (int) $row->gift_card_id, floatval($row->amount))) {
				$released++;
			}
		}

		return $released;
	}

	/**
	 * Mark cards past their expiry date as expired.
	 */
	public static function expire_old_cards()
	{
		global $wpdb;
		$wpdb->query($wpdb->prepare(
			"UPDATE " . LATEPOINT_TABLE_GIFT_CARDS . " SET status = %s
			WHERE status IN (%s, %s) AND expires_at IS NOT NULL AND expires_at < %s",
			LATEPOINT_GIFT_CARD_STATUS_EXPIRED,
			LATEPOINT_GIFT_CARD_STATUS_ACTIVE,
			LATEPOINT_GIFT_CARD_STATUS_DEPLETED,
			OsGiftCardModel::today()
		));
	}

	/**
	 * How much gift card credit can still be given back for an order
	 * (charged minus already refunded), per card.
	 *
	 * @param int $order_id Order ID.
	 * @return array List of {gift_card_id, remaining}.
	 */
	public static function get_refundable_for_order($order_id)
	{
		global $wpdb;
		$ledger = LATEPOINT_TABLE_GIFT_CARD_TRANSACTIONS;

		$rows = $wpdb->get_results($wpdb->prepare(
			"SELECT gift_card_id,
				SUM(CASE WHEN transaction_type = %s THEN amount ELSE 0 END) AS charged,
				SUM(CASE WHEN transaction_type = %s THEN amount ELSE 0 END) AS refunded
			FROM {$ledger}
			WHERE order_id = %d AND transaction_type IN (%s, %s)
			GROUP BY gift_card_id",
			LATEPOINT_GIFT_CARD_TRANSACTION_CHARGE,
			LATEPOINT_GIFT_CARD_TRANSACTION_REFUND,
			(int) $order_id,
			LATEPOINT_GIFT_CARD_TRANSACTION_CHARGE,
			LATEPOINT_GIFT_CARD_TRANSACTION_REFUND
		));

		$out = array();
		foreach ((array) $rows as $row) {
			$remaining = round(floatval($row->charged) - floatval($row->refunded), 4);
			if ($remaining > 0) {
				$out[] = array('gift_card_id' => (int) $row->gift_card_id, 'remaining' => $remaining);
			}
		}
		return $out;
	}

	/**
	 * Give gift card credit back for an order, at most what was taken and not yet returned.
	 * Safe to call more than once for the same order.
	 *
	 * @param int        $order_id Order ID.
	 * @param float|null $amount   Amount to return (null = everything still outstanding).
	 * @param string     $reason   Ledger note.
	 * @return float Amount actually returned.
	 */
	public static function refund_order_credit($order_id, $amount = null, $reason = '')
	{
		$returned = 0.0;
		$left = $amount === null ? null : floatval($amount);

		foreach (self::get_refundable_for_order($order_id) as $line) {
			$give = $left === null ? $line['remaining'] : min($line['remaining'], $left);
			if ($give <= 0) {
				continue;
			}
			$card = new OsGiftCardModel($line['gift_card_id']);
			if (!$card->id) {
				continue;
			}
			$ok = $card->add_balance(
				$give,
				LATEPOINT_GIFT_CARD_TRANSACTION_REFUND,
				(int) $order_id,
				null,
				$reason !== '' ? $reason : sprintf(
					/* translators: %d: order id */
					__('Credit returned for order #%d', 'latepoint-plus'),
					(int) $order_id
				)
			);
			if ($ok) {
				$returned += $give;
				if ($left !== null) {
					$left -= $give;
				}
				do_action('latepoint_gift_card_refund_processed', $card, $order_id, $give);
			}
			if ($left !== null && $left <= 0) {
				break;
			}
		}

		return $returned;
	}

	/**
	 * Refund gift card credit (kept for backwards compatibility; prefer refund_order_credit()).
	 *
	 * @param OsGiftCardModel $gift_card   Gift card object.
	 * @param object          $order       Order object.
	 * @param float           $amount      Amount to refund.
	 * @param int|null        $customer_id Customer ID.
	 * @return array Result with status and message.
	 */
	public static function refund_to_gift_card($gift_card, $order, $amount, $customer_id = null)
	{
		$amount = floatval($amount);

		if ($amount <= 0) {
			return array(
				'success' => false,
				'message' => __('Invalid refund amount.', 'latepoint-plus'),
			);
		}

		$returned = self::refund_order_credit($order->id, $amount);

		if ($returned > 0) {
			return array(
				'success' => true,
				'message' => __('Gift card refund processed successfully.', 'latepoint-plus'),
				'amount' => $returned,
			);
		}

		return array(
			'success' => false,
			'message' => __('Nothing left to refund for this order.', 'latepoint-plus'),
		);
	}

	/**
	 * Get gift card usage statistics.
	 *
	 * @param int $gift_card_id Gift card ID.
	 * @return array
	 */
	public static function get_usage_stats($gift_card_id)
	{
		global $wpdb;

		$stats = array(
			'total_charges' => 0,
			'total_refunds' => 0,
			'usage_count' => 0,
			'last_used_date' => '',
		);

		$table = LATEPOINT_TABLE_GIFT_CARD_TRANSACTIONS;

		// Get charge totals.
		$charges = $wpdb->get_var($wpdb->prepare(
			"SELECT SUM(amount) FROM {$table} WHERE gift_card_id = %d AND transaction_type = %s",
			$gift_card_id,
			LATEPOINT_GIFT_CARD_TRANSACTION_CHARGE
		));
		$stats['total_charges'] = floatval($charges);

		// Get refund totals.
		$refunds = $wpdb->get_var($wpdb->prepare(
			"SELECT SUM(amount) FROM {$table} WHERE gift_card_id = %d AND transaction_type = %s",
			$gift_card_id,
			LATEPOINT_GIFT_CARD_TRANSACTION_REFUND
		));
		$stats['total_refunds'] = floatval($refunds);

		// Get usage count (charges only).
		$count = $wpdb->get_var($wpdb->prepare(
			"SELECT COUNT(*) FROM {$table} WHERE gift_card_id = %d AND transaction_type = %s",
			$gift_card_id,
			LATEPOINT_GIFT_CARD_TRANSACTION_CHARGE
		));
		$stats['usage_count'] = intval($count);

		// Get last used date.
		$last_used = $wpdb->get_var($wpdb->prepare(
			"SELECT MAX(created_at) FROM {$table} WHERE gift_card_id = %d AND transaction_type = %s",
			$gift_card_id,
			LATEPOINT_GIFT_CARD_TRANSACTION_CHARGE
		));
		$stats['last_used_date'] = $last_used ? $last_used : '';

		return $stats;
	}

	/**
	 * Get all active gift cards count.
	 *
	 * @return int
	 */
	public static function get_active_gift_cards_count()
	{
		$gift_card = new OsGiftCardModel();
		return $gift_card->where(array('status' => LATEPOINT_GIFT_CARD_STATUS_ACTIVE))->count();
	}

	/**
	 * Get total gift card balance (all active cards).
	 *
	 * @return float
	 */
	public static function get_total_active_balance()
	{
		global $wpdb;
		$table = LATEPOINT_TABLE_GIFT_CARDS;

		$total = $wpdb->get_var($wpdb->prepare(
			"SELECT SUM(current_balance) FROM {$table} WHERE status = %s",
			LATEPOINT_GIFT_CARD_STATUS_ACTIVE
		));

		return floatval($total);
	}
}
