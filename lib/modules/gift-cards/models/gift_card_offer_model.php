<?php
/**
 * A gift card that can be bought through a sales link.
 *
 * @package LatePointPlus
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class OsGiftCardOfferModel extends OsModel {

	public $id,
		$token,
		$name,
		$price,
		$value,
		$valid_days,
		$custom_amount,
		$min_amount,
		$max_amount,
		$amount_presets,
		$bonus_percent,
		$service_ids,
		$status,
		$created_at,
		$updated_at;

	public function __construct( $id = false ) {
		parent::__construct();
		$this->table_name = LATEPOINT_TABLE_GIFT_CARD_OFFERS;
		if ( $id ) {
			$this->load_by_id( $id );
		}
	}

	/**
	 * Services a package is limited to; empty means the card works for any service.
	 *
	 * @return int[]
	 */
	public function get_service_ids() {
		return OsGiftCardsHelper::parse_service_ids( $this->service_ids );
	}

	public function get_service_names() {
		$names = array();
		foreach ( $this->get_service_ids() as $id ) {
			$service = new OsServiceModel( $id );
			if ( ! empty( $service->id ) ) {
				$names[] = $service->name;
			}
		}
		return $names;
	}

	public function get_url() {
		return add_query_arg( 'lpgc_buy', $this->token, home_url( '/' ) );
	}

	/** Highest amount a buyer can enter, whatever the offer says. */
	const HARD_MAX_AMOUNT = 10000;

	/**
	 * Does the buyer type the amount (instead of a fixed price)?
	 */
	public function is_custom() {
		return ! empty( $this->custom_amount ) && floatval( $this->min_amount ) > 0;
	}

	public function get_min_amount() {
		return max( 0.01, round( floatval( $this->min_amount ), 2 ) );
	}

	public function get_max_amount() {
		$max = round( floatval( $this->max_amount ), 2 );
		return ( $max > 0 ) ? (float) min( $max, self::HARD_MAX_AMOUNT ) : (float) self::HARD_MAX_AMOUNT;
	}

	/**
	 * Quick-pick amounts, only those the buyer is allowed to enter.
	 *
	 * @return float[]
	 */
	public function get_presets() {
		$list = array();
		foreach ( preg_split( '/[\s,;]+/', (string) $this->amount_presets, -1, PREG_SPLIT_NO_EMPTY ) as $part ) {
			$amount = round( floatval( $part ), 2 );
			if ( $amount >= $this->get_min_amount() && $amount <= $this->get_max_amount() ) {
				$list[ (string) $amount ] = $amount;
			}
		}
		$list = array_values( $list );
		sort( $list );
		return array_slice( $list, 0, 6 );
	}

	/**
	 * Check an amount typed by a buyer.
	 *
	 * @param mixed $amount Raw amount.
	 * @return float|WP_Error Clean amount, or an error that can be shown.
	 */
	public function validate_amount( $amount ) {
		if ( is_string( $amount ) && preg_match( '/^\s*-/', $amount ) ) {
			$amount = ''; // A negative amount is not an amount.
		}
		// Read it the way LatePoint reads money fields: the shop's decimal separator, thousands separators ignored.
		$amount = is_scalar( $amount ) ? OsMoneyHelper::convert_amount_from_money_input_to_db_format( (string) $amount ) : '';
		$amount = ( '' !== $amount && floatval( $amount ) > 0 ) ? $amount : '';
		if ( '' === $amount || ! is_numeric( $amount ) ) {
			return new WP_Error( 'lpgc_amount', __( 'Please enter an amount.', 'latepoint-plus' ) );
		}
		$amount = round( floatval( $amount ), 2 );
		$min    = $this->get_min_amount();
		$max    = $this->get_max_amount();
		if ( $amount < $min || $amount > $max ) {
			return new WP_Error(
				'lpgc_amount',
				sprintf(
					/* translators: 1: smallest amount, 2: largest amount */
					__( 'Please enter an amount between %1$s and %2$s.', 'latepoint-plus' ),
					OsMoneyHelper::format_price( $min, true, true ),
					OsMoneyHelper::format_price( $max, true, true )
				)
			);
		}
		return $amount;
	}

	/**
	 * Credit a given payment buys: the amount plus the bonus, if the offer has one.
	 */
	public function value_for_amount( $amount ) {
		return round( floatval( $amount ) * ( 1 + max( 0, floatval( $this->bonus_percent ) ) / 100 ), 2 );
	}

	protected function before_save() {
		if ( empty( $this->token ) ) {
			$this->token = strtolower( wp_generate_password( 24, false ) );
		}
		if ( empty( $this->status ) ) {
			$this->status = 'active';
		}
		$this->service_ids   = OsGiftCardsHelper::service_ids_to_string( $this->service_ids );
		$this->valid_days    = max( 0, intval( $this->valid_days ) );
		$this->custom_amount = empty( $this->custom_amount ) ? 0 : 1;
		$this->bonus_percent = max( 0, min( 500, floatval( $this->bonus_percent ) ) );
		$this->min_amount    = max( 0, floatval( $this->min_amount ) );
		$this->max_amount    = max( 0, floatval( $this->max_amount ) );
		if ( $this->custom_amount ) {
			// price / value stay filled in so lists and sort order keep working: they show the smallest card.
			$this->price = $this->get_min_amount();
			$this->value = $this->value_for_amount( $this->price );
		}
	}

	protected function properties_to_validate( $alternative_validation = false ) {
		return array(
			'name'  => array( 'presence' ),
			'price' => array( 'presence' ),
			'value' => array( 'presence' ),
		);
	}

	protected function params_to_save( $role = 'admin' ) {
		return array( 'id', 'token', 'name', 'price', 'value', 'valid_days', 'custom_amount', 'min_amount', 'max_amount', 'amount_presets', 'bonus_percent', 'service_ids', 'status', 'created_at', 'updated_at' );
	}

	protected function allowed_params( $role = 'admin' ) {
		return array( 'name', 'price', 'value', 'valid_days', 'custom_amount', 'min_amount', 'max_amount', 'amount_presets', 'bonus_percent', 'service_ids', 'status' );
	}
}
