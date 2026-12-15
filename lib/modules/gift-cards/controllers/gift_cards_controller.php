<?php
/**
 * Gift Cards Controller
 *
 * @package LatePointPlus
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class OsGiftCardsController
 */
class OsGiftCardsController extends OsController {

	/**
	 * Constructor.
	 */
	public function __construct() {
		parent::__construct();
		$this->views_folder            = LATEPOINT_GIFT_CARDS_MODULE_PATH . 'views/gift_cards/';
		$this->vars['page_header']     = OsMenuHelper::get_menu_items_by_id( 'gift_cards' );
		$this->action_access['public'] = array_merge( $this->action_access['public'], array( 'apply', 'apply_credit', 'remove', 'check_balance_public' ) );
	}

	/**
	 * List all gift cards.
	 */
	public function index() {
		global $wpdb;
		$per_page    = 20;
		$page_number = isset( $this->params['page_number'] ) ? max( 1, intval( $this->params['page_number'] ) ) : 1;

		$filter = isset( $this->params['filter'] ) && is_array( $this->params['filter'] ) ? $this->params['filter'] : array();
		$filter = array(
			'code'   => isset( $filter['code'] ) ? sanitize_text_field( $filter['code'] ) : '',
			'status' => isset( $filter['status'] ) ? sanitize_key( $filter['status'] ) : '',
		);

		$query = new OsGiftCardModel();
		if ( '' !== $filter['code'] ) {
			$query->where( array( 'code LIKE' => '%' . $wpdb->esc_like( $filter['code'] ) . '%' ) );
		}
		if ( '' !== $filter['status'] ) {
			$query->where( array( 'status' => $filter['status'] ) );
		}

		$count = clone $query;
		$total = (int) $count->count();

		$this->vars['gift_cards']       = $query->order_by( 'id desc' )
			->set_limit( $per_page )
			->set_offset( ( $page_number - 1 ) * $per_page )
			->get_results_as_models();
		$this->vars['total_gift_cards'] = $total;
		$this->vars['per_page']         = $per_page;
		$this->vars['current_page']     = $page_number;
		$this->vars['total_pages']      = (int) ceil( $total / $per_page );
		$this->vars['filter']           = $filter;

		$this->format_render( __FUNCTION__ );
	}

	/**
	 * New gift card form.
	 */
	public function new_form() {
		$gift_card         = new OsGiftCardModel();
		$gift_card->status = LATEPOINT_GIFT_CARD_STATUS_ACTIVE;
		$gift_card->code   = OsGiftCardsHelper::generate_unique_code();

		$this->vars['gift_card'] = $gift_card;
		$this->format_render( 'form' );
	}

	/**
	 * Edit gift card form.
	 */
	public function edit_form() {
		$gift_card = $this->load_or_fail();

		$this->vars['gift_card'] = $gift_card;
		$this->format_render( 'form' );
	}

	/**
	 * Create new gift card.
	 */
	public function create() {
		$this->check_nonce( 'lpgc_save_card' );
		$input = isset( $this->params['gift_card'] ) ? (array) $this->params['gift_card'] : array();

		$gift_card       = new OsGiftCardModel();
		$gift_card->code = strtoupper( preg_replace( '/[^A-Za-z0-9\-]/', '', isset( $input['code'] ) ? $input['code'] : '' ) );
		$this->fill( $gift_card, $input );

		$gift_card->initial_balance = round( floatval( isset( $input['initial_balance'] ) ? $input['initial_balance'] : 0 ), 2 );
		if ( $gift_card->initial_balance <= 0 ) {
			$this->respond( false, __( 'Value must be greater than 0.', 'latepoint-plus' ) );
		}
		$gift_card->current_balance = $gift_card->initial_balance;

		if ( ! $gift_card->save() ) {
			$this->respond( false, $gift_card->get_error_messages() );
		}

		// Optionally email it straight away (a card sold over the counter, a goodwill gesture).
		$email_to = isset( $input['email_to'] ) ? sanitize_email( $input['email_to'] ) : '';
		if ( '' !== $email_to ) {
			$message = isset( $input['email_message'] ) ? sanitize_textarea_field( $input['email_message'] ) : '';
			$sent    = OsGiftCardSalesHelper::email_card( $gift_card, $email_to, '', mb_substr( $message, 0, 500 ) );
			if ( ! $sent ) {
				$this->respond( true, __( 'Gift card created, but the email could not be sent.', 'latepoint-plus' ) );
			}
			/* translators: %s: email address */
			$this->respond( true, sprintf( __( 'Gift card created and emailed to %s.', 'latepoint-plus' ), $email_to ) );
		}
		$this->respond( true, __( 'Gift card created.', 'latepoint-plus' ) );
	}

