<?php
/**
 * Gift Cards Controller
 *
 * @package LatePointGiftCards
 */

if (!defined('ABSPATH')) {
	exit;
}

/**
 * Class OsGiftCardsController
 */
class OsGiftCardsController extends OsController
{

	/**
	 * Constructor.
	 */
	public function __construct()
	{
		parent::__construct();
		$this->views_folder = LATEPOINT_PLUS_PLUGIN_PATH . 'lib/modules/gift-cards/views/gift_cards/';
		$this->vars['page_header'] = OsMenuHelper::get_menu_items_by_id('gift_cards');
		$this->action_access['public'] = array('apply', 'remove', 'check_balance_public');
	}

	/**
	 * List all gift cards.
	 */
	public function index()
	{
		$per_page = 20;
		$page_number = isset($this->params['page_number']) ? intval($this->params['page_number']) : 1;

		$gift_cards = new OsGiftCardModel();

		// Apply filters.
		$filter = isset($this->params['filter']) ? $this->params['filter'] : array();

		if (!empty($filter['id'])) {
			$gift_cards->where(array('id' => $filter['id']));
		}
		if (!empty($filter['code'])) {
			$gift_cards->filter_where_like(array('code' => $filter['code']));
		}
		if (!empty($filter['name'])) {
			$gift_cards->filter_where_like(array('name' => $filter['name']));
		}
		if (!empty($filter['status'])) {
			$gift_cards->where(array('status' => $filter['status']));
		}
		if (!empty($filter['customer_id'])) {
			$gift_cards->where(array('customer_id' => $filter['customer_id']));
		}

		$count_gift_cards = clone $gift_cards;
		$total_gift_cards = $count_gift_cards->count();

		$gift_cards = $gift_cards->order_by('id desc')
			->set_limit($per_page)
			->set_offset(($page_number - 1) * $per_page)
			->get_results_as_models();

		$this->vars['gift_cards'] = $gift_cards;
		$this->vars['total_gift_cards'] = $total_gift_cards;
		$this->vars['per_page'] = $per_page;
		$this->vars['current_page'] = $page_number;
		$this->vars['total_pages'] = ceil($total_gift_cards / $per_page);
		$this->vars['filter'] = $filter;

		$this->format_render(__FUNCTION__);
	}

	/**
	 * New gift card form.
	 */
	public function new_form()
	{
		$gift_card = new OsGiftCardModel();
		$gift_card->status = LATEPOINT_GIFT_CARD_STATUS_ACTIVE;
		$gift_card->code = OsGiftCardsHelper::generate_unique_code();

		$this->vars['gift_card'] = $gift_card;
		$this->vars['form_action'] = 'create';

		$this->format_render('form');
	}

	/**
	 * Edit gift card form.
	 */
	public function edit_form()
	{
		$gift_card_id = isset($this->params['id']) ? intval($this->params['id']) : 0;
		$gift_card = new OsGiftCardModel($gift_card_id);

		if (!$gift_card->id) {
			$this->send_json(array('status' => LATEPOINT_STATUS_ERROR, 'message' => __('Gift card not found.', 'latepoint-plus')));
			return;
		}

		$this->vars['gift_card'] = $gift_card;
		$this->vars['form_action'] = 'update';

		$this->format_render('form');
	}

	/**
	 * Create new gift card.
	 */
	public function create()
	{
		$gift_card = new OsGiftCardModel();
		$gift_card->set_data($this->params['gift_card']);

		if (floatval(preg_replace('/[^0-9.]/', '', (string) $gift_card->initial_balance)) <= 0) {
			$this->send_json(array('status' => LATEPOINT_STATUS_ERROR, 'message' => __('Balance must be greater than 0.', 'latepoint-plus')));
			return;
		}

		// Set current balance to initial balance for new cards.
		$gift_card->current_balance = $gift_card->initial_balance;

		if ($gift_card->save()) {
			$response = array(
				'status' => LATEPOINT_STATUS_SUCCESS,
				'message' => __('Gift card created successfully.', 'latepoint-plus'),
			);
		} else {
			$response = array(
				'status' => LATEPOINT_STATUS_ERROR,
				'message' => $gift_card->get_error_messages(),
			);
		}

		$this->send_json($response);
	}

