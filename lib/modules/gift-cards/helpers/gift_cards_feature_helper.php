<?php
/**
 * Gift Cards Feature Helper
 *
 * Hook integrations for gift card functionality.
 *
 * A gift card is treated as a payment (store credit), not as a discount:
 * the order total stays the same, the amount sent to the payment processor
 * is reduced, and the card is recorded as a LatePoint transaction.
 *
 * @package LatePointPlus
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class OsGiftCardsFeatureHelper
 */
class OsGiftCardsFeatureHelper {

	/**
	 * Set by other modules (Courses) while they fire latepoint_order_created for an order whose
	 * gift card credit they have already settled themselves.
	 *
	 * @var bool
	 */
	public static $suppress_order_created = false;

	/**
	 * Initialize hooks.
	 */
	public static function init_hooks() {
		// Admin menu.
		add_filter( 'latepoint_side_menu', array( __CLASS__, 'add_admin_menu' ), 10, 1 );

		// Assets.
		add_action( 'latepoint_admin_enqueue_scripts', array( __CLASS__, 'enqueue_admin_assets' ) );
		add_action( 'latepoint_wp_enqueue_scripts', array( __CLASS__, 'enqueue_frontend_assets' ) );
		add_filter( 'latepoint_localized_vars_front', array( __CLASS__, 'add_localized_vars' ) );

		// Checkout.
		add_action( 'latepoint_after_verify_step_content', array( __CLASS__, 'output_checkout_field' ) );
		add_filter( 'latepoint_cart_amount_to_charge', array( __CLASS__, 'reduce_amount_to_charge' ), 20, 2 );
		add_filter( 'set_order_intent_data_from_cart', array( __CLASS__, 'store_on_order_intent' ), 20, 2 );
		add_filter( 'latepoint_should_step_be_skipped', array( __CLASS__, 'skip_payment_steps' ), 20, 3 );
		add_filter( 'latepoint_cart_price_breakdown_rows', array( __CLASS__, 'add_gift_card_to_cart_breakdown' ), 20, 2 );

		// Order completion.
		add_filter( 'latepoint_before_order_save_from_order_intent', array( __CLASS__, 'verify_balance_before_order' ) );
		add_action( 'latepoint_order_created', array( __CLASS__, 'on_order_created' ), 5, 1 );

		// Refunds.
		add_action( 'latepoint_order_updated', array( __CLASS__, 'on_order_updated' ), 10, 2 );
		add_action( 'latepoint_order_will_be_deleted', array( __CLASS__, 'refund_order' ), 10, 1 );

		// LatePoint's "Issue a Refund" button on a payment made with a gift card.
		add_filter( 'latepoint_transaction_is_refund_available', array( __CLASS__, 'transaction_is_refund_available' ), 10, 2 );
		add_filter( 'latepoint_process_refund', array( __CLASS__, 'process_refund' ), 10, 3 );

		// Customer dashboard: "Gift Cards" tab listing the cards assigned to the customer.
		add_action( 'latepoint_customer_dashboard_after_tabs', array( __CLASS__, 'add_customer_dashboard_tab' ), 10, 1 );
		add_action( 'latepoint_customer_dashboard_after_tab_contents', array( __CLASS__, 'add_customer_dashboard_tab_content' ), 10, 1 );

		// Naming in LatePoint's transaction lists.
		add_filter( 'latepoint_all_payment_methods_for_select', array( __CLASS__, 'add_payment_method_name' ) );
	}

	/**
	 * Add admin menu item.
	 *
	 * @param array $menus Menu items.
	 * @return array
	 */
	public static function add_admin_menu( $menus ) {
		if ( ! OsAuthHelper::get_current_user()->has_capability( 'settings__edit' ) ) {
			return $menus;
		}

		$gift_card_menu = array(
			'id'       => 'gift_cards',
			'label'    => __( 'Gift Cards', 'latepoint-plus' ),
			'icon'     => 'latepoint-icon latepoint-icon-tag',
			'link'     => OsRouterHelper::build_link( array( 'gift_cards', 'index' ) ),
			'children' => array(
				array(
					'label' => __( 'All Gift Cards', 'latepoint-plus' ),
					'icon'  => '',
					'link'  => OsRouterHelper::build_link( array( 'gift_cards', 'index' ) ),
				),
				array(
					'label' => __( 'Gift Card Shop', 'latepoint-plus' ),
					'icon'  => '',
					'link'  => OsRouterHelper::build_link( array( 'gift_card_offers', 'index' ) ),
				),
			),
		);

		// Place it just before Settings.
		$position = count( $menus );
		foreach ( $menus as $index => $menu ) {
			if ( isset( $menu['id'] ) && 'settings' === $menu['id'] ) {
				$position = $index;
				break;
			}
		}

		array_splice( $menus, $position, 0, array( $gift_card_menu ) );

		return $menus;
	}