	/**
	 * Email a card again.
	 */
	public function resend() {
		$this->check_nonce( 'lpgc_save_card' );
		$gift_card = $this->load_or_fail();
		$to        = isset( $this->params['email_to'] ) ? sanitize_email( $this->params['email_to'] ) : '';

		$result = OsGiftCardSalesHelper::resend_card( $gift_card, $to );
		if ( is_wp_error( $result ) ) {
			$this->respond( false, $result->get_error_message() );
		}
		$this->respond( true, __( 'Gift card sent.', 'latepoint-plus' ) );
	}

	/**
	 * Form: put store credit on a customer's account.
	 */
	public function add_credit_form() {
		$this->format_render( 'credit_form' );
	}

	/**
	 * Put store credit on a customer's account.
	 */
	public function add_credit() {
		$this->check_nonce( 'lpgc_save_card' );
		$customer = new OsCustomerModel( isset( $this->params['customer_id'] ) ? intval( $this->params['customer_id'] ) : 0 );
		$amount   = round( floatval( isset( $this->params['amount'] ) ? $this->params['amount'] : 0 ), 2 );
		$note     = isset( $this->params['note'] ) ? sanitize_text_field( $this->params['note'] ) : '';

		if ( ! $customer->id ) {
			$this->respond( false, __( 'Please choose a customer.', 'latepoint-plus' ) );
		}
		if ( $amount <= 0 || $amount > 100000 ) {
			$this->respond( false, __( 'Amount must be greater than 0.', 'latepoint-plus' ) );
		}

		$notes = '' === $note ? __( 'Store credit added by admin', 'latepoint-plus' ) : $note;
		if ( ! OsStoreCreditHelper::add_credit( $customer->id, $amount, LATEPOINT_GIFT_CARD_TRANSACTION_ADJUSTMENT, null, $notes ) ) {
			$this->respond( false, __( 'The credit could not be added.', 'latepoint-plus' ) );
		}
		$this->respond( true, __( 'Store credit added.', 'latepoint-plus' ) );
	}

	/**
	 * Reminder and cashback settings.
	 */
	public function save_settings() {
		$this->check_nonce( 'lpgc_save_card' );
		$days    = isset( $this->params['reminder_days'] ) ? intval( $this->params['reminder_days'] ) : 14;
		$percent = isset( $this->params['cashback_percent'] ) ? round( floatval( $this->params['cashback_percent'] ), 2 ) : 0;

		update_option( 'latepoint_plus_gift_cards_reminder_days', max( 0, min( 365, $days ) ), false );
		update_option( 'latepoint_plus_cashback_percent', max( 0, min( 100, $percent ) ), false );
		$this->respond( true, __( 'Settings saved.', 'latepoint-plus' ) );
	}