	/**
	 * Update existing gift card.
	 *
	 * The balance is not editable here: a saved form could otherwise overwrite credit that
	 * customers spent while the form was open. Balance changes go through the "balance
	 * adjustment" field, which is applied atomically and logged.
	 */
	public function update()
	{
		$gift_card_id = isset($this->params['gift_card']['id']) ? intval($this->params['gift_card']['id']) : 0;
		$gift_card = new OsGiftCardModel($gift_card_id);

		if (!$gift_card->id) {
			$this->send_json(array('status' => LATEPOINT_STATUS_ERROR, 'message' => __('Gift card not found.', 'latepoint-plus')));
			return;
		}

		$posted = $this->params['gift_card'];
		unset($posted['current_balance'], $posted['initial_balance'], $posted['code']);

		$adjustment_raw = isset($this->params['balance_adjustment']) ? trim((string) $this->params['balance_adjustment']) : '';
		$adjustment = 0.0;
		if ($adjustment_raw !== '') {
			if (!preg_match('/^[+-]?\d+([.,]\d{1,4})?$/', $adjustment_raw)) {
				$this->send_json(array('status' => LATEPOINT_STATUS_ERROR, 'message' => __('Enter the balance adjustment as a number, for example 10 or -5.', 'latepoint-plus')));
				return;
			}
			$adjustment = floatval(str_replace(',', '.', $adjustment_raw));
		}

		$gift_card->set_data($posted);

		if (!$gift_card->save()) {
			$this->send_json(array(
				'status' => LATEPOINT_STATUS_ERROR,
				'message' => $gift_card->get_error_messages(),
			));
			return;
		}

		if ($adjustment != 0) {
			$note = isset($this->params['balance_adjustment_note']) ? sanitize_text_field($this->params['balance_adjustment_note']) : '';
			$note = $note !== '' ? $note : __('Manual balance adjustment by admin', 'latepoint-plus');
			if (!$gift_card->adjust_balance($adjustment, $note)) {
				$this->send_json(array(
					'status' => LATEPOINT_STATUS_ERROR,
					'message' => __('The card details were saved, but the balance was not changed: it cannot go below zero.', 'latepoint-plus'),
				));
				return;
			}
		}

		$this->send_json(array(
			'status' => LATEPOINT_STATUS_SUCCESS,
			'message' => __('Gift card updated successfully.', 'latepoint-plus'),
		));
	}

	/**
	 * Return the gift card credit used on an order to its card(s).
	 */
	public function refund_order_credit()
	{
		$order_id = isset($this->params['order_id']) ? intval($this->params['order_id']) : 0;
		if ($order_id <= 0) {
			$this->send_json(array('status' => LATEPOINT_STATUS_ERROR, 'message' => __('Order not found.', 'latepoint-plus')));
			return;
		}

		$returned = OsGiftCardsHelper::refund_order_credit($order_id, null, sprintf(
			/* translators: %d: order id */
			__('Credit returned manually for order #%d', 'latepoint-plus'),
			$order_id
		));

		if ($returned > 0) {
			$this->send_json(array(
				'status' => LATEPOINT_STATUS_SUCCESS,
				'message' => __('Gift card credit returned.', 'latepoint-plus'),
			));
			return;
		}

		$this->send_json(array(
			'status' => LATEPOINT_STATUS_ERROR,
			'message' => __('There is no gift card credit left to return for this order.', 'latepoint-plus'),
		));
	}

