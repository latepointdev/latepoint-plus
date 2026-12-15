<?php
/**
 * One sale made through a gift card sales link.
 *
 * @package LatePointPlus
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class OsGiftCardPurchaseModel extends OsModel {

	public $id,
		$offer_id,
		$order_id,
		$invoice_id,
		$offer_name,
		$buyer_name,
		$buyer_email,
		$recipient_name,
		$recipient_email,
		$message,
		$deliver_on,
		$delivered_at,
		$view_token,
		$price,
		$value,
		$valid_days,
		$service_ids,
		$gift_card_id,
		$status,
		$created_at,
		$updated_at;

	public function __construct( $id = false ) {
		parent::__construct();
		$this->table_name = LATEPOINT_TABLE_GIFT_CARD_PURCHASES;
		if ( $id ) {
			$this->load_by_id( $id );
		}
	}

	public function get_card_url() {
		return add_query_arg( 'lpgc_card', $this->view_token, home_url( '/' ) );
	}

	protected function before_save() {
		foreach ( array( 'deliver_on', 'delivered_at' ) as $field ) {
			if ( empty( $this->$field ) || '0000-00-00' === $this->$field ) {
				$this->$field = null;
			}
		}
		if ( empty( $this->view_token ) ) {
			$this->view_token = strtolower( wp_generate_password( 32, false ) );
		}
	}

	protected function properties_to_validate( $alternative_validation = false ) {
		return array(
			'order_id'    => array( 'presence' ),
			'buyer_email' => array( 'presence' ),
		);
	}

	protected function params_to_save( $role = 'admin' ) {
		return array( 'id', 'offer_id', 'order_id', 'invoice_id', 'offer_name', 'buyer_name', 'buyer_email', 'recipient_name', 'recipient_email', 'message', 'deliver_on', 'delivered_at', 'view_token', 'price', 'value', 'valid_days', 'service_ids', 'gift_card_id', 'status', 'created_at', 'updated_at' );
	}

	protected function allowed_params( $role = 'admin' ) {
		return array();
	}
}