	/**
	 * Update existing gift card. The code and the original value never change.
	 */
	public function update() {
		$this->check_nonce( 'lpgc_save_card' );
		global $wpdb;
		$input     = isset( $this->params['gift_card'] ) ? (array) $this->params['gift_card'] : array();
		$gift_card = $this->load_or_fail( isset( $input['id'] ) ? $input['id'] : 0 );

		$old_balance = round( floatval( $gift_card->current_balance ), 4 );
		$new_balance = round( max( 0, floatval( isset( $input['current_balance'] ) ? $input['current_balance'] : $old_balance ) ), 4 );

		// Change the balance only if nobody has spent or refunded it since this form was loaded,
		// otherwise a checkout that happens while the form is open would be overwritten.
		if ( abs( $new_balance - $old_balance ) >= 0.005 ) {
			$changed = $wpdb->query(
				$wpdb->prepare(
					'UPDATE ' . LATEPOINT_TABLE_GIFT_CARDS . ' SET current_balance = %f, updated_at = %s WHERE id = %d AND ROUND(current_balance, 4) = ROUND(%f, 4)', // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
					$new_balance,
					current_time( 'mysql', true ),
					$gift_card->id,
					$old_balance
				)
			);
			if ( ! $changed ) {
				$this->respond( false, __( 'The balance changed while you were editing. Reload the card and try again.', 'latepoint-plus' ) );
			}

			$transaction                   = new OsGiftCardTransactionModel();
			$transaction->gift_card_id     = $gift_card->id;
			$transaction->amount           = abs( $new_balance - $old_balance );
			$transaction->balance_before   = $old_balance;
			$transaction->balance_after    = $new_balance;
			$transaction->transaction_type = LATEPOINT_GIFT_CARD_TRANSACTION_ADJUSTMENT;
			$transaction->notes            = __( 'Manual balance adjustment by admin', 'latepoint-plus' );
			$transaction->save();

			// Re-read so the save below carries the new balance.
			$gift_card = $this->load_or_fail( $gift_card->id );
		}

		$this->fill( $gift_card, $input );

		if ( $gift_card->is_credit() ) {
			$gift_card->status = LATEPOINT_GIFT_CARD_STATUS_ACTIVE;
		} elseif ( $new_balance <= 0 && LATEPOINT_GIFT_CARD_STATUS_ACTIVE === $gift_card->status ) {
			$gift_card->status = LATEPOINT_GIFT_CARD_STATUS_DEPLETED;
		} elseif ( $new_balance > 0 && LATEPOINT_GIFT_CARD_STATUS_DEPLETED === $gift_card->status ) {
			$gift_card->status = LATEPOINT_GIFT_CARD_STATUS_ACTIVE;
		}

		if ( ! $gift_card->save() ) {
			$this->respond( false, $gift_card->get_error_messages() );
		}

		$this->respond( true, __( 'Gift card updated.', 'latepoint-plus' ) );
	}

	/**
	 * Delete gift card.
	 */
	public function destroy() {
		global $wpdb;
		$id = isset( $this->params['id'] ) ? intval( $this->params['id'] ) : 0;
		$this->check_nonce( 'lpgc_delete_card_' . $id );
		$gift_card = $this->load_or_fail( $id );

		// A card that has been spent, refunded, adjusted or sold keeps its history (the ledger
		// is the record of where the money went), so it is switched off instead of erased.
		$used = (int) $wpdb->get_var(
			$wpdb->prepare(
				'SELECT COUNT(*) FROM ' . LATEPOINT_TABLE_GIFT_CARD_TRANSACTIONS . ' WHERE gift_card_id = %d AND transaction_type <> %s', // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
				$id,
				LATEPOINT_GIFT_CARD_TRANSACTION_INITIAL_LOAD
			)
		);
		$sold = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM ' . LATEPOINT_TABLE_GIFT_CARD_PURCHASES . ' WHERE gift_card_id = %d', $id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared

		if ( $used || $sold ) {
			$gift_card->status = LATEPOINT_GIFT_CARD_STATUS_INACTIVE;
			$gift_card->save();
			$this->respond( true, __( 'This gift card has history, so it was switched off instead of deleted.', 'latepoint-plus' ) );
		}

		if ( ! $gift_card->delete() ) {
			$this->respond( false, __( 'Failed to delete gift card.', 'latepoint-plus' ) );
		}
		$wpdb->delete( LATEPOINT_TABLE_GIFT_CARD_TRANSACTIONS, array( 'gift_card_id' => $id ) );

		$this->respond( true, __( 'Gift card deleted.', 'latepoint-plus' ) );
	}

	/**
	 * View gift card transactions.
	 */
	public function transactions() {
		$gift_card = $this->load_or_fail();

		$this->vars['gift_card']    = $gift_card;
		$this->vars['transactions'] = $gift_card->get_transactions();

		$this->format_render( __FUNCTION__ );
	}

