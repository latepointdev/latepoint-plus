<?php
/**
 * Gift Card Model
 *
 * @package LatePointGiftCards
 */

if (!defined('ABSPATH')) {
	exit;
}

/**
 * Class OsGiftCardModel
 */
class OsGiftCardModel extends OsModel
{

	public $id,
	$code,
	$name,
	$initial_balance,
	$current_balance,
	$status,
	$customer_id,
	$expires_at,
	$notes,
	$created_at,
	$updated_at;

	/** @var array|null Result of the last balance change (success, reason, ...). */
	public $last_result = null;

	/**
	 * Constructor.
	 *
	 * @param int $id Gift card ID.
	 */
	public function __construct($id = false)
	{
		parent::__construct();
		$this->table_name = LATEPOINT_TABLE_GIFT_CARDS;
		$this->nice_names = array(
			'code' => __('Code', 'latepoint-plus'),
			'name' => __('Name', 'latepoint-plus'),
			$this->table_name => __('Gift Card', 'latepoint-plus'),
		);

		if ($id) {
			$this->load_by_id($id);
		}
	}

	/**
	 * Get default statuses.
	 *
	 * @return array
	 */
	public static function get_statuses()
	{
		return apply_filters(
			'latepoint_gift_card_statuses',
			array(
				LATEPOINT_GIFT_CARD_STATUS_ACTIVE => __('Active', 'latepoint-plus'),
				LATEPOINT_GIFT_CARD_STATUS_INACTIVE => __('Inactive', 'latepoint-plus'),
				LATEPOINT_GIFT_CARD_STATUS_DEPLETED => __('Depleted', 'latepoint-plus'),
				LATEPOINT_GIFT_CARD_STATUS_EXPIRED => __('Expired', 'latepoint-plus'),
			)
		);
	}

	/**
	 * Get nice status name.
	 *
	 * @return string
	 */
	public function get_nice_status()
	{
		$statuses = self::get_statuses();
		return isset($statuses[$this->status]) ? $statuses[$this->status] : $this->status;
	}

	/**
	 * Get status CSS class.
	 *
	 * @return string
	 */
	public function get_status_class()
	{
		$classes = array(
			LATEPOINT_GIFT_CARD_STATUS_ACTIVE => 'status-green',
			LATEPOINT_GIFT_CARD_STATUS_INACTIVE => 'status-grey',
			LATEPOINT_GIFT_CARD_STATUS_DEPLETED => 'status-red',
			LATEPOINT_GIFT_CARD_STATUS_EXPIRED => 'status-red',
		);
		return isset($classes[$this->status]) ? $classes[$this->status] : '';
	}

	/**
	 * Load gift card by code.
	 *
	 * @param string $code Gift card code.
	 * @return OsGiftCardModel|false
	 */
	public function load_by_code($code)
	{
		$code = strtoupper(trim($code));
		return $this->where(array('code' => $code))->set_limit(1)->get_results_as_models();
	}

	/**
	 * Check if gift card is valid for use.
	 *
	 * @return bool
	 */
	public function is_valid()
	{
		// Must be active.
		if ($this->status !== LATEPOINT_GIFT_CARD_STATUS_ACTIVE) {
			return false;
		}

		// Check expiration.
		if (!empty($this->expires_at) && $this->expires_at !== '0000-00-00' && $this->expires_at !== '0000-00-00 00:00:00') {
			if (substr((string) $this->expires_at, 0, 10) < self::today()) {
				return false;
			}
		}

		// Must have balance.
		if (!$this->has_balance()) {
			return false;
		}

		return true;
	}

	/**
	 * Check if gift card has balance.
	 *
	 * @return bool
	 */
	public function has_balance()
	{
		return floatval($this->current_balance) > 0;
	}

	/**
	 * Get available balance.
	 *
	 * @return float
	 */
	public function get_available_balance()
	{
		return floatval($this->current_balance);
	}