	/**
	 * Enqueue admin assets.
	 */
	public static function enqueue_admin_assets() {
		wp_enqueue_style(
			'latepoint-gift-cards-admin',
			LATEPOINT_PLUS_PLUGIN_URL . 'assets/gift-cards/css/gift-cards-admin.css',
			array(),
			LATEPOINT_PLUS_VERSION
		);

		wp_enqueue_script(
			'latepoint-gift-cards-admin',
			LATEPOINT_PLUS_PLUGIN_URL . 'assets/gift-cards/js/gift-cards-admin.js',
			array( 'jquery' ),
			LATEPOINT_PLUS_VERSION,
			true
		);

		wp_localize_script(
			'latepoint-gift-cards-admin',
			'lpgcAdmin',
			array(
				'copied' => __( 'Copied.', 'latepoint-plus' ),
				'failed'    => __( 'Something went wrong. Please try again.', 'latepoint-plus' ),
				'needEmail' => __( 'Please enter an email address.', 'latepoint-plus' ),
			)
		);
	}

	/**
	 * Enqueue frontend assets.
	 */
	public static function enqueue_frontend_assets() {
		wp_enqueue_style(
			'latepoint-gift-cards-front',
			LATEPOINT_PLUS_PLUGIN_URL . 'public/gift-cards/css/gift-cards-front.css',
			array(),
			LATEPOINT_PLUS_VERSION
		);

		wp_enqueue_script(
			'latepoint-gift-cards-front',
			LATEPOINT_PLUS_PLUGIN_URL . 'public/gift-cards/js/gift-cards-front.js',
			array( 'jquery' ),
			LATEPOINT_PLUS_VERSION,
			true
		);
	}

	/**
	 * Add localized variables for frontend.
	 *
	 * @param array $vars Localized variables.
	 * @return array
	 */
	public static function add_localized_vars( $vars ) {
		$vars['gift_card_apply_route']   = OsRouterHelper::build_route_name( 'gift_cards', 'apply' );
		$vars['gift_card_remove_route']  = OsRouterHelper::build_route_name( 'gift_cards', 'remove' );
		$vars['gift_card_credit_route']  = OsRouterHelper::build_route_name( 'gift_cards', 'apply_credit' );
		$vars['gift_card_empty_message'] = __( 'Please enter a gift card code.', 'latepoint-plus' );
		$vars['gift_card_error_message'] = __( 'Something went wrong. Please try again.', 'latepoint-plus' );

		return $vars;
	}

	/**
	 * Gift card input shown under the order summary at checkout.
	 */
	public static function output_checkout_field() {
		$cart = OsStepsHelper::$cart_object;
		if ( ! $cart || $cart->is_empty() || floatval( $cart->get_total() ) <= 0 ) {
			return;
		}

		$applied = OsGiftCardsHelper::get_credit_for_cart( $cart );
		?>
		<div class="lpgc-checkout">
			<?php if ( $applied ) : ?>
				<div class="lpgc-applied">
					<span>
						<?php
						echo esc_html(
							sprintf(
								/* translators: 1: gift card code, 2: amount */
								__( '%1$s applied: %2$s', 'latepoint-plus' ),
								$applied['gift_card']->code,
								OsMoneyHelper::format_price( $applied['credit'], true, false )
							)
						);
						?>
					</span>
					<button type="button" class="latepoint-btn latepoint-btn-outline latepoint-btn-sm lpgc-remove"><?php esc_html_e( 'Remove', 'latepoint-plus' ); ?></button>
				</div>
			<?php else : ?>
				<?php
				$customer_id = class_exists( 'OsAuthHelper' ) ? intval( OsAuthHelper::get_logged_in_customer_id() ) : 0;
				$credit      = $customer_id ? OsStoreCreditHelper::get_balance( $customer_id ) : 0;
				if ( $credit > 0 ) :
					?>
					<div class="lpgc-credit-row">
						<span>
							<?php
							/* translators: %s: store credit balance */
							echo esc_html( sprintf( __( 'You have %s store credit', 'latepoint-plus' ), OsMoneyHelper::format_price( $credit, true, false ) ) );
							?>
						</span>
						<button type="button" class="latepoint-btn latepoint-btn-primary latepoint-btn-sm lpgc-use-credit"><?php esc_html_e( 'Use credit', 'latepoint-plus' ); ?></button>
					</div>
				<?php endif; ?>
				<div class="lpgc-label"><?php esc_html_e( 'Have a gift card?', 'latepoint-plus' ); ?></div>
				<div class="lpgc-row">
					<?php echo OsFormHelper::text_field( 'lpgc_code', __( 'Gift card code', 'latepoint-plus' ), '', array( 'class' => 'lpgc-code', 'autocomplete' => 'off', 'autocapitalize' => 'characters' ) ); ?>
					<button type="button" class="latepoint-btn latepoint-btn-primary lpgc-apply"><?php esc_html_e( 'Apply', 'latepoint-plus' ); ?></button>
				</div>
			<?php endif; ?>
			<div class="lpgc-message" role="alert"></div>
		</div>
		<?php
	}