	/**
	 * Bulk generate form.
	 */
	public function bulk_generate_form() {
		$this->format_render( 'bulk_generate' );
	}

	/**
	 * Process bulk generation.
	 */
	public function bulk_generate() {
		$this->check_nonce( 'lpgc_bulk' );

		$quantity   = isset( $this->params['quantity'] ) ? intval( $this->params['quantity'] ) : 0;
		$balance    = isset( $this->params['balance'] ) ? round( floatval( $this->params['balance'] ), 2 ) : 0;
		$prefix     = isset( $this->params['prefix'] ) ? sanitize_text_field( $this->params['prefix'] ) : '';
		$expires_at = $this->clean_date( isset( $this->params['expires_at'] ) ? $this->params['expires_at'] : '' );

		if ( $quantity < 1 || $quantity > 100 ) {
			$this->respond( false, __( 'Quantity must be between 1 and 100.', 'latepoint-plus' ) );
		}
		if ( $balance <= 0 ) {
			$this->respond( false, __( 'Value must be greater than 0.', 'latepoint-plus' ) );
		}

		$codes = array();
		for ( $i = 0; $i < $quantity; $i++ ) {
			$gift_card                  = new OsGiftCardModel();
			$gift_card->code            = OsGiftCardsHelper::generate_unique_code( $prefix );
			$gift_card->initial_balance = $balance;
			$gift_card->current_balance = $balance;
			$gift_card->status          = LATEPOINT_GIFT_CARD_STATUS_ACTIVE;
			$gift_card->expires_at      = $expires_at;

			if ( $gift_card->save() ) {
				$codes[] = $gift_card->code;
			}
		}

		if ( ! $codes ) {
			$this->respond( false, __( 'Failed to create gift cards.', 'latepoint-plus' ) );
		}

		$this->send_json(
			array(
				'status'  => LATEPOINT_STATUS_SUCCESS,
				/* translators: %d: number of gift cards created */
				'message' => sprintf( __( '%d gift cards created.', 'latepoint-plus' ), count( $codes ) ),
				'codes'   => $codes,
			)
		);
	}

	/**
	 * Check balance (admin).
	 */
	public function check_balance() {
		$code      = isset( $this->params['code'] ) ? sanitize_text_field( $this->params['code'] ) : '';
		$gift_card = OsGiftCardsHelper::find_by_code( $code );

		if ( ! $gift_card ) {
			$this->respond( false, __( 'Gift card not found.', 'latepoint-plus' ) );
		}
		$this->send_balance( $gift_card );
	}

	/**
	 * Check balance (public, rate limited).
	 */
	public function check_balance_public() {
		if ( OsGiftCardsHelper::too_many_attempts() ) {
			$this->respond( false, __( 'Too many attempts. Please try again in 15 minutes.', 'latepoint-plus' ) );
		}

		$code      = isset( $this->params['code'] ) ? sanitize_text_field( $this->params['code'] ) : '';
		$gift_card = OsGiftCardsHelper::find_by_code( $code );

		if ( ! $gift_card || ( $gift_card->customer_id && intval( $gift_card->customer_id ) !== OsGiftCardsHelper::get_current_customer_id() ) ) {
			OsGiftCardsHelper::too_many_attempts( true );
			$this->respond( false, __( 'Gift card not found.', 'latepoint-plus' ) );
		}
		$this->send_balance( $gift_card );
	}

	private function send_balance( $gift_card ) {
		$this->send_json(
			array(
				'status'           => LATEPOINT_STATUS_SUCCESS,
				'balance'          => $gift_card->get_formatted_balance(),
				'balance_raw'      => $gift_card->current_balance,
				'gift_card_status' => $gift_card->status,
				'is_valid'         => $gift_card->is_valid(),
			)
		);
	}

	/**
	 * Apply gift card to the visitor's cart (public).
	 */
	public function apply() {
		$code = isset( $this->params['code'] ) ? sanitize_text_field( $this->params['code'] ) : '';

		if ( '' === $code ) {
			$this->respond( false, __( 'Please enter a gift card code.', 'latepoint-plus' ) );
		}

		$result = OsGiftCardsHelper::apply_code_to_current_cart( $code );
		$this->respond( $result['is_valid'], $result['message'] );
	}

