<?php
/**
 * Sells gift cards through a shareable link and issues a new code for every paid sale.
 *
 * LatePoint's own payment links only attach to booking orders, so each sale here
 * creates an order and invoice, and the buyer pays it on LatePoint's invoice page.
 *
 * @package LatePointPlus
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class OsGiftCardSalesHelper {

	public static function init_hooks() {
		add_action( 'template_redirect', array( __CLASS__, 'handle_public_page' ), 1 );
		add_action( 'template_redirect', array( __CLASS__, 'handle_card_page' ), 1 );
		add_action( 'wp_loaded', array( __CLASS__, 'protect_order_pages' ), 1 );
		add_shortcode( 'latepoint_gift_cards', array( __CLASS__, 'shop_shortcode' ) );
		add_action( 'latepoint_order_payment__confirmation_content_after', array( __CLASS__, 'output_card_link' ) );

		// Any of these can be the moment a sale is paid.
		add_action( 'latepoint_transaction_created', array( __CLASS__, 'on_transaction_created' ), 20 );
		add_action( 'latepoint_invoice_status_changed', array( __CLASS__, 'on_invoice_changed' ), 20 );
		add_action( 'latepoint_invoice_updated', array( __CLASS__, 'on_invoice_changed' ), 20 );

		add_action( 'latepoint_order_updated', array( __CLASS__, 'on_order_updated' ), 20, 2 );
		add_action( 'latepoint_order_will_be_deleted', array( __CLASS__, 'cancel_sale' ), 20 );
	}

	/**
	 * Find the sale linked to a column value.
	 *
	 * @param string $column order_id or invoice_id.
	 * @param int    $id     Value.
	 * @return OsGiftCardPurchaseModel|null
	 */
	private static function find_purchase( $column, $id ) {
		if ( ! $id ) {
			return null;
		}
		$purchase = new OsGiftCardPurchaseModel();
		$purchase = $purchase->where( array( $column => $id ) )->set_limit( 1 )->get_results_as_models();

		return ( $purchase && $purchase->id ) ? $purchase : null;
	}

	/**
	 * Is this order the payment for a gift card sale?
	 */
	public static function is_sale_order( $order_id ) {
		return (bool) self::find_purchase( 'order_id', $order_id );
	}

	public static function on_transaction_created( $transaction ) {
		$purchase = self::find_purchase( 'order_id', $transaction->order_id );
		if ( ! $purchase || 'pending' !== $purchase->status ) {
			return;
		}

		global $wpdb;
		$paid = $wpdb->get_var(
			$wpdb->prepare(
				'SELECT SUM(amount) FROM ' . LATEPOINT_TABLE_TRANSACTIONS . ' WHERE order_id = %d AND status = %s', // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
				$purchase->order_id,
				LATEPOINT_TRANSACTION_STATUS_SUCCEEDED
			)
		);

		if ( round( floatval( $paid ), 2 ) >= round( floatval( $purchase->price ), 2 ) ) {
			self::issue_card( $purchase );
		}
	}

	public static function on_invoice_changed( $invoice ) {
		if ( LATEPOINT_INVOICE_STATUS_PAID !== $invoice->status ) {
			return;
		}
		$purchase = self::find_purchase( 'invoice_id', $invoice->id );
		if ( $purchase && round( floatval( $invoice->charge_amount ), 2 ) >= round( floatval( $purchase->price ), 2 ) ) {
			self::issue_card( $purchase );
		}
	}

	/**
	 * Create the gift card for a paid sale. Runs once per sale.
	 *
	 * @param OsGiftCardPurchaseModel $purchase Sale.
	 */
	public static function issue_card( $purchase ) {
		global $wpdb;

		// Claim the sale first, so two payment notifications cannot issue two cards.
		$claimed = $wpdb->query(
			$wpdb->prepare(
				'UPDATE ' . LATEPOINT_TABLE_GIFT_CARD_PURCHASES . " SET status = 'issuing', updated_at = %s WHERE id = %d AND status = 'pending'", // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
				gmdate( 'Y-m-d H:i:s' ),
				$purchase->id
			)
		);
		if ( 1 !== (int) $claimed ) {
			return;
		}

		$gift_card                  = new OsGiftCardModel();
		$gift_card->code            = OsGiftCardsHelper::generate_unique_code( 'GIFT' );
		$gift_card->initial_balance = $purchase->value;
		$gift_card->current_balance = $purchase->value;
		$gift_card->status          = LATEPOINT_GIFT_CARD_STATUS_ACTIVE;
		$gift_card->service_ids     = OsGiftCardsHelper::service_ids_to_string( $purchase->service_ids );
		$gift_card->name            = mb_substr( $purchase->offer_name . ' - ' . $purchase->buyer_name, 0, 110 );
		/* translators: %s: buyer email */
		$gift_card->notes = sprintf( __( 'Sold online to %s', 'latepoint-plus' ), $purchase->buyer_email );
		if ( intval( $purchase->valid_days ) > 0 ) {
			$gift_card->expires_at = wp_date( 'Y-m-d', time() + intval( $purchase->valid_days ) * DAY_IN_SECONDS );
		}

		if ( ! $gift_card->save() ) {
			$wpdb->update( LATEPOINT_TABLE_GIFT_CARD_PURCHASES, array( 'status' => 'pending' ), array( 'id' => $purchase->id ) );
			return;
		}
		// From here the card exists: record the link at once so a crash cannot leave it orphaned.

		$wpdb->update(
			LATEPOINT_TABLE_GIFT_CARD_PURCHASES,
			array(
				'status'       => 'issued',
				'gift_card_id' => $gift_card->id,
			),
			array( 'id' => $purchase->id )
		);

		self::send_emails( $purchase, $gift_card );
		do_action( 'latepoint_gift_card_sold', $gift_card, $purchase );
	}

	/**
	 * Hourly safety net for sales whose payment notification was missed or whose issuing
	 * was interrupted: unclaim stuck sales, then issue every sale whose invoice is paid.
	 */
	public static function recover_sales() {
		global $wpdb;
		$table = LATEPOINT_TABLE_GIFT_CARD_PURCHASES;

		// Interrupted before the card was created: put back in the queue.
		$wpdb->query(
			$wpdb->prepare(
				"UPDATE {$table} SET status = 'pending' WHERE status = 'issuing' AND (gift_card_id IS NULL OR gift_card_id = 0) AND updated_at < %s", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				gmdate( 'Y-m-d H:i:s', time() - 15 * MINUTE_IN_SECONDS )
			)
		);

		// Card was created but the link was not saved: repair the link instead of issuing twice.
		$stuck = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT id FROM {$table} WHERE status = 'issuing' AND gift_card_id > 0 AND updated_at < %s", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				gmdate( 'Y-m-d H:i:s', time() - 15 * MINUTE_IN_SECONDS )
			)
		);
		foreach ( (array) $stuck as $row ) {
			$wpdb->update( $table, array( 'status' => 'issued' ), array( 'id' => $row->id ) );
		}

		// Paid but never issued (recent sales only).
		$pending = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT id, invoice_id FROM {$table} WHERE status = 'pending' AND created_at > %s LIMIT 50", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				gmdate( 'Y-m-d H:i:s', time() - 30 * DAY_IN_SECONDS )
			)
		);
		foreach ( (array) $pending as $row ) {
			$invoice = new OsInvoiceModel( $row->invoice_id );
			if ( $invoice->id && LATEPOINT_INVOICE_STATUS_PAID === $invoice->status ) {
				self::on_invoice_changed( $invoice );
			}
		}
	}

	/**
	 * Lines that describe a card in an email.
	 *
	 * @param OsGiftCardModel              $gift_card Card.
	 * @param OsGiftCardPurchaseModel|null $purchase  Sale that created it, when there is one (gives the view link).
	 * @return string[]
	 */
	private static function card_details( $gift_card, $purchase = null ) {
		$value   = html_entity_decode( OsMoneyHelper::format_price( $gift_card->initial_balance, true, false ), ENT_QUOTES, 'UTF-8' );
		$details = array(
			/* translators: %s: gift card code */
			sprintf( __( 'Code: %s', 'latepoint-plus' ), $gift_card->code ),
			/* translators: %s: gift card value */
			sprintf( __( 'Value: %s', 'latepoint-plus' ), $value ),
		);
		if ( $gift_card->expires_at ) {
			/* translators: %s: date */
			$details[] = sprintf( __( 'Use by: %s', 'latepoint-plus' ), date_i18n( get_option( 'date_format' ), strtotime( $gift_card->expires_at ) ) );
		}
		$details[] = '';
		if ( $purchase && $purchase->view_token ) {
			/* translators: %s: link */
			$details[] = sprintf( __( 'View or print the digital gift card: %s', 'latepoint-plus' ), $purchase->get_card_url() );
		}
		/* translators: %s: site address */
		$details[] = sprintf( __( 'Enter the code at checkout when you book: %s', 'latepoint-plus' ), home_url( '/' ) );

		return $details;
	}

	/**
	 * Email a gift card to someone. Used for sales, scheduled delivery, resending and
	 * for cards an admin creates by hand.
	 *
	 * @param OsGiftCardModel              $gift_card   Card.
	 * @param string                       $to          Email address.
	 * @param string                       $from_name   Who it is from (optional).
	 * @param string                       $message     Personal message (optional).
	 * @param OsGiftCardPurchaseModel|null $purchase    Sale, for the view link.
	 * @return bool
	 */
	public static function email_card( $gift_card, $to, $from_name = '', $message = '', $purchase = null ) {
		if ( ! is_email( $to ) ) {
			return false;
		}
		$site = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );

		if ( '' !== trim( (string) $from_name ) ) {
			/* translators: 1: sender name, 2: site name */
			$lines = array( sprintf( __( '%1$s has sent you a gift card for %2$s.', 'latepoint-plus' ), $from_name, $site ), '' );
		} else {
			/* translators: %s: site name */
			$lines = array( sprintf( __( 'Here is your gift card for %s.', 'latepoint-plus' ), $site ), '' );
		}
		if ( '' !== trim( (string) $message ) ) {
			$lines[] = $message;
			$lines[] = '';
		}

		/* translators: %s: site name */
		$subject = sprintf( __( 'A gift card for you from %s', 'latepoint-plus' ), $site );

		return (bool) wp_mail( $to, $subject, implode( "\n", array_merge( $lines, self::card_details( $gift_card, $purchase ) ) ) );
	}

	/**
	 * Receipt for the buyer, then the card for the recipient (now, or on the chosen day).
	 */
	private static function send_emails( $purchase, $gift_card ) {
		$site         = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
		$to_recipient = is_email( $purchase->recipient_email );
		$scheduled    = $to_recipient && self::is_in_future( $purchase->deliver_on );

		/* translators: %s: site name */
		$subject = sprintf( __( 'Your gift card from %s', 'latepoint-plus' ), $site );
		if ( $scheduled ) {
			$intro = sprintf(
				/* translators: 1: recipient email, 2: date */
				__( 'Thank you for your purchase. We will email this gift card to %1$s on %2$s.', 'latepoint-plus' ),
				$purchase->recipient_email,
				date_i18n( get_option( 'date_format' ), strtotime( $purchase->deliver_on ) )
			);
		} elseif ( $to_recipient ) {
			/* translators: %s: recipient email */
			$intro = sprintf( __( 'Thank you for your purchase. We have also emailed this gift card to %s.', 'latepoint-plus' ), $purchase->recipient_email );
		} else {
			$intro = __( 'Thank you for your purchase.', 'latepoint-plus' );
		}
		wp_mail( $purchase->buyer_email, $subject, implode( "\n", array_merge( array( $intro, '' ), self::card_details( $gift_card, $purchase ) ) ) );

		if ( $to_recipient && ! $scheduled ) {
			self::deliver_to_recipient( $purchase, $gift_card );
		}
	}

	/**
	 * Send the card to the recipient exactly once.
	 */
	private static function deliver_to_recipient( $purchase, $gift_card ) {
		global $wpdb;

		$claimed = $wpdb->query(
			$wpdb->prepare(
				'UPDATE ' . LATEPOINT_TABLE_GIFT_CARD_PURCHASES . ' SET delivered_at = %s WHERE id = %d AND delivered_at IS NULL', // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
				gmdate( 'Y-m-d H:i:s' ),
				$purchase->id
			)
		);
		if ( 1 !== (int) $claimed ) {
			return;
		}
		if ( ! self::email_card( $gift_card, $purchase->recipient_email, $purchase->buyer_name, $purchase->message, $purchase ) ) {
			// Let the next hourly run try again.
			$wpdb->update( LATEPOINT_TABLE_GIFT_CARD_PURCHASES, array( 'delivered_at' => null ), array( 'id' => $purchase->id ) );
		}
	}

	/**
	 * Hourly: send the cards whose delivery day has come.
	 */
	public static function deliver_scheduled() {
		global $wpdb;
		$table = LATEPOINT_TABLE_GIFT_CARD_PURCHASES;

		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT id FROM {$table} WHERE status = 'issued' AND gift_card_id > 0 AND delivered_at IS NULL AND deliver_on IS NOT NULL AND deliver_on <= %s AND recipient_email <> '' LIMIT 50", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				wp_date( 'Y-m-d' )
			)
		);
		foreach ( (array) $rows as $row ) {
			$purchase  = new OsGiftCardPurchaseModel( $row->id );
			$gift_card = new OsGiftCardModel( $purchase->gift_card_id );
			if ( $purchase->id && $gift_card->id && is_email( $purchase->recipient_email ) ) {
				self::deliver_to_recipient( $purchase, $gift_card );
			}
		}
	}

	/**
	 * An empty date is fine (send straight away). Otherwise today up to a year ahead.
	 */
	public static function is_valid_delivery_date( $date ) {
		if ( '' === $date || null === $date ) {
			return true;
		}
		$parsed = DateTime::createFromFormat( '!Y-m-d', (string) $date );
		if ( ! $parsed || $parsed->format( 'Y-m-d' ) !== $date ) {
			return false;
		}
		return $date >= wp_date( 'Y-m-d' ) && $date <= wp_date( 'Y-m-d', time() + 366 * DAY_IN_SECONDS );
	}

	/**
	 * Is this Y-m-d date after today on the site's calendar?
	 */
	public static function is_in_future( $date ) {
		return ! empty( $date ) && '0000-00-00' !== $date && $date > wp_date( 'Y-m-d' );
	}

	/**
	 * Resend a card. Sales go to the recipient (or the buyer when there is none);
	 * other cards go to the address given.
	 *
	 * @param OsGiftCardModel $gift_card Card.
	 * @param string          $to        Address; empty picks the sale's recipient or buyer.
	 * @return bool|WP_Error
	 */
	public static function resend_card( $gift_card, $to = '' ) {
		$purchase = self::find_purchase( 'gift_card_id', $gift_card->id );
		if ( '' === trim( (string) $to ) && $purchase ) {
			$to = is_email( $purchase->recipient_email ) ? $purchase->recipient_email : $purchase->buyer_email;
		}
		if ( ! is_email( $to ) ) {
			return new WP_Error( 'lpgc_resend', __( 'Please enter a valid email address.', 'latepoint-plus' ) );
		}
		if ( ! $gift_card->is_valid() ) {
			return new WP_Error( 'lpgc_resend', __( 'This gift card can no longer be used, so it was not sent.', 'latepoint-plus' ) );
		}
		$sent = self::email_card(
			$gift_card,
			$to,
			$purchase ? $purchase->buyer_name : '',
			$purchase ? $purchase->message : '',
			$purchase
		);

		return $sent ? true : new WP_Error( 'lpgc_resend', __( 'The email could not be sent.', 'latepoint-plus' ) );
	}

	/**
	 * Days before expiry at which the reminder goes out (0 = off).
	 */
	public static function get_reminder_days() {
		return max( 0, min( 365, intval( get_option( 'latepoint_plus_gift_cards_reminder_days', 14 ) ) ) );
	}

	/**
	 * Hourly: remind the holder of a card that is about to expire with money still on it.
	 * Each card is reminded once.
	 */
	public static function send_expiry_reminders() {
		global $wpdb;
		$days = self::get_reminder_days();
		if ( $days < 1 ) {
			return;
		}
		$table = LATEPOINT_TABLE_GIFT_CARDS;

		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT id FROM {$table} WHERE kind = 'gift' AND status = %s AND current_balance > 0 AND reminded_at IS NULL AND expires_at IS NOT NULL AND expires_at >= %s AND expires_at <= %s LIMIT 50", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				LATEPOINT_GIFT_CARD_STATUS_ACTIVE,
				wp_date( 'Y-m-d' ),
				wp_date( 'Y-m-d', time() + $days * DAY_IN_SECONDS )
			)
		);

		foreach ( (array) $rows as $row ) {
			$gift_card = new OsGiftCardModel( $row->id );
			if ( ! $gift_card->id ) {
				continue;
			}
			$to       = '';
			$purchase = self::find_purchase( 'gift_card_id', $gift_card->id );
			if ( $purchase ) {
				$to = is_email( $purchase->recipient_email ) ? $purchase->recipient_email : $purchase->buyer_email;
			}
			if ( ! is_email( $to ) && $gift_card->customer_id ) {
				$customer = $gift_card->get_customer();
				$to       = $customer && $customer->id ? $customer->email : '';
			}

			// Claim it before sending, so two overlapping runs cannot send it twice.
			$claimed = $wpdb->query(
				$wpdb->prepare(
					"UPDATE {$table} SET reminded_at = %s WHERE id = %d AND reminded_at IS NULL", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
					gmdate( 'Y-m-d H:i:s' ),
					$gift_card->id
				)
			);
			if ( 1 !== (int) $claimed || ! is_email( $to ) ) {
				continue;
			}

			$site    = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
			$balance = html_entity_decode( OsMoneyHelper::format_price( $gift_card->current_balance, true, false ), ENT_QUOTES, 'UTF-8' );
			$lines   = array(
				sprintf(
					/* translators: 1: balance, 2: date */
					__( 'Your gift card still has %1$s on it and expires on %2$s.', 'latepoint-plus' ),
					$balance,
					date_i18n( get_option( 'date_format' ), strtotime( $gift_card->expires_at ) )
				),
				'',
			);
			wp_mail(
				$to,
				/* translators: %s: site name */
				sprintf( __( 'Your gift card from %s expires soon', 'latepoint-plus' ), $site ),
				implode( "\n", array_merge( $lines, self::card_details( $gift_card, $purchase ) ) )
			);
		}
	}

	public static function on_order_updated( $order, $old_order ) {
		if ( LATEPOINT_ORDER_STATUS_CANCELLED === $order->status && LATEPOINT_ORDER_STATUS_CANCELLED !== $old_order->status ) {
			self::cancel_sale( $order->id );
		}
	}

	/**
	 * A cancelled or deleted sale switches its gift card off.
	 *
	 * @param int $order_id Order ID.
	 */
	public static function cancel_sale( $order_id ) {
		global $wpdb;
		$purchase = self::find_purchase( 'order_id', $order_id );
		if ( ! $purchase ) {
			return;
		}
		if ( $purchase->gift_card_id ) {
			$wpdb->update( LATEPOINT_TABLE_GIFT_CARDS, array( 'status' => LATEPOINT_GIFT_CARD_STATUS_INACTIVE ), array( 'id' => $purchase->gift_card_id ) );
		}
		$wpdb->update( LATEPOINT_TABLE_GIFT_CARD_PURCHASES, array( 'status' => 'cancelled' ), array( 'id' => $purchase->id ) );
	}

	/**
	 * Create the customer, order, invoice and sale record.
	 *
	 * @param OsGiftCardOfferModel $offer Offer.
	 * @param array                $data  Clean buyer details. 'amount' is read for offers where the buyer picks it.
	 * @return OsInvoiceModel|WP_Error
	 */
	public static function create_sale( $offer, $data ) {
		$failed = new WP_Error( 'lpgc_sale', __( 'We could not start your order. Please try again.', 'latepoint-plus' ) );

		// What is charged and what the card holds. For a buyer-chosen amount both come from the amount
		// the buyer typed (checked against the offer here, never trusted from the form).
		if ( $offer->is_custom() ) {
			$amount = $offer->validate_amount( isset( $data['amount'] ) ? $data['amount'] : '' );
			if ( is_wp_error( $amount ) ) {
				return $amount;
			}
			$sale_price = $amount;
			$sale_value = $offer->value_for_amount( $amount );
		} else {
			$sale_price = round( floatval( $offer->price ), 2 );
			$sale_value = round( floatval( $offer->value ), 2 );
		}

		$customers = new OsCustomerModel();
		$customer  = $customers->where( array( 'email' => $data['buyer_email'] ) )->set_limit( 1 )->get_results_as_models();
		if ( ! $customer || ! $customer->id ) {
			$customer             = new OsCustomerModel();
			$customer->first_name = $data['first_name'];
			$customer->last_name  = $data['last_name'];
			$customer->email      = $data['buyer_email'];
			if ( ! $customer->save( true ) ) {
				return $failed;
			}
		}

		$price = OsMoneyHelper::pad_to_db_format( $sale_price );

		$order                       = new OsOrderModel();
		$order->customer_id          = $customer->id;
		$order->total                = $price;
		$order->subtotal             = $price;
		$order->status               = LATEPOINT_ORDER_STATUS_OPEN;
		$order->payment_time         = LATEPOINT_PAYMENT_TIME_NOW;
		$order->source_url           = $offer->get_url();
		$order->initial_payment_data = wp_json_encode(
			array(
				'time'          => LATEPOINT_PAYMENT_TIME_NOW,
				'portion'       => LATEPOINT_PAYMENT_PORTION_FULL,
				'charge_amount' => $price,
			)
		);
		$order->price_breakdown      = wp_json_encode(
			array(
				'before_subtotal' => array(
					array(
						'heading' => __( 'Gift card', 'latepoint-plus' ),
						'items'   => array(
							array(
								'label'     => $offer->name,
								'raw_value' => $price,
								'value'     => OsMoneyHelper::format_price( $price, true, false ),
							),
						),
					),
				),
				'after_subtotal'  => array(),
			)
		);
		if ( ! $order->save() ) {
			return $failed;
		}

		// The invoice shows what this buyer typed, never details already on file for that email.
		$invoice_data       = OsInvoicesHelper::generate_invoice_data_from_order( $order );
		$invoice_data['to'] = esc_html( trim( $data['first_name'] . ' ' . $data['last_name'] ) ) . '<br>' . esc_html( $data['buyer_email'] );

		$invoice                  = new OsInvoiceModel();
		$invoice->order_id        = $order->id;
		$invoice->charge_amount   = $price;
		$invoice->payment_portion = LATEPOINT_PAYMENT_PORTION_FULL;
		$invoice->data            = wp_json_encode( $invoice_data );
		if ( ! $invoice->save() ) {
			return $failed;
		}

		$purchase                  = new OsGiftCardPurchaseModel();
		$purchase->offer_id        = $offer->id;
		$purchase->order_id        = $order->id;
		$purchase->invoice_id      = $invoice->id;
		$purchase->offer_name      = $offer->name;
		$purchase->buyer_name      = trim( $data['first_name'] . ' ' . $data['last_name'] );
		$purchase->buyer_email     = $data['buyer_email'];
		$purchase->recipient_name  = $data['recipient_name'];
		$purchase->recipient_email = $data['recipient_email'];
		$purchase->message         = $data['message'];
		$purchase->deliver_on      = ! empty( $data['deliver_on'] ) ? $data['deliver_on'] : null;
		$purchase->price           = $sale_price;
		$purchase->value           = $sale_value;
		$purchase->valid_days      = $offer->valid_days;
		$purchase->service_ids     = OsGiftCardsHelper::service_ids_to_string( $offer->service_ids );
		$purchase->status          = 'pending';
		if ( ! $purchase->save() ) {
			return $failed;
		}

		return $invoice;
	}

	/**
	 * LatePoint's "view order" pages show the customer record the order belongs to.
	 * A gift card can be ordered by anyone who types an email address, so for gift
	 * card orders those pages would reveal the details on file for that address.
	 * Send visitors to the gift card page instead.
	 */
	public static function protect_order_pages() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( ( empty( $_REQUEST['route_name'] ) && empty( $_GET['pre_route'] ) && empty( $_GET['page'] ) ) || current_user_can( 'manage_options' ) ) {
			return;
		}

		// Read the key exactly the way LatePoint's controller will.
		$key = OsParamsHelper::get_param( 'key' );
		if ( ! $key || ! is_string( $key ) ) {
			return;
		}

		$found = OsOrdersHelper::get_order_id_and_manage_ability_by_key( sanitize_text_field( $key ) );
		if ( empty( $found['order_id'] ) ) {
			return;
		}

		$purchase = self::find_purchase( 'order_id', $found['order_id'] );
		if ( $purchase ) {
			nocache_headers();
			wp_safe_redirect( $purchase->get_card_url() );
			exit;
		}
	}

	/**
	 * [latepoint_gift_cards] shows every gift card on sale.
	 *
	 * @return string
	 */
	public static function shop_shortcode() {
		$offers = new OsGiftCardOfferModel();
		$offers = $offers->where( array( 'status' => 'active' ) )->order_by( 'price asc, id asc' )->get_results_as_models();

		wp_enqueue_style( 'latepoint-gift-cards-shop', LATEPOINT_PLUS_PLUGIN_URL . 'public/gift-cards/css/gift-cards-shop.css', array(), LATEPOINT_PLUS_VERSION );

		ob_start();
		include LATEPOINT_GIFT_CARDS_MODULE_PATH . 'views/gift_card_offers/shop.php';

		return ob_get_clean();
	}

	/**
	 * The digital gift card: /?lpgc_card=TOKEN
	 */
	public static function handle_card_page() {
		if ( empty( $_GET['lpgc_card'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			return;
		}

		nocache_headers();

		$token    = sanitize_key( wp_unslash( $_GET['lpgc_card'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$purchase = self::find_purchase( 'view_token', $token );
		$card     = null;
		$pay_url  = '';

		if ( ! $purchase ) {
			status_header( 404 );
		} elseif ( 'issued' === $purchase->status ) {
			$card = new OsGiftCardModel( $purchase->gift_card_id );
			$card = $card->id ? $card : null;
		} elseif ( 'pending' === $purchase->status ) {
			$invoice = new OsInvoiceModel( $purchase->invoice_id );
			$pay_url = $invoice->id ? $invoice->get_pay_url() : '';
		}

		include LATEPOINT_GIFT_CARDS_MODULE_PATH . 'views/gift_card_offers/public_card.php';
		exit;
	}

	/**
	 * "View your gift card" button after paying on LatePoint's invoice page.
	 *
	 * @param OsTransactionModel $transaction Transaction.
	 */
	public static function output_card_link( $transaction ) {
		$purchase = self::find_purchase( 'order_id', $transaction->order_id );
		if ( ! $purchase ) {
			return;
		}
		printf(
			'<div class="lpgc-view-card os-mt-2"><a href="%s" class="latepoint-btn latepoint-btn-primary latepoint-btn-block"><span>%s</span></a></div>',
			esc_url( $purchase->get_card_url() ),
			esc_html__( 'View your gift card', 'latepoint-plus' )
		);
	}

	/**
	 * The buyer's page: /?lpgc_buy=TOKEN
	 */
	public static function handle_public_page() {
		if ( empty( $_GET['lpgc_buy'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			return;
		}

		nocache_headers();

		$token = sanitize_key( wp_unslash( $_GET['lpgc_buy'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$offer = new OsGiftCardOfferModel();
		$offer = $offer->where( array( 'token' => $token, 'status' => 'active' ) )->set_limit( 1 )->get_results_as_models();
		if ( ! $offer || ! $offer->id ) {
			status_header( 404 );
			self::render_page( null, array(), __( 'This gift card is no longer on sale.', 'latepoint-plus' ) );
			exit;
		}

		if ( ! OsPaymentsHelper::is_accepting_payments() ) {
			self::render_page( null, array(), __( 'Online purchase is not available right now. Please contact us.', 'latepoint-plus' ) );
			exit;
		}

		$fields = array( 'first_name', 'last_name', 'buyer_email', 'recipient_name', 'recipient_email', 'message', 'deliver_on', 'amount' );
		$data   = array_fill_keys( $fields, '' );
		$error  = '';

		if ( 'POST' === ( isset( $_SERVER['REQUEST_METHOD'] ) ? $_SERVER['REQUEST_METHOD'] : '' ) ) {
			foreach ( $fields as $field ) {
				$value          = isset( $_POST[ $field ] ) ? wp_unslash( $_POST[ $field ] ) : ''; // phpcs:ignore
				$value          = is_string( $value ) ? $value : '';
				$value          = 'message' === $field ? sanitize_textarea_field( $value ) : sanitize_text_field( $value );
				$data[ $field ] = mb_substr( $value, 0, 'message' === $field ? 500 : 100 );
			}

			$ip    = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
			$key   = 'lpgc_buys_' . md5( $ip );
			$count = intval( get_transient( $key ) );

			if ( ! isset( $_POST['_wpnonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['_wpnonce'] ) ), 'lpgc_buy_' . $offer->id ) || ! empty( $_POST['website'] ) ) {
				$error = __( 'Your session expired. Please try again.', 'latepoint-plus' );
			} elseif ( $offer->is_custom() && is_wp_error( $amount_check = $offer->validate_amount( $data['amount'] ) ) ) {
				$error = $amount_check->get_error_message();
			} elseif ( '' === $data['first_name'] || '' === $data['last_name'] || ! is_email( $data['buyer_email'] ) ) {
				$error = __( 'Please enter your name and a valid email address.', 'latepoint-plus' );
			} elseif ( '' !== $data['recipient_email'] && ! is_email( $data['recipient_email'] ) ) {
				$error = __( 'The recipient email address is not valid.', 'latepoint-plus' );
			} elseif ( ! self::is_valid_delivery_date( $data['deliver_on'] ) ) {
				$error = __( 'Please choose a delivery date from today up to one year ahead.', 'latepoint-plus' );
			} elseif ( $count >= 8 ) {
				$error = __( 'Too many attempts. Please try again in 15 minutes.', 'latepoint-plus' );
			} else {
				set_transient( $key, $count + 1, 15 * MINUTE_IN_SECONDS );
				$invoice = self::create_sale( $offer, $data );
				if ( is_wp_error( $invoice ) ) {
					$error = $invoice->get_error_message();
				} else {
					wp_safe_redirect( $invoice->get_pay_url() );
					exit;
				}
			}
		}

		self::render_page( $offer, $data, $error );
		exit;
	}

	private static function render_page( $offer, $data, $error ) {
		header( 'X-Robots-Tag: noindex, nofollow' );

		// Extra styles for the box, loaded by LatePoint's clean layout together with its own.
		wp_register_style( 'latepoint-plus-gift-cards-buy-box', LATEPOINT_PLUS_PLUGIN_URL . 'public/gift-cards/css/gift-cards-buy-box.css', array(), LATEPOINT_PLUS_VERSION );
		add_filter(
			'latepoint_clean_layout_css_files',
			function ( $files ) {
				$files[] = 'latepoint-plus-gift-cards-buy-box';
				return $files;
			}
		);
		$data = array_merge( array_fill_keys( array( 'first_name', 'last_name', 'buyer_email', 'recipient_name', 'recipient_email', 'message', 'deliver_on', 'amount' ), '' ), (array) $data );
		include LATEPOINT_GIFT_CARDS_MODULE_PATH . 'views/gift_card_offers/public_buy.php';
	}
}
