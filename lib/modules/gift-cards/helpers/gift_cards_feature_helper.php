<?php
/**
 * Gift Cards Feature Helper
 *
 * Hook integrations for gift card functionality.
 *
 * @package LatePointGiftCards
 */

if (!defined('ABSPATH')) {
	exit;
}

/**
 * Class OsGiftCardsFeatureHelper
 */
class OsGiftCardsFeatureHelper
{

	/**
	 * Initialize hooks.
	 */
	public static function init_hooks()
	{
		// Note: AJAX interception for coupon route is handled in module class
		// Asset loading is also handled in module class

		// Admin menu.
		add_filter('latepoint_side_menu', array(__CLASS__, 'add_admin_menu'), 10, 2);

		// Cart price calculations.
		add_action('latepoint_cart_calculate_prices', array(__CLASS__, 'apply_gift_card_to_cart_calculations'), 20);

		// Price breakdown rows.
		add_filter('latepoint_cart_price_breakdown_rows', array(__CLASS__, 'add_gift_card_to_price_breakdown'), 20, 3);
		add_filter('latepoint_order_price_breakdown_rows', array(__CLASS__, 'add_gift_card_to_order_breakdown'), 20, 3);

		// Amount to charge.
		add_filter('latepoint_cart_full_amount_to_charge', array(__CLASS__, 'modify_amount_to_charge'), 20, 2);

		// Payment processing.
		add_filter('latepoint_process_payment_for_order_intent', array(__CLASS__, 'process_gift_card_payment'), 5, 2);

		// Order completion.
		add_action('latepoint_order_created', array(__CLASS__, 'on_order_created'), 10, 1);

		// Give credit back when an order is cancelled or refunded (idempotent).
		add_action('latepoint_order_updated', array(__CLASS__, 'on_order_updated'), 10, 2);

		// Localized variables for frontend.
		add_filter('latepoint_localized_vars_front', array(__CLASS__, 'add_localized_vars'));

		// Add gift card info to order view.
		add_action('latepoint_order_quick_edit_form_after', array(__CLASS__, 'show_gift_card_on_order'), 10, 1);

		// Add gift card tab to frontend customer dashboard.
		add_action('latepoint_customer_dashboard_after_tabs', array(__CLASS__, 'add_customer_dashboard_tab'), 10, 1);
		add_action('latepoint_customer_dashboard_after_tab_contents', array(__CLASS__, 'add_customer_dashboard_tab_content'), 10, 1);
	}

	/**
	 * Add admin menu item.
	 *
	 * @param array  $menus    Menu items.
	 * @param string $user_role User role.
	 * @return array
	 */
	public static function add_admin_menu($menus, $user_role = '')
	{
		$gift_card_menu = array(
			'id' => 'gift_cards',
			'label' => __('Gift Cards', 'latepoint-plus'),
			'icon' => 'latepoint-icon latepoint-icon-tag',
			'link' => OsRouterHelper::build_link(array('gift_cards', 'index')),
		);

		// Find position after coupons or settings.
		$position = count($menus);
		foreach ($menus as $index => $menu) {
			if (isset($menu['id']) && in_array($menu['id'], array('coupons', 'settings'), true)) {
				$position = $index;
				break;
			}
		}

		array_splice($menus, $position, 0, array($gift_card_menu));

		return $menus;
	}

	/**
	 * Add localized variables for frontend.
	 *
	 * @param array $vars Localized variables.
	 * @return array
	 */
	public static function add_localized_vars($vars)
	{
		$vars['gift_card_apply_route'] = OsRouterHelper::build_route_name('gift_cards', 'apply');
		$vars['gift_card_remove_route'] = OsRouterHelper::build_route_name('gift_cards', 'remove');
		$vars['gift_card_applied_message'] = __('Gift card applied!', 'latepoint-plus');
		$vars['gift_card_removed_message'] = __('Gift card removed.', 'latepoint-plus');
		$vars['gift_card_remove_label'] = __('Remove', 'latepoint-plus');
		$vars['gift_card_error_message'] = __('Invalid gift card code.', 'latepoint-plus');

		return $vars;
	}