	/**
	 * Delete gift card.
	 *
	 * A card that has never been used is deleted. A card with payment history is
	 * deactivated instead, so its ledger (needed for refunds and accounting) is kept.
	 */
	public function destroy()
	{
		$gift_card_id = isset($this->params['id']) ? intval($this->params['id']) : 0;
		$gift_card = new OsGiftCardModel($gift_card_id);

		if (!$gift_card->id) {
			$this->send_json(array('status' => LATEPOINT_STATUS_ERROR, 'message' => __('Gift card not found.', 'latepoint-plus')));
			return;
		}

		$stats = OsGiftCardsHelper::get_usage_stats($gift_card->id);

		if ($stats['usage_count'] > 0 || $stats['total_refunds'] > 0) {
			$gift_card->status = LATEPOINT_GIFT_CARD_STATUS_INACTIVE;
			$gift_card->save();
			$this->send_json(array(
				'status' => LATEPOINT_STATUS_SUCCESS,
				'message' => __('This gift card has payment history, so it was deactivated instead of deleted.', 'latepoint-plus'),
			));
			return;
		}

		if ($gift_card->delete()) {
			// Remove the (initial load only) ledger rows of the unused card.
			$transaction = new OsGiftCardTransactionModel();
			$transactions = $transaction->where(array('gift_card_id' => $gift_card_id))->get_results_as_models();
			foreach ((array) $transactions as $t) {
				$t->delete();
			}

			$response = array(
				'status' => LATEPOINT_STATUS_SUCCESS,
				'message' => __('Gift card deleted successfully.', 'latepoint-plus'),
			);
		} else {
			$response = array(
				'status' => LATEPOINT_STATUS_ERROR,
				'message' => __('Failed to delete gift card.', 'latepoint-plus'),
			);
		}

		$this->send_json($response);
	}

	/**
	 * View gift card transactions.
	 */
	public function transactions()
	{
		$gift_card_id = isset($this->params['id']) ? intval($this->params['id']) : 0;
		$gift_card = new OsGiftCardModel($gift_card_id);

		if (!$gift_card->id) {
			$this->send_json(array('status' => LATEPOINT_STATUS_ERROR, 'message' => __('Gift card not found.', 'latepoint-plus')));
			return;
		}

		$this->vars['gift_card'] = $gift_card;
		$this->vars['transactions'] = $gift_card->get_transactions();

		$this->format_render(__FUNCTION__);
	}

	/**
	 * Bulk generate gift cards.
	 */
	public function bulk_generate_form()
	{
		$this->format_render('bulk_generate');
	}

	/**
	 * Process bulk generation.
	 */
	public function bulk_generate()
	{
		$quantity = isset($this->params['quantity']) ? intval($this->params['quantity']) : 1;
		$balance = isset($this->params['balance']) ? floatval($this->params['balance']) : 0;
		$prefix = isset($this->params['prefix']) ? substr(preg_replace('/[^A-Z0-9]/', '', strtoupper(sanitize_text_field($this->params['prefix']))), 0, 10) : '';
		$expires_at = isset($this->params['expires_at']) ? sanitize_text_field($this->params['expires_at']) : '';

		// The expiry date must be a real date; accept the site's display format too.
		if ($expires_at !== '') {
			if (strpos($expires_at, '/') !== false && class_exists('OsWpDateTime')) {
				$expires_at = OsWpDateTime::os_date_to_db_format($expires_at);
			}
			$parsed = $expires_at ? date_create($expires_at) : false;
			if (!$parsed) {
				$this->send_json(array('status' => LATEPOINT_STATUS_ERROR, 'message' => __('The expiry date is not valid.', 'latepoint-plus')));
				return;
			}
			$expires_at = $parsed->format('Y-m-d');
		}

		if ($quantity < 1 || $quantity > 100) {
			$this->send_json(array('status' => LATEPOINT_STATUS_ERROR, 'message' => __('Quantity must be between 1 and 100.', 'latepoint-plus')));
			return;
		}

		if ($balance <= 0) {
			$this->send_json(array('status' => LATEPOINT_STATUS_ERROR, 'message' => __('Balance must be greater than 0.', 'latepoint-plus')));
			return;
		}

		$created = 0;
		$codes = array();

		for ($i = 0; $i < $quantity; $i++) {
			$gift_card = new OsGiftCardModel();
			$gift_card->code = OsGiftCardsHelper::generate_unique_code($prefix);
			$gift_card->initial_balance = $balance;
			$gift_card->current_balance = $balance;
			$gift_card->status = LATEPOINT_GIFT_CARD_STATUS_ACTIVE;
			$gift_card->expires_at = !empty($expires_at) ? $expires_at : null;

			if ($gift_card->save()) {
				$created++;
				$codes[] = $gift_card->code;
			}
		}

		if ($created > 0) {
			$response = array(
				'status' => LATEPOINT_STATUS_SUCCESS,
				'message' => sprintf(
					/* translators: %d: number of gift cards created */
					__('%d gift cards created successfully.', 'latepoint-plus'),
					$created
				),
				'codes' => $codes,
			);
		} else {
			$response = array(
				'status' => LATEPOINT_STATUS_ERROR,
				'message' => __('Failed to create gift cards.', 'latepoint-plus'),
			);
		}

		$this->send_json($response);
	}