	/**
	 * Get formatted balance.
	 *
	 * @return string
	 */
	public function get_formatted_balance()
	{
		if (class_exists('OsMoneyHelper')) {
			return OsMoneyHelper::format_price($this->current_balance, true, false);
		}
		return number_format(floatval($this->current_balance), 2);
	}

	/**
	 * Get formatted initial balance.
	 *
	 * @return string
	 */
	public function get_formatted_initial_balance()
	{
		if (class_exists('OsMoneyHelper')) {
			return OsMoneyHelper::format_price($this->initial_balance, true, false);
		}
		return number_format(floatval($this->initial_balance), 2);
	}

	/**
	 * Today's date (Y-m-d) in the site's timezone. Expiry is "valid through the end of
	 * the expiry date" in the shop's own time, not the server's.
	 *
	 * @return string
	 */
	public static function today()
	{
		return function_exists('wp_date') ? wp_date('Y-m-d') : gmdate('Y-m-d');
	}

	/**
	 * Turn user input ("$1,250.50", " 25 ") into a non-negative number. A negative value
	 * becomes 0 instead of silently turning positive. Null stays null.
	 *
	 * @param mixed $value Raw value.
	 * @return float|null
	 */
	public static function clean_amount($value)
	{
		if ($value === null) {
			return null;
		}
		$value = trim((string) $value);
		if ($value === '' || strpos($value, '-') !== false) {
			return 0.0;
		}
		return max(0.0, floatval(preg_replace('/[^0-9.]/', '', $value)));
	}

	/**
	 * Format a money amount for a DECIMAL(20,4) column without float artefacts.
	 *
	 * @param float|string $amount Amount.
	 * @return string
	 */
	public static function db_amount($amount)
	{
		return number_format(round((float) $amount, 4), 4, '.', '');
	}

	/**
	 * Current time in the format LatePoint stores in the database (UTC).
	 *
	 * @return string
	 */
	public static function now_db()
	{
		if (class_exists('OsTimeHelper') && method_exists('OsTimeHelper', 'now_datetime_in_db_format')) {
			return OsTimeHelper::now_datetime_in_db_format();
		}
		return gmdate('Y-m-d H:i:s');
	}