	/**
	 * Apply gift card to cart calculations.
	 *
	 * @param object $cart Cart object.
	 */
	public static function apply_gift_card_to_cart_calculations($cart)
	{
		if (!isset($cart->uuid)) {
			return;
		}

		$info = OsGiftCardsHelper::get_cart_credit($cart->uuid, floatval($cart->total));
		if (!$info) {
			return;
		}

		// Store the credit amount on the cart for later use.
		// Note: We don't modify cart->total here, as that would break
		// the price breakdown. Instead, we modify the amount_to_charge.
		// Exposed through an action rather than dynamic properties (deprecated in PHP 8.2).
		do_action('latepoint_gift_card_cart_credit', $cart, $info['gift_card'], $info['credit']);
	}

	/**
	 * Modify the amount to charge.
	 *
	 * @param float  $amount Amount to charge.
	 * @param object $cart   Cart object.
	 * @return float
	 */
	public static function modify_amount_to_charge($amount, $cart)
	{
		if (!isset($cart->uuid)) {
			return $amount;
		}

		$info = OsGiftCardsHelper::get_cart_credit($cart->uuid, $amount);
		if (!$info) {
			return $amount;
		}

		return max(0, round($amount - $info['credit'], 4));
	}

	/**
	 * Add gift card to cart price breakdown.
	 *
	 * @param array  $rows          Price breakdown rows.
	 * @param object $cart          Cart object.
	 * @param array  $rows_to_hide  Rows to hide.
	 * @return array
	 */
	public static function add_gift_card_to_price_breakdown($rows, $cart, $rows_to_hide)
	{
		if (!isset($cart->uuid)) {
			return $rows;
		}

		$info = OsGiftCardsHelper::get_cart_credit($cart->uuid, floatval($cart->total));
		if (!$info) {
			return $rows;
		}

		$gift_card = $info['gift_card'];
		$credit_to_apply = $info['credit'];

		$formatted_credit = class_exists('OsMoneyHelper')
			? OsMoneyHelper::format_price($credit_to_apply, true, false)
			: number_format($credit_to_apply, 2);

		// Balance left after this order (already reduced when the credit is reserved).
		$remaining = $info['reserved'] ? floatval($gift_card->current_balance) : floatval($gift_card->current_balance) - $credit_to_apply;
		$formatted_balance = class_exists('OsMoneyHelper')
			? OsMoneyHelper::format_price($remaining, true, false)
			: number_format($remaining, 2);

		$rows['after_subtotal']['gift_card_credit'] = array(
			'label' => sprintf(
				/* translators: %s: gift card code */
				__('Gift Card (%s)', 'latepoint-plus'),
				$gift_card->code
			),
			'badge' => __('GIFT CARD APPLIED', 'latepoint-plus'),
			'note' => sprintf(
				/* translators: %s: remaining balance */
				__('Balance after this order: %s', 'latepoint-plus'),
				$formatted_balance
			),
			'raw_value' => -$credit_to_apply,
			'value' => '-' . $formatted_credit,
			'type' => 'gift_card',
			'style' => 'gift-card-credit',
		);

		return $rows;
	}

	/**
	 * Add gift card to order price breakdown.
	 *
	 * @param array  $rows          Price breakdown rows.
	 * @param object $order         Order object.
	 * @param array  $rows_to_hide  Rows to hide.
	 * @return array
	 */
	public static function add_gift_card_to_order_breakdown($rows, $order, $rows_to_hide)
	{
		if (!class_exists('OsMetaHelper')) {
			return $rows;
		}

		$gift_card_code = OsMetaHelper::get_order_meta_by_key('gift_card_code', $order->id);
		$gift_card_amount = OsMetaHelper::get_order_meta_by_key('gift_card_amount', $order->id);

		if (empty($gift_card_code) || empty($gift_card_amount)) {
			return $rows;
		}

		$formatted_amount = class_exists('OsMoneyHelper')
			? OsMoneyHelper::format_price($gift_card_amount, true, false)
			: number_format(floatval($gift_card_amount), 2);

		$rows['after_subtotal']['gift_card_credit'] = array(
			'label' => sprintf(
				/* translators: %s: gift card code */
				__('Gift Card (%s)', 'latepoint-plus'),
				$gift_card_code
			),
			'raw_value' => -floatval($gift_card_amount),
			'value' => '-' . $formatted_amount,
			'type' => 'gift_card',
			'style' => 'gift-card-credit',
		);

		return $rows;
	}