	/**
	 * Use the signed-in customer's store credit on their cart (public).
	 */
	public function apply_credit() {
		$result = OsGiftCardsHelper::apply_credit_to_current_cart();
		$this->respond( $result['is_valid'], $result['message'] );
	}

	/**
	 * Remove gift card from the visitor's cart (public).
	 */
	public function remove() {
		$cart_uuid = OsCartsHelper::get_cart_uuid();
		if ( $cart_uuid ) {
			OsGiftCardsHelper::remove_gift_card_from_cart( $cart_uuid );
		}

		$this->respond( true, __( 'Gift card removed.', 'latepoint-plus' ) );
	}

	/**
	 * Export gift cards to CSV.
	 */
	public function export_csv() {
		$this->check_nonce( 'lpgc_export' );

		$gift_cards = new OsGiftCardModel();
		$gift_cards = $gift_cards->order_by( 'id desc' )->get_results_as_models();

		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename=gift-cards-' . gmdate( 'Y-m-d' ) . '.csv' );

		$output = fopen( 'php://output', 'w' );
		fputcsv(
			$output,
			array(
				__( 'ID', 'latepoint-plus' ),
				__( 'Code', 'latepoint-plus' ),
				__( 'Name', 'latepoint-plus' ),
				__( 'Initial Balance', 'latepoint-plus' ),
				__( 'Current Balance', 'latepoint-plus' ),
				__( 'Status', 'latepoint-plus' ),
				__( 'Expires At', 'latepoint-plus' ),
				__( 'Created At', 'latepoint-plus' ),
			),
			',',
			'"',
			'\\'
		);

		foreach ( $gift_cards as $gift_card ) {
			$row = array(
				$gift_card->id,
				$gift_card->code,
				$gift_card->name,
				$gift_card->initial_balance,
				$gift_card->current_balance,
				$gift_card->get_nice_status(),
				$gift_card->expires_at,
				$gift_card->created_at,
			);
			// Stop spreadsheet programs treating text as a formula.
			$row = array_map(
				function ( $cell ) {
					$cell = (string) $cell;
					return preg_match( '/^[=+\-@\t\r]/', $cell ) ? "'" . $cell : $cell;
				},
				$row
			);
			fputcsv( $output, $row, ',', '"', '\\' );
		}
		fclose( $output ); // phpcs:ignore
		exit;
	}

	private function fill( $gift_card, $input ) {
		$statuses = OsGiftCardModel::get_statuses();
		$status   = isset( $input['status'] ) ? sanitize_key( $input['status'] ) : '';

		$gift_card->name        = isset( $input['name'] ) ? sanitize_text_field( $input['name'] ) : '';
		$gift_card->notes       = isset( $input['notes'] ) ? sanitize_textarea_field( $input['notes'] ) : '';
		$gift_card->status      = isset( $statuses[ $status ] ) ? $status : LATEPOINT_GIFT_CARD_STATUS_ACTIVE;
		$gift_card->customer_id = ! empty( $input['customer_id'] ) ? intval( $input['customer_id'] ) : null;
		$gift_card->service_ids = OsGiftCardsHelper::service_ids_to_string( isset( $input['service_ids'] ) ? $input['service_ids'] : '' );
		$gift_card->expires_at  = $this->clean_date( isset( $input['expires_at'] ) ? $input['expires_at'] : '' );
	}

	private function clean_date( $date ) {
		$date = sanitize_text_field( (string) $date );
		return preg_match( '/^\d{4}-\d{2}-\d{2}$/', $date ) ? $date : null;
	}

	private function load_or_fail( $id = null ) {
		if ( null === $id ) {
			$id = isset( $this->params['id'] ) ? $this->params['id'] : 0;
		}
		$gift_card = intval( $id ) ? new OsGiftCardModel( intval( $id ) ) : null;

		if ( ! $gift_card || ! $gift_card->id ) {
			$this->respond( false, __( 'Gift card not found.', 'latepoint-plus' ) );
		}
		return $gift_card;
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