	/**
	 * Reduce what the customer has to pay now (works for full and deposit payments).
	 *
	 * @param float       $amount Amount to charge.
	 * @param OsCartModel $cart   Cart.
	 * @return mixed
	 */
	public static function reduce_amount_to_charge( $amount, $cart ) {
		$applied = OsGiftCardsHelper::get_credit_for_cart( $cart );
		if ( ! $applied ) {
			return $amount;
		}

		return OsMoneyHelper::pad_to_db_format( max( 0, floatval( $amount ) - $applied['credit'] ) );
	}

	/**
	 * Remember the card on the order intent, so it survives redirects and payment webhooks.
	 *
	 * @param OsOrderIntentModel $order_intent Order intent.
	 * @param OsCartModel        $cart         Cart.
	 * @return OsOrderIntentModel
	 */
	public static function store_on_order_intent( $order_intent, $cart ) {
		$data = json_decode( (string) $order_intent->payment_data, true );
		$data = is_array( $data ) ? $data : array();
		unset( $data['gift_card_code'], $data['gift_card_credit'] );

		$applied = OsGiftCardsHelper::get_credit_for_cart( $cart, $order_intent->customer_id );
		if ( $applied ) {
			$data['gift_card_code']   = $applied['gift_card']->code;
			$data['gift_card_credit'] = OsMoneyHelper::pad_to_db_format( $applied['credit'] );

			// Processors read specs_charge_amount, which LatePoint builds from the full total.
			$order_intent->specs_charge_amount = OsPaymentsHelper::convert_charge_amount_to_requirements( $order_intent->charge_amount, $cart );
		}

		$order_intent->payment_data = wp_json_encode( $data );

		return $order_intent;
	}

	/**
	 * Skip the payment steps when the gift card leaves nothing to pay.
	 *
	 * @param bool        $skip      Skip flag.
	 * @param string      $step_code Step code.
	 * @param OsCartModel $cart      Cart.
	 * @return bool
	 */
	public static function skip_payment_steps( $skip, $step_code, $cart ) {
		if ( $skip || 0 !== strpos( $step_code, 'payment__' ) || ! $cart ) {
			return $skip;
		}

		$applied = OsGiftCardsHelper::get_credit_for_cart( $cart );
		if ( ! $applied ) {
			return $skip;
		}

		if ( $applied['credit'] >= floatval( $cart->get_total() ) ) {
			OsStepsHelper::set_zero_cost_payment_fields();
			return true;
		}

		// The card covers the deposit: there is nothing to enter on the payment form.
		if ( 'payment__pay' === $step_code && LATEPOINT_PAYMENT_TIME_NOW === $cart->payment_time && floatval( $cart->amount_to_charge() ) <= 0 ) {
			return true;
		}

		return $skip;
	}

	/**
	 * Show the gift card below the total on the booking summary.
	 *
	 * @param array       $rows Price breakdown rows.
	 * @param OsCartModel $cart Cart.
	 * @return array
	 */
	public static function add_gift_card_to_cart_breakdown( $rows, $cart ) {
		$applied = OsGiftCardsHelper::get_credit_for_cart( $cart );
		if ( ! $applied ) {
			return $rows;
		}

		$due = max( 0, floatval( $cart->get_total() ) - $applied['credit'] );

		$rows['payments']   = isset( $rows['payments'] ) && is_array( $rows['payments'] ) ? $rows['payments'] : array();
		$rows['payments'][] = array(
			'label'     => __( 'Gift card', 'latepoint-plus' ),
			'raw_value' => OsMoneyHelper::pad_to_db_format( -$applied['credit'] ),
			'value'     => '-' . OsMoneyHelper::format_price( $applied['credit'], true, false ),
			'type'      => 'credit',
		);
		$rows['balance']    = array(
			'label'     => __( 'Left to pay', 'latepoint-plus' ),
			'raw_value' => OsMoneyHelper::pad_to_db_format( $due ),
			'value'     => OsMoneyHelper::format_price( $due, true, false ),
			'style'     => 'total',
		);

		return $rows;
	}