	/**
	 * Apply a signed change to the stored balance in ONE atomic SQL statement and write the
	 * ledger row in the same database transaction.
	 *
	 * The balance check, the subtraction and the status change all happen inside the
	 * UPDATE, so two simultaneous requests can never both spend the same money: the second
	 * one matches zero rows and fails. Nothing here reads the balance into PHP first.
	 *
	 * @param float       $delta           Positive adds credit, negative removes it.
	 * @param string      $type            Ledger transaction type.
	 * @param int|null    $order_id        Order ID.
	 * @param int|null    $customer_id     Customer making the change (null = unknown / guest).
	 * @param string|null $notes           Ledger note.
	 * @param string|null $reference       Reservation reference (e.g. "cart:<uuid>").
	 * @param bool        $enforce_rules   When removing credit: require active, unexpired and
	 *                                     customer-matching card. Admin adjustments pass false.
	 * @return array {success, reason, balance_before, balance_after, transaction_id}
	 */
	protected function apply_balance_change($delta, $type, $order_id = null, $customer_id = null, $notes = null, $reference = null, $enforce_rules = true)
	{
		global $wpdb;

		$fail = function ($reason) {
			return array('success' => false, 'reason' => $reason, 'balance_before' => null, 'balance_after' => null, 'transaction_id' => null);
		};

		$delta = round((float) $delta, 4);
		if (empty($this->id) || $delta == 0) {
			return $fail('invalid');
		}

		$cards = LATEPOINT_TABLE_GIFT_CARDS;
		$ledger = LATEPOINT_TABLE_GIFT_CARD_TRANSACTIONS;
		$now = self::now_db();
		$amount = self::db_amount(abs($delta));
		$active = LATEPOINT_GIFT_CARD_STATUS_ACTIVE;
		$depleted = LATEPOINT_GIFT_CARD_STATUS_DEPLETED;

		$wpdb->query('START TRANSACTION');

		if ($delta < 0) {
			if ($enforce_rules) {
				$sql = $wpdb->prepare(
					"UPDATE {$cards} SET
						status = CASE WHEN current_balance - %s <= 0 THEN %s ELSE status END,
						current_balance = current_balance - %s,
						updated_at = %s
					WHERE id = %d
						AND status = %s
						AND current_balance >= %s
						AND (expires_at IS NULL OR expires_at >= %s)
						AND (customer_id IS NULL OR customer_id = 0 OR customer_id = %d)",
					$amount, $depleted, $amount, $now, $this->id, $active, $amount, self::today(), (int) $customer_id
				);
			} else {
				$sql = $wpdb->prepare(
					"UPDATE {$cards} SET
						status = CASE WHEN status = %s AND current_balance - %s <= 0 THEN %s ELSE status END,
						current_balance = current_balance - %s,
						updated_at = %s
					WHERE id = %d AND current_balance >= %s",
					$active, $amount, $depleted, $amount, $now, $this->id, $amount
				);
			}
		} else {
			$sql = $wpdb->prepare(
				"UPDATE {$cards} SET
					status = CASE WHEN status = %s THEN %s ELSE status END,
					current_balance = current_balance + %s,
					updated_at = %s
				WHERE id = %d",
				$depleted, $active, $amount, $now, $this->id
			);
		}

		$affected = $wpdb->query($sql);
		if (!$affected) {
			$wpdb->query('ROLLBACK');
			return $fail($delta < 0 ? 'rejected' : 'db_error');
		}

		// Read the balance back inside the same transaction so the ledger is exact.
		$row = $wpdb->get_row($wpdb->prepare("SELECT current_balance, status FROM {$cards} WHERE id = %d", $this->id));
		if (!$row) {
			$wpdb->query('ROLLBACK');
			return $fail('db_error');
		}
		$balance_after = self::db_amount($row->current_balance);
		$balance_before = self::db_amount((float) $balance_after - $delta);

		$inserted = $wpdb->insert(
			$ledger,
			array(
				'gift_card_id' => $this->id,
				'order_id' => $order_id ? (int) $order_id : null,
				'customer_id' => $customer_id ? (int) $customer_id : null,
				'amount' => $amount,
				'balance_before' => $balance_before,
				'balance_after' => $balance_after,
				'transaction_type' => $type,
				'reference' => $reference,
				'notes' => $notes,
				'created_at' => $now,
			)
		);
		if (!$inserted) {
			$wpdb->query('ROLLBACK');
			return $fail('db_error');
		}
		$transaction_id = (int) $wpdb->insert_id;
		$wpdb->query('COMMIT');

		// Keep this in-memory object in step with the database.
		$this->current_balance = $balance_after;
		$this->status = $row->status;

		return array(
			'success' => true,
			'reason' => '',
			'balance_before' => $balance_before,
			'balance_after' => $balance_after,
			'transaction_id' => $transaction_id,
		);
	}

	/**
	 * Deduct balance from gift card (atomic).
	 *
	 * Fails (returns false) when the card is not active, expired, has too little credit, or
	 * is assigned to a customer other than $customer_id. A card assigned to a customer can
	 * never be spent without a matching customer ID.
	 *
	 * @param float       $amount      Amount to deduct.
	 * @param int|null    $order_id    Order ID (optional).
	 * @param int|null    $customer_id Customer ID. Required for customer-assigned cards.
	 * @param string|null $notes       Notes (optional).
	 * @param string|null $reference   Reservation reference (optional).
	 * @return bool
	 */
	public function deduct_balance($amount, $order_id = null, $customer_id = null, $notes = null, $reference = null)
	{
		$amount = floatval($amount);
		if ($amount <= 0) {
			return false;
		}

		$result = $this->apply_balance_change(-$amount, LATEPOINT_GIFT_CARD_TRANSACTION_CHARGE, $order_id, $customer_id, $notes, $reference, true);
		$this->last_result = $result;

		if ($result['success']) {
			$transaction = new OsGiftCardTransactionModel($result['transaction_id']);
			do_action('latepoint_gift_card_balance_deducted', $this, $amount, $transaction);
			return true;
		}

		return false;
	}