	/**
	 * Set while another module (Courses) creates an order that already handled its own gift
	 * card payment, so on_order_created() must not deduct a second time.
	 *
	 * @var bool
	 */
	public static $suppress_order_created = false;

	/**
	 * Process gift card payment (runs before the payment processors).
	 *
	 * The credit is taken NOW, atomically, and held against the cart (see
	 * OsGiftCardsHelper::reserve_credit). If the customer cannot be charged the credit the
	 * checkout is stopped with an error instead of being reported as paid.
	 *
	 * @param array  $result       Payment result.
	 * @param object $order_intent Order intent object.
	 * @return array
	 */
	public static function process_gift_card_payment($result, $order_intent)
	{
		if (!isset($order_intent->cart) || !isset($order_intent->cart->uuid)) {
			return $result;
		}

		$cart = $order_intent->cart;
		$cart_total = floatval($cart->total);
		$customer_id = self::customer_id_from($order_intent, $cart);

		$info = OsGiftCardsHelper::get_cart_credit($cart->uuid, $cart_total);

		if ($info && !$info['reserved']) {
			// Re-validate now (status, expiry, customer) rather than trusting what was true
			// when the code was typed in, then take the credit.
			$validation = OsGiftCardsHelper::validate_gift_card_for_use($info['gift_card']->code, $cart, $customer_id);
			if (!$validation['is_valid']) {
				return self::payment_error($result, $validation['message']);
			}

			$reservation = OsGiftCardsHelper::reserve_credit($validation['gift_card'], $info['credit'], $customer_id, $cart->uuid);
			if (!$reservation['success']) {
				return self::payment_error($result, __('Your gift card could not be charged. It may have been used by another order. Please check the balance and try again.', 'latepoint-plus'));
			}
			$info['credit'] = $reservation['amount'];
		}

		if (!$info) {
			// A card was applied but no longer covers anything (emptied, expired, deactivated):
			// stop rather than silently charging the customer a different amount.
			$applied = OsGiftCardsHelper::get_applied_gift_card_from_cart($cart->uuid);
			if ($applied && $applied->id && $cart_total > 0) {
				return self::payment_error($result, __('The gift card on this order can no longer be used. Please remove it or use another payment method.', 'latepoint-plus'));
			}
			return $result;
		}

		// If the gift card covers the entire amount, no processor is needed.
		if ($info['credit'] >= round($cart_total, 2)) {
			$result['status'] = LATEPOINT_STATUS_SUCCESS;
			$result['funds_status'] = LATEPOINT_TRANSACTION_FUNDS_STATUS_CAPTURED;
			$result['payment_method'] = 'gift_card';
			$result['payment_processor'] = 'gift_card';
			$result['charge_amount'] = $info['credit'];
			$result['message'] = __('Payment completed using gift card.', 'latepoint-plus');
		}

		return $result;
	}

	/**
	 * Build a failed payment result.
	 */
	private static function payment_error($result, $message)
	{
		if (!is_array($result)) {
			$result = array();
		}
		$result['status'] = defined('LATEPOINT_STATUS_ERROR') ? LATEPOINT_STATUS_ERROR : 'error';
		$result['message'] = $message;
		return $result;
	}

	/**
	 * Best available customer ID for an order intent / cart / order.
	 */
	private static function customer_id_from($source, $cart = null)
	{
		if (!empty($source->customer_id)) {
			return (int) $source->customer_id;
		}
		return OsGiftCardsHelper::current_customer_id($cart);
	}