	/**
	 * Stop a free checkout if the card can no longer cover it.
	 *
	 * When money has already been taken by a processor the order is never blocked;
	 * any shortfall then shows as balance due.
	 *
	 * @param OsOrderModel $order Order about to be saved.
	 * @return OsOrderModel
	 * @throws Exception When the gift card cannot cover the order.
	 */
	public static function verify_balance_before_order( $order ) {
		$code   = $order->get_initial_payment_data_value( 'gift_card_code' );
		$credit = floatval( $order->get_initial_payment_data_value( 'gift_card_credit' ) );

		if ( $code && $credit > 0 && floatval( $order->get_initial_payment_data_value( 'charge_amount' ) ) <= 0 ) {
			$gift_card = OsGiftCardsHelper::find_by_code( $code );
			if ( ! $gift_card || ! $gift_card->is_valid() || round( $gift_card->get_available_balance(), 2 ) < round( $credit, 2 ) ) {
				throw new Exception( esc_html__( 'Your gift card balance has changed. Please remove it and apply it again.', 'latepoint-plus' ) );
			}
		}

		return $order;
	}

	/**
	 * Take the money off the card and record it against the order.
	 *
	 * @param OsOrderModel $order Order.
	 */
	public static function on_order_created( $order ) {
		if ( self::$suppress_order_created ) {
			return;
		}
		$code   = $order->get_initial_payment_data_value( 'gift_card_code' );
		$credit = floatval( $order->get_initial_payment_data_value( 'gift_card_credit' ) );

		if ( ! $code || $credit <= 0 || OsGiftCardsHelper::get_order_charges( $order->id ) ) {
			return;
		}

		$gift_card = OsGiftCardsHelper::find_by_code( $code );
		if ( ! $gift_card ) {
			return;
		}

		$amount = $gift_card->deduct_balance(
			$credit,
			$order->id,
			$order->customer_id,
			/* translators: %s: order confirmation code */
			sprintf( __( 'Payment for order %s', 'latepoint-plus' ), $order->confirmation_code )
		);

		$cart_uuid = OsCartsHelper::get_cart_uuid();
		if ( $cart_uuid ) {
			OsGiftCardsHelper::remove_gift_card_from_cart( $cart_uuid );
		}

		if ( $amount <= 0 ) {
			return;
		}

		$transaction                  = new OsTransactionModel();
		$transaction->order_id        = $order->id;
		$transaction->customer_id     = $order->customer_id;
		$transaction->processor       = 'gift_card';
		$transaction->payment_method  = 'gift_card';
		$transaction->payment_portion = $amount >= floatval( $order->total ) ? LATEPOINT_PAYMENT_PORTION_FULL : LATEPOINT_PAYMENT_PORTION_CUSTOM;
		$transaction->kind            = LATEPOINT_TRANSACTION_KIND_CAPTURE;
		$transaction->amount          = OsMoneyHelper::pad_to_db_format( $amount );
		$transaction->status          = LATEPOINT_TRANSACTION_STATUS_SUCCEEDED;
		$transaction->token           = $gift_card->code;
		$transaction->notes           = __( 'Paid with gift card', 'latepoint-plus' );
		$transaction->save();

		self::adjust_invoices( $order, $transaction );
		$order->determine_payment_status();

		do_action( 'latepoint_gift_card_payment_processed', $gift_card, $order, $amount );

		// The card payment may be what completes the order, which can earn cashback.
		if ( class_exists( 'OsStoreCreditHelper' ) ) {
			OsStoreCreditHelper::sync_order( $order );
		}
	}