	/**
	 * Add balance to gift card (refund or top-up), atomically.
	 *
	 * @param float       $amount           Amount to add.
	 * @param string      $transaction_type Transaction type.
	 * @param int|null    $order_id         Order ID (optional).
	 * @param int|null    $customer_id      Customer ID (optional).
	 * @param string|null $notes            Notes (optional).
	 * @return bool
	 */
	public function add_balance($amount, $transaction_type = LATEPOINT_GIFT_CARD_TRANSACTION_ADJUSTMENT, $order_id = null, $customer_id = null, $notes = null)
	{
		$amount = floatval($amount);
		if ($amount <= 0) {
			return false;
		}

		$result = $this->apply_balance_change($amount, $transaction_type, $order_id, $customer_id, $notes, null, false);
		$this->last_result = $result;

		if ($result['success']) {
			$transaction = new OsGiftCardTransactionModel($result['transaction_id']);
			do_action('latepoint_gift_card_balance_added', $this, $amount, $transaction);
			return true;
		}

		return false;
	}

	/**
	 * Manual admin adjustment (positive or negative). Bypasses customer / expiry rules but
	 * can never take the balance below zero. Always writes an adjustment ledger row.
	 *
	 * @param float       $delta Signed amount.
	 * @param string|null $notes Note.
	 * @return bool
	 */
	public function adjust_balance($delta, $notes = null)
	{
		$delta = floatval($delta);
		if ($delta == 0) {
			return false;
		}
		$result = $this->apply_balance_change($delta, LATEPOINT_GIFT_CARD_TRANSACTION_ADJUSTMENT, null, null, $notes, null, false);
		$this->last_result = $result;
		return $result['success'];
	}

	/**
	 * Get transactions for this gift card.
	 *
	 * @return array
	 */
	public function get_transactions()
	{
		$transaction = new OsGiftCardTransactionModel();
		return $transaction->where(array('gift_card_id' => $this->id))->order_by('created_at DESC')->get_results_as_models();
	}