	/**
	 * Find the cart UUID that belongs to the checkout that created this order.
	 */
	private static function find_cart_uuid()
	{
		$cart_uuid = '';

		if (isset($_POST['cart_uuid'])) {
			$cart_uuid = sanitize_text_field(wp_unslash($_POST['cart_uuid']));
		}

		// LatePoint sends all form data nested inside a URL-encoded 'params' string.
		if (empty($cart_uuid) && isset($_POST['params']) && is_string($_POST['params'])) {
			$posted_params = array();
			parse_str(wp_unslash($_POST['params']), $posted_params);
			if (isset($posted_params['cart']['uuid'])) {
				$cart_uuid = sanitize_text_field($posted_params['cart']['uuid']);
			}
		}

		// Fallback: the cart UUID from the browser cookie.
		if (empty($cart_uuid) && class_exists('OsCartsHelper') && method_exists('OsCartsHelper', 'get_cart_uuid')) {
			$cart_uuid = OsCartsHelper::get_cart_uuid() ?: '';
		}
		if (empty($cart_uuid) && defined('LATEPOINT_CART_COOKIE') && isset($_COOKIE[LATEPOINT_CART_COOKIE])) {
			$cart_uuid = sanitize_text_field(wp_unslash($_COOKIE[LATEPOINT_CART_COOKIE]));
		}

		return OsGiftCardsHelper::clean_cart_uuid($cart_uuid);
	}

	/**
	 * Is a staff member signed in? Orders staff create by hand must never consume a gift
	 * card just because a cart cookie happens to be present in their browser.
	 */
	private static function staff_is_signed_in()
	{
		if (class_exists('OsAuthHelper') && method_exists('OsAuthHelper', 'is_admin_logged_in') && OsAuthHelper::is_admin_logged_in()) {
			return true;
		}
		return function_exists('current_user_can') && current_user_can('manage_options');
	}

	/**
	 * Attach the credit reserved at checkout to the order that was just created.
	 *
	 * @param object $order Order object.
	 */
	public static function on_order_created($order)
	{
		// Another module already settled its own gift card payment for this order.
		if (self::$suppress_order_created || empty($order->id)) {
			return;
		}

		$cart_uuid = self::find_cart_uuid();
		if (empty($cart_uuid)) {
			return;
		}

		$customer_id = isset($order->customer_id) ? (int) $order->customer_id : null;

		// 1. Normal path: credit was reserved by process_gift_card_payment().
		$reservation = OsGiftCardsHelper::claim_reservation($cart_uuid);
		if ($reservation) {
			OsGiftCardsHelper::attach_reservation_to_order($reservation, $order, $customer_id);
			OsGiftCardsHelper::remove_gift_card_from_cart($cart_uuid);
			return;
		}

		// 2. Fallback for checkouts that skipped the payment filter (for example a zero-amount
		// order): take the credit now. Never for staff-created orders, never twice.
		if (self::staff_is_signed_in()) {
			return;
		}
		if (class_exists('OsMetaHelper') && OsMetaHelper::get_order_meta_by_key('gift_card_code', $order->id)) {
			return;
		}

		$gift_card = OsGiftCardsHelper::get_applied_gift_card_from_cart($cart_uuid);
		if (!$gift_card || !$gift_card->id) {
			return;
		}

		$credit_to_apply = OsGiftCardsHelper::calculate_credit_to_apply($gift_card, floatval($order->total));
		if ($credit_to_apply <= 0) {
			return;
		}

		$result = OsGiftCardsHelper::process_gift_card_payment($gift_card, $order, $credit_to_apply, $customer_id);

		if ($result['success']) {
			OsGiftCardsHelper::remove_gift_card_from_cart($cart_uuid);
			return;
		}

		// The order exists and cannot be un-created here, so make the problem impossible to miss.
		self::flag_deduction_failure($order, $gift_card->code, $credit_to_apply);
	}

