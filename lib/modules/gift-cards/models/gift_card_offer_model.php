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

	public function get_url() {
		return add_query_arg( 'lpgc_buy', $this->token, home_url( '/' ) );
	}

	protected function before_save() {
		if ( empty( $this->token ) ) {
			$this->token = strtolower( wp_generate_password( 24, false ) );
		}
		if ( empty( $this->status ) ) {
			$this->status = 'active';
		}
		$this->valid_days = max( 0, intval( $this->valid_days ) );
	}

	protected function properties_to_validate( $alternative_validation = false ) {
		return array(
			'name'  => array( 'presence' ),
			'price' => array( 'presence' ),
			'value' => array( 'presence' ),
		);
	}

	protected function params_to_save( $role = 'admin' ) {
		return array( 'id', 'token', 'name', 'price', 'value', 'valid_days', 'status', 'created_at', 'updated_at' );
	}

	protected function allowed_params( $role = 'admin' ) {
		return array( 'name', 'price', 'value', 'valid_days', 'status' );
	}
}