	/**
	 * Make LatePoint's invoices ask only for what is still owed.
	 *
	 * Together the invoices of an order should add up to its total minus what the
	 * gift card paid. A deposit booking has a second, draft invoice for the
	 * remainder, so drafts are reduced as well (newest first).
	 *
	 * @param OsOrderModel       $order       Order.
	 * @param OsTransactionModel $transaction Gift card transaction.
	 */
	private static function adjust_invoices( $order, $transaction ) {
		$invoices = new OsInvoiceModel();
		$invoices = $invoices->where( array( 'order_id' => $order->id ) )->order_by( 'id desc' )->get_results_as_models();

		if ( ! $invoices ) {
			return;
		}

		$card  = round( floatval( $transaction->amount ), 2 );
		$total = round( floatval( $order->total ), 2 );

		if ( $card >= $total ) {
			// Fully covered: attach the card payment to the first invoice and mark them paid.
			$first = end( $invoices );
			$transaction->update_attributes( array( 'invoice_id' => $first->id ) );
			foreach ( $invoices as $invoice ) {
				$invoice->change_status( LATEPOINT_INVOICE_STATUS_PAID );
			}
			return;
		}

		$invoiced = 0;
		foreach ( $invoices as $invoice ) {
			$invoiced += floatval( $invoice->charge_amount );
		}
		$excess = round( $invoiced - ( $total - $card ), 2 );

		$unpaid = array( LATEPOINT_INVOICE_STATUS_OPEN, LATEPOINT_INVOICE_STATUS_DRAFT );
		foreach ( $invoices as $invoice ) {
			if ( ! in_array( $invoice->status, $unpaid, true ) ) {
				// A deposit that the card covered completely leaves an empty invoice behind.
				if ( floatval( $invoice->charge_amount ) <= 0 ) {
					$invoice->delete();
				}
				continue;
			}
			if ( $excess <= 0 ) {
				continue;
			}
			$cut    = min( $excess, floatval( $invoice->charge_amount ) );
			$excess = round( $excess - $cut, 2 );
			$charge = round( floatval( $invoice->charge_amount ) - $cut, 2 );
			if ( $charge <= 0 ) {
				$invoice->delete();
			} else {
				$invoice->update_attributes( array( 'charge_amount' => OsMoneyHelper::pad_to_db_format( $charge ) ) );
			}
		}
	}

	/**
	 * Return credit when an order is cancelled.
	 *
	 * @param OsOrderModel $order     Order.
	 * @param OsOrderModel $old_order Previous state.
	 */
	public static function on_order_updated( $order, $old_order ) {
		if ( LATEPOINT_ORDER_STATUS_CANCELLED === $order->status && LATEPOINT_ORDER_STATUS_CANCELLED !== $old_order->status ) {
			self::refund_order( $order->id );
		}
	}

	/**
	 * Return whatever the gift cards paid on this order and has not yet been returned.
	 *
	 * @param int $order_id Order ID.
	 */
	public static function refund_order( $order_id ) {
		$order = new OsOrderModel( $order_id );

		foreach ( OsGiftCardsHelper::get_order_charges( $order_id ) as $gift_card_id => $amount ) {
			if ( $amount <= 0 ) {
				continue;
			}
			$gift_card = new OsGiftCardModel( $gift_card_id );
			if ( $gift_card->id ) {
				OsGiftCardsHelper::refund_to_gift_card( $gift_card, $order, $amount, $order->customer_id );
			}
		}
	}

	/**
	 * A payment made with a gift card can be refunded onto that card.
	 *
	 * @param bool               $result      Result so far.
	 * @param OsTransactionModel $transaction Payment.
	 * @return bool
	 */
	public static function transaction_is_refund_available( $result, $transaction ) {
		if ( is_object( $transaction ) && isset( $transaction->processor ) && 'gift_card' === $transaction->processor ) {
			return true;
		}
		return $result;
	}