	/**
	 * Record and report an order whose gift card credit could not be taken.
	 */
	private static function flag_deduction_failure($order, $code, $credit)
	{
		if (class_exists('OsMetaHelper')) {
			OsMetaHelper::save_order_meta_by_key('gift_card_deduction_failed', $code . ':' . $credit, $order->id);
		}

		error_log(sprintf('[LatePoint+ Gift Cards] Could not deduct %s from %s for order #%d.', $credit, $code, (int) $order->id));

		wp_mail(
			get_option('admin_email'),
			sprintf(__('[%s] Gift card payment needs attention', 'latepoint-plus'), wp_specialchars_decode(get_option('blogname'), ENT_QUOTES)),
			sprintf(
				/* translators: 1: order id, 2: gift card code, 3: amount */
				__("Order #%1\$d was created with gift card %2\$s (credit %3\$s) but the credit could not be taken, for example because the card was used by another order at the same time.\n\nPlease review the order and collect the payment or cancel it.", 'latepoint-plus'),
				(int) $order->id,
				$code,
				$credit
			)
		);

		do_action('latepoint_gift_card_deduction_failed', $order, $code, $credit);
	}

	/**
	 * Give gift card credit back when an order is cancelled or refunded. Safe to run on
	 * every update: only credit that was taken and not yet returned is given back.
	 *
	 * @param object      $order     Order after the update.
	 * @param object|null $old_order Order before the update.
	 */
	public static function on_order_updated($order, $old_order = null)
	{
		if (empty($order->id) || empty($order->status)) {
			return;
		}
		$returned_states = array('cancelled', 'canceled', 'refunded');
		$new_status = strtolower((string) $order->status);
		$old_status = $old_order && isset($old_order->status) ? strtolower((string) $old_order->status) : '';

		if (in_array($new_status, $returned_states, true) && $new_status !== $old_status) {
			OsGiftCardsHelper::refund_order_credit(
				(int) $order->id,
				null,
				sprintf(
					/* translators: %d: order id */
					__('Order #%d cancelled or refunded', 'latepoint-plus'),
					(int) $order->id
				)
			);
		}
	}