	/**
	 * Check balance (admin AJAX).
	 */
	public function check_balance()
	{
		$code = isset($this->params['code']) ? sanitize_text_field($this->params['code']) : '';

		if (empty($code)) {
			$this->send_json(array('status' => LATEPOINT_STATUS_ERROR, 'message' => __('Please enter a gift card code.', 'latepoint-plus')));
			return;
		}

		$gift_card = new OsGiftCardModel();
		$gift_card = $gift_card->load_by_code($code);

		if (!$gift_card || !$gift_card->id) {
			$this->send_json(array('status' => LATEPOINT_STATUS_ERROR, 'message' => __('Gift card not found.', 'latepoint-plus')));
			return;
		}

		$response = array(
			'status' => LATEPOINT_STATUS_SUCCESS,
			'balance' => $gift_card->get_formatted_balance(),
			'balance_raw' => $gift_card->current_balance,
			'gift_card_status' => $gift_card->status,
			'is_valid' => $gift_card->is_valid(),
		);

		$this->send_json($response);
	}

	/**
	 * Check balance (public AJAX).
	 *
	 * Guess-limited, and every failure gives the same neutral answer, so this cannot be
	 * used to find out which codes exist or what state they are in.
	 */
	public function check_balance_public()
	{
		if (OsGiftCardsHelper::throttle_blocked('balance')) {
			$this->send_json(array('status' => LATEPOINT_STATUS_ERROR, 'message' => OsGiftCardsHelper::throttle_message()));
			return;
		}

		$code = isset($this->params['code']) ? sanitize_text_field($this->params['code']) : '';
		$gift_card = new OsGiftCardModel();
		$gift_card = $code !== '' ? $gift_card->load_by_code($code) : false;

		if (!$gift_card || !$gift_card->id || !$gift_card->is_valid()) {
			OsGiftCardsHelper::throttle_hit('balance');
			$this->send_json(array('status' => LATEPOINT_STATUS_ERROR, 'message' => OsGiftCardsHelper::invalid_message()));
			return;
		}

		// A card assigned to a customer only shows its balance to that customer.
		if (!empty($gift_card->customer_id) && (int) $gift_card->customer_id !== OsGiftCardsHelper::current_customer_id()) {
			OsGiftCardsHelper::throttle_hit('balance');
			$this->send_json(array('status' => LATEPOINT_STATUS_ERROR, 'message' => OsGiftCardsHelper::invalid_message()));
			return;
		}

		$this->send_json(array(
			'status' => LATEPOINT_STATUS_SUCCESS,
			'balance' => $gift_card->get_formatted_balance(),
		));
	}

	/**
	 * Cart UUID for a public request: the LatePoint cart cookie first, then the param.
	 *
	 * @return string
	 */
	private function request_cart_uuid()
	{
		$cart_uuid = '';
		if (class_exists('OsCartsHelper') && method_exists('OsCartsHelper', 'get_cart_uuid')) {
			$cart_uuid = OsCartsHelper::get_cart_uuid() ?: '';
		}
		if (empty($cart_uuid) && defined('LATEPOINT_CART_COOKIE') && isset($_COOKIE[LATEPOINT_CART_COOKIE])) {
			$cart_uuid = sanitize_text_field(wp_unslash($_COOKIE[LATEPOINT_CART_COOKIE]));
		}
		if (empty($cart_uuid) && isset($this->params['cart_uuid'])) {
			$cart_uuid = sanitize_text_field($this->params['cart_uuid']);
		}
		return OsGiftCardsHelper::clean_cart_uuid($cart_uuid);
	}