	/**
	 * Give the money back to the gift card that paid, and record it as a LatePoint refund.
	 *
	 * The credit can never exceed what the card paid on the order (net of earlier refunds),
	 * so refunding here and cancelling the order later cannot return the same money twice.
	 *
	 * @param bool|OsTransactionRefundModel $transaction_refund Result so far.
	 * @param OsTransactionModel            $transaction        Payment being refunded.
	 * @param float                         $amount             Amount to refund.
	 * @return bool|OsTransactionRefundModel
	 * @throws Exception When the card cannot take the refund.
	 */
	public static function process_refund( $transaction_refund, $transaction, $amount = null ) {
		if ( ! is_object( $transaction ) || 'gift_card' !== $transaction->processor ) {
			return $transaction_refund;
		}
		if ( ! $transaction->can_refund() ) {
			throw new Exception( esc_html__( 'Invalid Transaction', 'latepoint-plus' ) );
		}

		$left   = round( floatval( $transaction->amount ) - floatval( $transaction->get_total_refunded_amount() ), 4 );
		$amount = ( null === $amount || floatval( $amount ) <= 0 ) ? $left : round( floatval( $amount ), 4 );
		if ( $amount <= 0 || $amount > $left ) {
			throw new Exception( esc_html__( 'Invalid Refund Amount', 'latepoint-plus' ) );
		}

		$gift_card = OsGiftCardsHelper::find_by_code( (string) $transaction->token );
		if ( ! $gift_card || ! $gift_card->id ) {
			throw new Exception( esc_html__( 'The gift card for this payment no longer exists.', 'latepoint-plus' ) );
		}

		$charges = OsGiftCardsHelper::get_order_charges( $transaction->order_id );
		$net     = isset( $charges[ intval( $gift_card->id ) ] ) ? $charges[ intval( $gift_card->id ) ] : 0;
		if ( $amount > round( $net, 4 ) ) {
			throw new Exception( esc_html__( 'This much has already been returned to the gift card.', 'latepoint-plus' ) );
		}

		$order  = new OsOrderModel( $transaction->order_id );
		$result = OsGiftCardsHelper::refund_to_gift_card( $gift_card, $order, $amount, $transaction->customer_id );
		if ( empty( $result['success'] ) ) {
			throw new Exception( esc_html( $result['message'] ) );
		}

		$transaction_refund                 = new OsTransactionRefundModel();
		$transaction_refund->transaction_id = $transaction->id;
		$transaction_refund->amount         = OsMoneyHelper::pad_to_db_format( $amount );
		$transaction_refund->token          = $gift_card->code;
		if ( ! $transaction_refund->save() ) {
			throw new Exception( implode( ', ', $transaction_refund->get_error_messages() ) );
		}
		do_action( 'latepoint_transaction_refund_created', $transaction_refund );

		return $transaction_refund;
	}

	/**
	 * Name shown for gift card payments.
	 *
	 * @param array $methods Payment methods.
	 * @return array
	 */
	public static function add_payment_method_name( $methods ) {
		$methods['gift_card'] = __( 'Gift Card', 'latepoint-plus' );
		return $methods;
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
			// Same tile the customer dashboard uses for orders, so it looks native.
			echo '<div class="customer-orders-tiles">';
			foreach ($gift_cards as $gc) {
				$status_class = 'approved';
				if ($gc->status === LATEPOINT_GIFT_CARD_STATUS_EXPIRED || $gc->status === LATEPOINT_GIFT_CARD_STATUS_DEPLETED) {
					$status_class = 'cancelled';
				} elseif ($gc->status === LATEPOINT_GIFT_CARD_STATUS_INACTIVE) {
					$status_class = 'pending';
				}

				$is_credit = $gc->is_credit();
				$has_expiry = !$is_credit && !empty($gc->expires_at) && $gc->expires_at !== '0000-00-00' && $gc->expires_at !== '0000-00-00 00:00:00';
				$expires_text = $has_expiry
					? sprintf(
						/* translators: %s: expiry date */
						__('Expires %s', 'latepoint-plus'),
						date_i18n(get_option('date_format'), strtotime($gc->expires_at))
					)
					: __('No expiry', 'latepoint-plus');
				if ($is_credit) {
					$status_class = 'approved';
				}

				echo '<div class="customer-order status-' . esc_attr($status_class) . '">';
				echo '<div class="customer-order-confirmation">' . esc_html($is_credit ? __('Store credit', 'latepoint-plus') : $gc->code) . '</div>';
				echo '<div class="customer-order-datetime">' . esc_html($is_credit ? __('Never expires', 'latepoint-plus') : $gc->get_nice_status() . ' · ' . $expires_text) . '</div>';
				echo '<div class="lpgc-tile-balance"><span class="lpgc-tile-balance-label">' . esc_html__('Balance', 'latepoint-plus') . '</span>';
				echo '<span class="lpgc-tile-balance-amount">' . esc_html(OsMoneyHelper::format_price($gc->current_balance)) . '</span>';
				if (!$is_credit) {
					echo '<span class="lpgc-tile-balance-of">' . esc_html(sprintf(
						/* translators: %s: original gift card value */
						__('of %s', 'latepoint-plus'),
						OsMoneyHelper::format_price($gc->initial_balance)
					)) . '</span>';
				}
				echo '</div>';
				echo '</div>';
			}
			echo '</div>';
		} else {
			echo '<div class="latepoint-message-info latepoint-message">' . esc_html__('No gift cards found.', 'latepoint-plus') . '</div>';
		}

		echo '</div>';
	}
}