	/**
	 * Show gift card info on order admin view.
	 *
	 * @param object $order Order object.
	 */
	public static function show_gift_card_on_order($order)
	{
		if (!class_exists('OsMetaHelper')) {
			return;
		}

		$gift_card_code = OsMetaHelper::get_order_meta_by_key('gift_card_code', $order->id);
		$gift_card_amount = OsMetaHelper::get_order_meta_by_key('gift_card_amount', $order->id);

		if (empty($gift_card_code)) {
			return;
		}

		$formatted_amount = class_exists('OsMoneyHelper')
			? OsMoneyHelper::format_price($gift_card_amount, true, false)
			: number_format(floatval($gift_card_amount), 2);
		?>
		<div class="lp-gift-card-order-info">
			<div class="info-label"><?php esc_html_e('Gift Card Used:', 'latepoint-plus'); ?></div>
			<div class="info-value">
				<span class="gift-card-code"><?php echo esc_html($gift_card_code); ?></span>
				<span class="gift-card-amount"><?php echo esc_html($formatted_amount); ?></span>
			</div>
			<?php if (OsGiftCardsHelper::get_refundable_for_order($order->id)): ?>
				<a href="#" class="latepoint-btn latepoint-btn-outline latepoint-btn-sm"
					data-os-prompt="<?php echo esc_attr__('Return the gift card credit used on this order to the card?', 'latepoint-plus'); ?>"
					data-os-params="<?php echo esc_attr(http_build_query(array('order_id' => (int) $order->id))); ?>"
					data-os-success-action="reload"
					data-os-action="<?php echo esc_attr(OsRouterHelper::build_route_name('gift_cards', 'refund_order_credit')); ?>">
					<?php esc_html_e('Return credit to gift card', 'latepoint-plus'); ?>
				</a>
			<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * Output the gift card tab inside the customer dashboard.
	 *
	 * @param OsCustomerModel $customer
	 */
	public static function add_customer_dashboard_tab($customer)
	{
		echo '<a href="#" data-tab-target=".tab-content-customer-gift-cards" class="latepoint-tab-trigger">' . esc_html__('Gift Cards', 'latepoint-plus') . '</a>';
	}

	/**
	 * Output the gift card table inside the customer dashboard.
	 *
	 * @param OsCustomerModel $customer
	 */
	public static function add_customer_dashboard_tab_content($customer)
	{
		if (!$customer || !$customer->id) {
			return;
		}

		$gift_card_model = new OsGiftCardModel();
		$gift_cards = $gift_card_model->where(['customer_id' => $customer->id])->order_by('id desc')->get_results_as_models();

		echo '<div class="latepoint-tab-content tab-content-customer-gift-cards">';

		if ($gift_cards) {
			echo '<div class="latepoint-section-heading-w"><h5 class="latepoint-section-heading">' . esc_html__('Your Gift Cards', 'latepoint-plus') . '</h5></div>';
			echo '<div class="os-scrollable-table-w" style="overflow-x: auto; -webkit-overflow-scrolling: touch;">';
			echo '<table class="os-table" style="width: 100%; border-collapse: collapse; text-align: left;">';
			echo '<thead><tr>';
			echo '<th style="padding: 12px 16px; border-bottom: 1px solid #e2e8f0; font-weight: 600; font-size: 13px; color: #64748b;">' . esc_html__('Code', 'latepoint-plus') . '</th>';
			echo '<th style="padding: 12px 16px; border-bottom: 1px solid #e2e8f0; font-weight: 600; font-size: 13px; color: #64748b;">' . esc_html__('Balance', 'latepoint-plus') . '</th>';
			echo '<th style="padding: 12px 16px; border-bottom: 1px solid #e2e8f0; font-weight: 600; font-size: 13px; color: #64748b;">' . esc_html__('Status', 'latepoint-plus') . '</th>';
			echo '<th style="padding: 12px 16px; border-bottom: 1px solid #e2e8f0; font-weight: 600; font-size: 13px; color: #64748b;">' . esc_html__('Expires', 'latepoint-plus') . '</th>';
			echo '</tr></thead>';
			echo '<tbody>';

			foreach ($gift_cards as $gc) {
				$balance_output = OsMoneyHelper::format_price($gc->current_balance) . ' <span style="color:#94a3b8; font-size:12px;">/ ' . OsMoneyHelper::format_price($gc->initial_balance) . '</span>';

				$status_class = 'status-approved';
				if ($gc->status === LATEPOINT_GIFT_CARD_STATUS_EXPIRED || $gc->status === LATEPOINT_GIFT_CARD_STATUS_DEPLETED) {
					$status_class = 'status-cancelled';
				} elseif ($gc->status === LATEPOINT_GIFT_CARD_STATUS_INACTIVE) {
					$status_class = 'status-pending';
				}

				$status_output = '<div class="os-status ' . esc_attr($status_class) . '">' . esc_html($gc->get_nice_status()) . '</div>';

				$expires_output = (!empty($gc->expires_at) && $gc->expires_at !== '0000-00-00' && $gc->expires_at !== '0000-00-00 00:00:00') ? esc_html(date_i18n(get_option('date_format'), strtotime($gc->expires_at))) : '<span style="color:#94a3b8;">' . esc_html__('Never', 'latepoint-plus') . '</span>';

				echo '<tr>';
				echo '<td style="padding: 16px; border-bottom: 1px solid #f1f5f9; font-family: monospace; font-size: 14px; font-weight: 600; color: #0f172a;">' . esc_html($gc->code) . '</td>';
				echo '<td style="padding: 16px; border-bottom: 1px solid #f1f5f9; font-weight: 500; color: #0f172a;">' . $balance_output . '</td>';
				echo '<td style="padding: 16px; border-bottom: 1px solid #f1f5f9;">' . $status_output . '</td>';
				echo '<td style="padding: 16px; border-bottom: 1px solid #f1f5f9; font-size: 13px; color: #475569;">' . $expires_output . '</td>';
				echo '</tr>';
			}

			echo '</tbody></table></div>';
		} else {
			echo '<div class="latepoint-message-info latepoint-message">' . esc_html__('No gift cards found.', 'latepoint-plus') . '</div>';
		}

		echo '</div>';
	}
}