	/**
	 * Get customer object.
	 *
	 * @return OsCustomerModel|null
	 */
	public function get_customer()
	{
		if (!empty($this->customer_id) && class_exists('OsCustomerModel')) {
			$customer = new OsCustomerModel($this->customer_id);
			if ($customer->id) {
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
	public function get_display_name()
	{
		if (!empty($this->name)) {
			return $this->name;
		}
		return $this->code;
	}

	/**
	 * Get properties to validate.
	 *
	 * @return array
	 */
	protected function properties_to_validate()
	{
		$validations = array(
			'code' => array('presence', 'uniqueness'),
			'initial_balance' => array('presence'),
			'current_balance' => array('presence'),
			'status' => array('presence'),
		);
		return $validations;
	}

	/**
	 * Get allowed params for mass assignment.
	 *
	 * @return array
	 */
	protected function allowed_params($role = 'admin')
	{
		// current_balance is deliberately NOT mass-assignable: balances only change through
		// deduct_balance(), add_balance() and adjust_balance(), which are atomic and logged.
		$allowed = array(
			'id',
			'code',
			'name',
			'initial_balance',
			'status',
			'customer_id',
			'expires_at',
			'notes',
		);
		return $allowed;
	}

	/**
	 * Get params to save to database.
	 *
	 * @return array
	 */
	protected function params_to_save($role = 'admin')
	{
		$params_to_save = array(
			'id',
			'code',
			'name',
			'status',
			'customer_id',
			'expires_at',
			'notes',
			'created_at',
			'updated_at',
		);
		// Balances are written only when the card is first created. After that the stored
		// balance is changed solely by the atomic SQL in apply_balance_change(), so saving
		// the edit form can never overwrite credit spent in the meantime.
		if ($this->is_new_record()) {
			$params_to_save[] = 'initial_balance';
			$params_to_save[] = 'current_balance';
		}
		return $params_to_save;
	}

	/**
	 * Before save hook.
	 */
	protected function before_save()
	{
		// Normalize code to uppercase.
		if (!empty($this->code)) {
			$this->code = strtoupper(trim($this->code));
		}

		// Sanitize balance fields — strip currency symbols, commas, spaces.
		$this->initial_balance = self::clean_amount($this->initial_balance);
		$this->current_balance = self::clean_amount($this->current_balance);

		// Handle expiration date formatting.
		if (empty($this->expires_at) || $this->expires_at === '0000-00-00' || $this->expires_at === '0000-00-00 00:00:00') {
			$this->expires_at = null;
		} elseif (strpos($this->expires_at, '/') !== false && class_exists('OsWpDateTime')) {
			$this->expires_at = OsWpDateTime::os_date_to_db_format($this->expires_at);
		}

		// Set initial balance equal to current if new.
		if ($this->is_new_record() && empty($this->current_balance)) {
			$this->current_balance = $this->initial_balance;
		}

		// Set default status.
		if (empty($this->status)) {
			$this->status = LATEPOINT_GIFT_CARD_STATUS_ACTIVE;
		}
	}

	/**
	 * After create hook.
	 */
	protected function after_create()
	{
		// Log initial load transaction.
		$transaction = new OsGiftCardTransactionModel();
		$transaction->gift_card_id = $this->id;
		$transaction->amount = $this->initial_balance;
		$transaction->balance_before = 0;
		$transaction->balance_after = $this->current_balance;
		$transaction->transaction_type = LATEPOINT_GIFT_CARD_TRANSACTION_INITIAL_LOAD;
		$transaction->notes = __('Initial gift card load', 'latepoint-plus');
		$transaction->save();

		do_action('latepoint_gift_card_created', $this);
	}

	/**
	 * After save hook.
	 */
	protected function after_save()
	{
		do_action('latepoint_gift_card_saved', $this);
	}
}

// Define status constants.
if (!defined('LATEPOINT_GIFT_CARD_STATUS_ACTIVE')) {
	define('LATEPOINT_GIFT_CARD_STATUS_ACTIVE', 'active');
}
if (!defined('LATEPOINT_GIFT_CARD_STATUS_INACTIVE')) {
	define('LATEPOINT_GIFT_CARD_STATUS_INACTIVE', 'inactive');
}
if (!defined('LATEPOINT_GIFT_CARD_STATUS_DEPLETED')) {
	define('LATEPOINT_GIFT_CARD_STATUS_DEPLETED', 'depleted');
}
if (!defined('LATEPOINT_GIFT_CARD_STATUS_EXPIRED')) {
	define('LATEPOINT_GIFT_CARD_STATUS_EXPIRED', 'expired');
}

// Define transaction type constants.
if (!defined('LATEPOINT_GIFT_CARD_TRANSACTION_CHARGE')) {
	define('LATEPOINT_GIFT_CARD_TRANSACTION_CHARGE', 'charge');
}
if (!defined('LATEPOINT_GIFT_CARD_TRANSACTION_REFUND')) {
	define('LATEPOINT_GIFT_CARD_TRANSACTION_REFUND', 'refund');
}
if (!defined('LATEPOINT_GIFT_CARD_TRANSACTION_ADJUSTMENT')) {
	define('LATEPOINT_GIFT_CARD_TRANSACTION_ADJUSTMENT', 'adjustment');
}
if (!defined('LATEPOINT_GIFT_CARD_TRANSACTION_INITIAL_LOAD')) {
	define('LATEPOINT_GIFT_CARD_TRANSACTION_INITIAL_LOAD', 'initial_load');
}
