<?php
/**
 * Sales links admin.
 *
 * @package LatePointPlus
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class OsGiftCardOffersController extends OsController {

	public function __construct() {
		parent::__construct();
		$this->views_folder        = LATEPOINT_GIFT_CARDS_MODULE_PATH . 'views/gift_card_offers/';
		$this->vars['page_header'] = OsMenuHelper::get_menu_items_by_id( 'gift_cards' );
	}

	public function index() {
		$offers = new OsGiftCardOfferModel();
		$sales  = new OsGiftCardPurchaseModel();

		$this->vars['offers']    = $offers->order_by( 'id desc' )->get_results_as_models();
		$this->vars['sales']     = $sales->where( array( 'status !=' => 'pending' ) )->order_by( 'id desc' )->set_limit( 25 )->get_results_as_models();
		$this->vars['can_sell']  = OsPaymentsHelper::is_accepting_payments();

		$this->format_render( __FUNCTION__ );
	}

	public function new_form() {
		$this->vars['offer'] = new OsGiftCardOfferModel();
		$this->format_render( 'form' );
	}

	public function edit_form() {
		$this->vars['offer'] = $this->load_or_fail( isset( $this->params['id'] ) ? $this->params['id'] : 0 );
		$this->format_render( 'form' );
	}

	public function save() {
		$this->check_nonce( 'lpgc_save_offer' );
		$input = isset( $this->params['offer'] ) ? (array) $this->params['offer'] : array();

		$offer = empty( $input['id'] ) ? new OsGiftCardOfferModel() : $this->load_or_fail( $input['id'] );

		$money = function ( $key ) use ( $input ) {
			return isset( $input[ $key ] ) ? round( floatval( OsMoneyHelper::convert_amount_from_money_input_to_db_format( (string) $input[ $key ] ) ), 2 ) : 0.0;
		};

		$offer->name       = sanitize_text_field( isset( $input['name'] ) ? $input['name'] : '' );
		$offer->valid_days = intval( isset( $input['valid_days'] ) ? $input['valid_days'] : 0 );
		$offer->service_ids = OsGiftCardsHelper::service_ids_to_string( isset( $input['service_ids'] ) ? $input['service_ids'] : '' );
		$offer->status     = isset( $input['status'] ) && 'inactive' === $input['status'] ? 'inactive' : 'active';

		$offer->custom_amount = ( isset( $input['custom_amount'] ) && 'on' === $input['custom_amount'] ) ? 1 : 0;
		if ( $offer->custom_amount ) {
			$offer->min_amount     = $money( 'min_amount' );
			$offer->max_amount     = $money( 'max_amount' );
			$offer->bonus_percent  = isset( $input['bonus_percent'] ) ? round( floatval( str_replace( ',', '.', (string) $input['bonus_percent'] ) ), 2 ) : 0;
			$offer->amount_presets = isset( $input['amount_presets'] ) ? substr( preg_replace( '/[^0-9.,\s]/', '', (string) $input['amount_presets'] ), 0, 120 ) : '';
			$offer->price          = $offer->min_amount;
			$offer->value          = $offer->min_amount;

			if ( '' === $offer->name || $offer->min_amount <= 0 ) {
				$this->respond( false, __( 'Enter a name and the smallest amount a buyer can choose.', 'latepoint-plus' ) );
			}
			if ( $offer->max_amount > 0 && $offer->max_amount < $offer->min_amount ) {
				$this->respond( false, __( 'The largest amount must not be lower than the smallest amount.', 'latepoint-plus' ) );
			}
		} else {
			$offer->price = $money( 'price' );
			$offer->value = $money( 'value' );
			if ( '' === $offer->name || $offer->price <= 0 || $offer->value <= 0 ) {
				$this->respond( false, __( 'Enter a name, a price and a value greater than 0.', 'latepoint-plus' ) );
			}
		}
		if ( ! $offer->save() ) {
			$this->respond( false, $offer->get_error_messages() );
		}
		$this->respond( true, __( 'Sales link saved.', 'latepoint-plus' ) );
	}

	/**
	 * One click: 20, 30 and 40 gift cards, priced at face value.
	 */
	public function create_starters() {
		$this->check_nonce( 'lpgc_starters' );

		$existing = new OsGiftCardOfferModel();
		if ( (int) $existing->count() > 0 ) {
			$this->respond( false, __( 'You already have gift cards on sale.', 'latepoint-plus' ) );
		}

		foreach ( array( 20, 30, 40 ) as $amount ) {
			$offer             = new OsGiftCardOfferModel();
			/* translators: %s: amount */
			$offer->name       = html_entity_decode( sprintf( __( '%s Gift Card', 'latepoint-plus' ), OsMoneyHelper::format_price( $amount, true, true ) ), ENT_QUOTES, 'UTF-8' );
			$offer->price      = $amount;
			$offer->value      = $amount;
			$offer->valid_days = 365;
			$offer->save();
		}

		$this->respond( true, __( 'Three gift cards added.', 'latepoint-plus' ) );
	}

	public function destroy() {
		$id = isset( $this->params['id'] ) ? intval( $this->params['id'] ) : 0;
		$this->check_nonce( 'lpgc_delete_offer_' . $id );
		$this->load_or_fail( $id )->delete();
		$this->respond( true, __( 'Sales link deleted.', 'latepoint-plus' ) );
	}

	private function load_or_fail( $id ) {
		$offer = intval( $id ) ? new OsGiftCardOfferModel( intval( $id ) ) : null;
		if ( ! $offer || ! $offer->id ) {
			$this->respond( false, __( 'Sales link not found.', 'latepoint-plus' ) );
		}
		return $offer;
	}

	private function respond( $success, $message ) {
		$this->send_json(
			array(
				'status'  => $success ? LATEPOINT_STATUS_SUCCESS : LATEPOINT_STATUS_ERROR,
				'message' => $message,
			)
		);
		exit;
	}
}
