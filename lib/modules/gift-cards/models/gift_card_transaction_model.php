<?php
/**
 * Gift Card Transaction Model
 *
 * @package LatePointGiftCards
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class OsGiftCardTransactionModel
 */
class OsGiftCardTransactionModel extends OsModel {

	public $id,
		$gift_card_id,
		$order_id,
		$customer_id,
		$amount,
		$balance_before,
		$balance_after,
		$transaction_type,
		$reference,
		$notes,
		$created_at;

	/**
	 * Constructor.
	 *
	 * @param int $id Transaction ID.
	 */
	public function __construct( $id = false ) {
		parent::__construct();
		$this->table_name = LATEPOINT_TABLE_GIFT_CARD_TRANSACTIONS;
		$this->nice_names = array(
			'gift_card_id' => __( 'Gift Card', 'latepoint-plus' ),
			'amount'       => __( 'Amount', 'latepoint-plus' ),
		);

		if ( $id ) {
			$this->load_by_id( $id );
		}
	}

	/**
	 * Get transaction types.
	 *
	 * @return array
	 */
	public static function get_transaction_types() {
		return array(
			LATEPOINT_GIFT_CARD_TRANSACTION_CHARGE       => __( 'Charge', 'latepoint-plus' ),
			LATEPOINT_GIFT_CARD_TRANSACTION_REFUND       => __( 'Refund', 'latepoint-plus' ),
			LATEPOINT_GIFT_CARD_TRANSACTION_ADJUSTMENT   => __( 'Adjustment', 'latepoint-plus' ),
			LATEPOINT_GIFT_CARD_TRANSACTION_INITIAL_LOAD => __( 'Initial Load', 'latepoint-plus' ),
		);
	}

	/**
	 * Get nice transaction type name.
	 *
	 * @return string
	 */
	public function get_nice_transaction_type() {
		$types = self::get_transaction_types();
		return isset( $types[ $this->transaction_type ] ) ? $types[ $this->transaction_type ] : $this->transaction_type;
	}

	/**
	 * Get transaction type CSS class.
	 *
	 * @return string
	 */
	public function get_transaction_type_class() {
		$classes = array(
			LATEPOINT_GIFT_CARD_TRANSACTION_CHARGE       => 'transaction-charge',
			LATEPOINT_GIFT_CARD_TRANSACTION_REFUND       => 'transaction-refund',
			LATEPOINT_GIFT_CARD_TRANSACTION_ADJUSTMENT   => 'transaction-adjustment',
			LATEPOINT_GIFT_CARD_TRANSACTION_INITIAL_LOAD => 'transaction-initial',
		);
		return isset( $classes[ $this->transaction_type ] ) ? $classes[ $this->transaction_type ] : '';
	}

	/**
	 * Get formatted amount.
	 *
	 * @return string
	 */
	public function get_formatted_amount() {
		$prefix = '';
		if ( in_array( $this->transaction_type, array( LATEPOINT_GIFT_CARD_TRANSACTION_REFUND, LATEPOINT_GIFT_CARD_TRANSACTION_INITIAL_LOAD, LATEPOINT_GIFT_CARD_TRANSACTION_ADJUSTMENT ), true ) ) {
			// Check if adjustment is positive.
			if ( $this->transaction_type === LATEPOINT_GIFT_CARD_TRANSACTION_ADJUSTMENT ) {
				$prefix = floatval( $this->balance_after ) > floatval( $this->balance_before ) ? '+' : '-';
			} else {
				$prefix = '+';
			}
		} else {
			$prefix = '-';
		}

		if ( class_exists( 'OsMoneyHelper' ) ) {
			return $prefix . OsMoneyHelper::format_price( abs( $this->amount ), true, false );
		}
		return $prefix . number_format( abs( floatval( $this->amount ) ), 2 );
	}

	/**
	 * Get formatted balance before.
	 *
	 * @return string
	 */
	public function get_formatted_balance_before() {
		if ( class_exists( 'OsMoneyHelper' ) ) {
			return OsMoneyHelper::format_price( $this->balance_before, true, false );
		}
		return number_format( floatval( $this->balance_before ), 2 );
	}

	/**
	 * Get formatted balance after.
	 *
	 * @return string
	 */
	public function get_formatted_balance_after() {
		if ( class_exists( 'OsMoneyHelper' ) ) {
			return OsMoneyHelper::format_price( $this->balance_after, true, false );
		}
		return number_format( floatval( $this->balance_after ), 2 );
	}

	/**
	 * Get gift card object.
	 *
	 * @return OsGiftCardModel|null
	 */
	public function get_gift_card() {
		if ( ! empty( $this->gift_card_id ) ) {
			$gift_card = new OsGiftCardModel( $this->gift_card_id );
			if ( $gift_card->id ) {
				return $gift_card;
			}
		}
		return null;
	}

	/**
	 * Get order object.
	 *
	 * @return OsOrderModel|null
	 */
	public function get_order() {
		if ( ! empty( $this->order_id ) && class_exists( 'OsOrderModel' ) ) {
			$order = new OsOrderModel( $this->order_id );
			if ( $order->id ) {
				return $order;
			}
		}
		return null;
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
	 * Get formatted date.
	 *
	 * @return string
	 */
	public function get_formatted_date() {
		if ( empty( $this->created_at ) ) {
			return '';
		}

		if ( class_exists( 'OsTimeHelper' ) ) {
			return OsTimeHelper::nice_date_with_time( $this->created_at );
		}

		return date_i18n( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), strtotime( $this->created_at ) );
	}

	/**
	 * Get properties to validate.
	 *
	 * @return array
	 */
	protected function properties_to_validate() {
		$validations = array(
			'gift_card_id'     => array( 'presence' ),
			'amount'           => array( 'presence' ),
			'transaction_type' => array( 'presence' ),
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
			'gift_card_id',
			'order_id',
			'customer_id',
			'amount',
			'balance_before',
			'balance_after',
			'transaction_type',
			'notes',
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
			'gift_card_id',
			'order_id',
			'customer_id',
			'amount',
			'balance_before',
			'balance_after',
			'transaction_type',
			'notes',
			'created_at',
		);
		return $params_to_save;
	}
}