	/**
	 * Apply gift card to cart (public).
	 */
	public function apply()
	{
		$code = isset($this->params['code']) ? sanitize_text_field($this->params['code']) : '';

		if (empty($code)) {
			$this->send_json(array('status' => LATEPOINT_STATUS_ERROR, 'message' => __('Please enter a code.', 'latepoint-plus')));
			return;
		}

		if (OsGiftCardsHelper::throttle_blocked('apply')) {
			$this->send_json(array('status' => LATEPOINT_STATUS_ERROR, 'message' => OsGiftCardsHelper::throttle_message()));
			return;
		}

		// Check if it's a gift card.
		$result = OsGiftCardsHelper::is_gift_card_code($code);

		if (!$result['is_gift_card']) {
			// Not a gift card, let coupon system handle it.
			$this->send_json(array(
				'status' => 'not_gift_card',
				'is_gift_card' => false,
			));
			return;
		}

		// Validate gift card.
		$validation = OsGiftCardsHelper::validate_gift_card_for_use($code);

		if (!$validation['is_valid']) {
			OsGiftCardsHelper::throttle_hit('apply');
			$this->send_json(array(
				'status' => LATEPOINT_STATUS_ERROR,
				'message' => $validation['message'],
			));
			return;
		}

		$gift_card = $validation['gift_card'];

		$cart_uuid = $this->request_cart_uuid();
		if (!empty($cart_uuid)) {
			OsGiftCardsHelper::apply_gift_card_to_cart($gift_card, $cart_uuid);
		}

		$response = array(
			'status' => LATEPOINT_STATUS_SUCCESS,
			'message' => sprintf(
				/* translators: %s: gift card balance */
				__('Gift card applied! Available balance: %s', 'latepoint-plus'),
				$gift_card->get_formatted_balance()
			),
			'is_gift_card' => true,
			'gift_card_code' => $gift_card->code,
			'gift_card_balance_formatted' => $gift_card->get_formatted_balance(),
		);

		$this->send_json($response);
	}

	/**
	 * Remove gift card from cart (public).
	 */
	public function remove()
	{
		$cart_uuid = $this->request_cart_uuid();

		if (!empty($cart_uuid)) {
			// If credit was already reserved for a checkout attempt, give it back first.
			OsGiftCardsHelper::release_reservation($cart_uuid);
			OsGiftCardsHelper::remove_gift_card_from_cart($cart_uuid);
		}

		$response = array(
			'status' => LATEPOINT_STATUS_SUCCESS,
			'message' => __('Gift card removed.', 'latepoint-plus'),
		);

		$this->send_json($response);
	}

	/**
	 * Export gift cards to CSV.
	 */
	public function export_csv()
	{
		$gift_cards = new OsGiftCardModel();
		$gift_cards = $gift_cards->order_by('id desc')->get_results_as_models();

		$csv_data = array();
		$csv_data[] = array(
			__('ID', 'latepoint-plus'),
			__('Code', 'latepoint-plus'),
			__('Name', 'latepoint-plus'),
			__('Initial Balance', 'latepoint-plus'),
			__('Current Balance', 'latepoint-plus'),
			__('Status', 'latepoint-plus'),
			__('Expires At', 'latepoint-plus'),
			__('Created At', 'latepoint-plus'),
		);

		// Cells that start with = + - @ would be run as formulas by Excel/Sheets: prefix them.
		$safe = function ($value) {
			$value = (string) $value;
			return ($value !== '' && strpos("=+-@\t\r", $value[0]) !== false) ? "'" . $value : $value;
		};

		foreach ($gift_cards as $gift_card) {
			$csv_data[] = array(
				$gift_card->id,
				$safe($gift_card->code),
				$safe($gift_card->name),
				$gift_card->initial_balance,
				$gift_card->current_balance,
				$gift_card->get_nice_status(),
				$gift_card->expires_at,
				$gift_card->created_at,
			);
		}

		header('Content-Type: text/csv; charset=utf-8');
		header('Content-Disposition: attachment; filename=gift-cards-' . date('Y-m-d') . '.csv');

		$output = fopen('php://output', 'w');
		foreach ($csv_data as $row) {
			fputcsv($output, $row);
		}
		fclose($output);
		exit;
	}
}
