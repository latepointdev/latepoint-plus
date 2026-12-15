<?php
/**
 * Airwallex Payment Helper
 *
 * Handles LatePoint hook integrations for Airwallex payments.
 */

if (!defined('ABSPATH')) {
    exit;
}

class OsAirwallexPaymentHelper
{

    /**
     * Processor code
     */
    const PROCESSOR_CODE = 'airwallex';

    /**
     * Initialize hooks
     */
    public static function init_hooks()
    {
        // Register as payment processor
        add_filter('latepoint_payment_processors', array(__CLASS__, 'register_payment_processor'));

        // Add settings fields (admin)
        add_action('latepoint_payment_processor_settings', array(__CLASS__, 'add_settings_fields'), 10, 1);

        // Inject Airwallex drop-in UI element into LatePoint V5 booking form payment step
        add_action('latepoint_step_payment__pay_content', array(__CLASS__, 'add_payment_fields'), 10, 1);
        add_action('latepoint_order_payment__pay_content_after', array(__CLASS__, 'add_payment_fields'), 10, 1);

        // Enable payment times
        add_filter('latepoint_get_enabled_payment_times', array(__CLASS__, 'add_enabled_payment_times'));
        add_filter('latepoint_get_all_payment_times', array(__CLASS__, 'add_all_payment_times'));

        // Process payments
        add_filter('latepoint_process_payment_for_order_intent', array(__CLASS__, 'process_payment'), 10, 2);

        // Add localized vars for frontend
        add_filter('latepoint_localized_vars_front', array(__CLASS__, 'add_localized_vars'));

        // AJAX handlers
        add_action('wp_ajax_latepoint_airwallex_create_intent', array(__CLASS__, 'ajax_create_intent'));
        add_action('wp_ajax_nopriv_latepoint_airwallex_create_intent', array(__CLASS__, 'ajax_create_intent'));
        add_action('wp_ajax_latepoint_airwallex_test_connection', array(__CLASS__, 'ajax_test_connection'));
    }

    /**
     * Register Airwallex as a payment processor
     */
    public static function register_payment_processor($processors)
    {
        $processors[self::PROCESSOR_CODE] = array(
            'code' => self::PROCESSOR_CODE,
            'name' => 'Airwallex',
            'image_url' => LATEPOINT_PLUS_PLUGIN_URL . 'assets/airwallex/images/airwallex-logo.svg',
        );
        return $processors;
    }

    /**
     * Add settings fields for Airwallex
     */
    public static function add_settings_fields($processor_code)
    {
        if ($processor_code !== self::PROCESSOR_CODE) {
            return;
        }

        $has_credentials = OsPlusAirwallexModule::has_credentials();
        $views_path = LATEPOINT_PLUS_PLUGIN_PATH . 'lib/modules/airwallex/views/';

        if (file_exists($views_path . 'settings.php')) {
            include $views_path . 'settings.php';
        }
    }

    /**
     * Add payment integration fields/container for Airwallex
     *
     * @param $cart
     */
    public static function add_payment_fields($cart = null)
    {
        // V5 UI element:
        ?>
        <div class="lp-payment-method-content" data-processor="<?php echo esc_attr(self::PROCESSOR_CODE); ?>"
            style="display: none;">
            <div class="lp-airwallex-payment-wrapper" id="lp-airwallex-wrapper">
                <div class="lp-airwallex-dropin-container" id="lp-airwallex-dropin">
                    <div class="lp-airwallex-loading"><?php esc_html_e('Loading payment form&hellip;', 'latepoint-plus'); ?>
                    </div>
                </div>
            </div>
        </div>
        <?php
    }

    /**
     * Shared payment time entry definition.
     */
    private static function get_payment_time_entry()
    {
        return array(
            'code' => LATEPOINT_PAYMENT_METHOD_CARD,
            'label' => __('Credit/Debit Card', 'latepoint-plus'),
            'image_url' => LATEPOINT_IMAGES_URL . 'payment_card.png',
        );
    }

    /**
     * Add all payment times for Airwallex
     */
    public static function add_all_payment_times($payment_times)
    {
        $payment_times[LATEPOINT_PAYMENT_TIME_NOW][LATEPOINT_PAYMENT_METHOD_CARD][self::PROCESSOR_CODE] = self::get_payment_time_entry();
        return $payment_times;
    }

    /**
     * Add enabled payment times
     */
    public static function add_enabled_payment_times($enabled_payment_times)
    {
        if (!OsSettingsHelper::is_on('enable_payment_processor_' . self::PROCESSOR_CODE)) {
            return $enabled_payment_times;
        }

        if (!OsPlusAirwallexModule::has_credentials()) {
            return $enabled_payment_times;
        }

        $enabled_payment_times[LATEPOINT_PAYMENT_TIME_NOW][LATEPOINT_PAYMENT_METHOD_CARD][self::PROCESSOR_CODE] = self::get_payment_time_entry();
        return $enabled_payment_times;
    }

    /**
     * Add localized variables for frontend
     */
    public static function add_localized_vars($vars)
    {
        if (!OsSettingsHelper::is_on('enable_payment_processor_' . self::PROCESSOR_CODE)) {
            return $vars;
        }

        $vars['airwallex_processor_code'] = self::PROCESSOR_CODE;
        $vars['airwallex_create_intent_action'] = 'latepoint_airwallex_create_intent';

        return $vars;
    }

    /**
     * Process payment for order intent
     *
     * The payment intent ID arrives from the browser, so it is never trusted on its own.
     * It is fetched from Airwallex and must (1) have succeeded, (2) have been created for
     * THIS order intent, (3) be in the shop's currency and (4) match the amount to charge.
     * Otherwise a small payment, a payment in a weaker currency, or a payment made for a
     * different order could be replayed to pay for this one.
     */
    public static function process_payment($result, $order_intent)
    {
        // An earlier handler (for example gift cards) already rejected this payment.
        if (is_array($result) && isset($result['status']) && $result['status'] === LATEPOINT_STATUS_ERROR) {
            return $result;
        }

        if (!OsPaymentsHelper::should_processor_handle_payment_for_order_intent(self::PROCESSOR_CODE, $order_intent)) {
            return $result;
        }

        $error = function ($message) {
            return array('status' => LATEPOINT_STATUS_ERROR, 'message' => $message);
        };

        // An order intent that already became an order must not be paid for a second time.
        if (!empty($order_intent->order_id)) {
            return $error(__('This order has already been processed.', 'latepoint-plus'));
        }

        // Get payment intent ID from order intent
        $payment_intent_id = $order_intent->get_payment_data_value('airwallex_payment_intent_id');

        if (empty($payment_intent_id) || !preg_match('/^[A-Za-z0-9_\-]{6,100}$/', (string) $payment_intent_id)) {
            return $error(__('Payment intent ID not found.', 'latepoint-plus'));
        }

        // Verify payment intent status with Airwallex (server to server).
        $payment_intent = OsAirwallexApiHelper::get_payment_intent($payment_intent_id);

        if (!$payment_intent) {
            return $error(__('Could not verify payment status.', 'latepoint-plus'));
        }

        $status = isset($payment_intent['status']) ? $payment_intent['status'] : '';

        if ($status !== 'SUCCEEDED') {
            if (in_array($status, array('REQUIRES_PAYMENT_METHOD', 'REQUIRES_CUSTOMER_ACTION', 'REQUIRES_CAPTURE'), true)) {
                return $error(__('Payment requires additional action.', 'latepoint-plus'));
            }
            return $error(sprintf(__('Payment failed. Status: %s', 'latepoint-plus'), $status));
        }

        // The payment must belong to this order intent...
        $intent_key = isset($payment_intent['metadata']['order_intent_key']) ? (string) $payment_intent['metadata']['order_intent_key'] : '';
        if ($intent_key === '' || !hash_equals((string) $order_intent->intent_key, $intent_key)) {
            error_log('Airwallex: payment intent ' . $payment_intent_id . ' does not belong to order intent ' . $order_intent->intent_key);
            return $error(__('This payment does not match the order.', 'latepoint-plus'));
        }

        // ...in the shop's currency...
        $expected_currency = self::store_currency();
        $paid_currency = isset($payment_intent['currency']) ? strtoupper((string) $payment_intent['currency']) : '';
        if ($paid_currency !== $expected_currency) {
            error_log('Airwallex: currency mismatch on ' . $payment_intent_id . ' (paid ' . $paid_currency . ', expected ' . $expected_currency . ')');
            return $error(__('This payment does not match the order.', 'latepoint-plus'));
        }

        // ...for the amount due (compared at the currency's own precision).
        $decimals = OsAirwallexApiHelper::currency_decimals($expected_currency);
        $expected_amount = round((float) $order_intent->charge_amount, $decimals);
        $paid_amount = round((float) (isset($payment_intent['captured_amount']) && (float) $payment_intent['captured_amount'] > 0 ? $payment_intent['captured_amount'] : (isset($payment_intent['amount']) ? $payment_intent['amount'] : 0)), $decimals);
        if (abs($paid_amount - $expected_amount) > 0.5 * pow(10, -$decimals)) {
            error_log('Airwallex: amount mismatch on ' . $payment_intent_id . ' (paid ' . $paid_amount . ', expected ' . $expected_amount . ')');
            return $error(__('The amount paid does not match the order total.', 'latepoint-plus'));
        }

        return array(
            'status' => LATEPOINT_STATUS_SUCCESS,
            'charge_id' => $payment_intent_id,
            'processor' => self::PROCESSOR_CODE,
            'kind' => LATEPOINT_TRANSACTION_KIND_CAPTURE,
        );
    }

    /**
     * The shop's currency as an upper-case ISO code. Always read from settings; never
     * from the request.
     */
    public static function store_currency()
    {
        return strtoupper((string) OsSettingsHelper::get_settings_value('currency_iso_code', 'usd'));
    }

    /**
     * AJAX: Create payment intent
     */
    public static function ajax_create_intent()
    {
        // Each intent is a call to Airwallex's API on the shop's account, so limit how many a
        // single visitor can create (REMOTE_ADDR only: forwarded headers can be faked).
        $ip = isset($_SERVER['REMOTE_ADDR']) ? (string) $_SERVER['REMOTE_ADDR'] : 'unknown';
        $throttle_key = 'lp_awx_thr_' . substr(md5($ip), 0, 24);
        $created = (int) get_transient($throttle_key);
        if ($created >= 20) {
            wp_send_json_error(array('message' => __('Too many payment attempts. Please wait a few minutes and try again.', 'latepoint-plus')));
        }
        set_transient($throttle_key, $created + 1, 10 * MINUTE_IN_SECONDS);

        // A card payment started from a course checkout: the amount comes from the course
        // (calculated on the server), not from a booking cart.
        if (!empty($_POST['lp_course_id'])) {
            self::create_course_intent();
            return;
        }

        // Recreate LatePoint cart from POST data to calculate the required charge amount securely
        $params = wp_unslash($_POST);
        OsStepsHelper::set_required_objects($params);

        $booking_form_page_url = isset($params['booking_form_page_url']) ? esc_url_raw($params['booking_form_page_url']) : OsUtilHelper::get_referrer();
        $order_intent = OsOrderIntentHelper::create_or_update_order_intent(
            OsStepsHelper::$cart_object,
            OsStepsHelper::$restrictions,
            OsStepsHelper::$presets,
            $booking_form_page_url,
            OsStepsHelper::get_customer_object_id()
        );

        if (!$order_intent->is_bookable()) {
            wp_send_json_error(array('message' => empty($order_intent->get_error_messages()) ? __('Booking slot is not available anymore.', 'latepoint-plus') : implode(', ', $order_intent->get_error_messages())));
        }

        // Amount and currency are both decided here, on the server. The browser is not asked
        // for a currency: letting it choose one would let a visitor pay 100 JPY for a 100 USD order.
        $currency = self::store_currency();
        $amount = round((float) $order_intent->charge_amount, OsAirwallexApiHelper::currency_decimals($currency));
        $order_intent_key = $order_intent->intent_key;

        if ($amount <= 0) {
            wp_send_json_error(array('message' => __('Invalid amount.', 'latepoint-plus')));
        }

        // The order intent key ties this payment to this order; process_payment() checks it.
        $metadata = array(
            'order_intent_key' => (string) $order_intent_key,
        );

        $payment_intent = OsAirwallexApiHelper::create_payment_intent($amount, $currency, $metadata);

        if (!$payment_intent) {
            wp_send_json_error(array('message' => __('Failed to create payment intent.', 'latepoint-plus')));
        }

        wp_send_json_success(array(
            'payment_intent_id' => $payment_intent['id'],
            'client_secret' => $payment_intent['client_secret'],
        ));
    }

    /**
     * Create a payment intent for a course checkout. The amount and reference are worked
     * out by the Courses module from the course, the signed-in customer and the applied
     * codes; nothing about the price is read from the request.
     */
    private static function create_course_intent()
    {
        if (!class_exists('OsPlusCoursesFeatureHelper')) {
            wp_send_json_error(array('message' => __('Course payments are not available.', 'latepoint-plus')));
        }
        $details = OsPlusCoursesFeatureHelper::card_payment_details(
            intval($_POST['lp_course_id']),
            isset($_POST['coupon_code']) ? wp_unslash($_POST['coupon_code']) : '',
            isset($_POST['gift_card_code']) ? wp_unslash($_POST['gift_card_code']) : ''
        );
        if (is_wp_error($details)) {
            wp_send_json_error(array('message' => $details->get_error_message()));
        }

        $currency = self::store_currency();
        $amount = round((float) $details['amount'], OsAirwallexApiHelper::currency_decimals($currency));
        if ($amount <= 0) {
            wp_send_json_error(array('message' => __('Nothing to pay for this course.', 'latepoint-plus')));
        }

        $payment_intent = OsAirwallexApiHelper::create_payment_intent($amount, $currency, array('lp_reference' => $details['reference']));
        if (!$payment_intent) {
            wp_send_json_error(array('message' => __('Failed to create payment intent.', 'latepoint-plus')));
        }

        wp_send_json_success(array(
            'payment_intent_id' => $payment_intent['id'],
            'client_secret' => $payment_intent['client_secret'],
        ));
    }

    /**
     * Check, with Airwallex, a payment that is not tied to a LatePoint order intent (course
     * enrolments). It must have succeeded, carry this reference, be in the shop's currency
     * and be for the expected amount. The same payment cannot be used twice.
     *
     * @return true|WP_Error
     */
    public static function verify_standalone_payment($payment_intent_id, $expected_amount, $reference)
    {
        $fail = function () {
            return new WP_Error('payment', __('We could not verify your card payment. You have not been enrolled.', 'latepoint-plus'));
        };

        if (!preg_match('/^[A-Za-z0-9_\-]{6,100}$/', (string) $payment_intent_id)) {
            return $fail();
        }
        $used_key = 'lp_awx_used_' . md5($payment_intent_id);
        if (get_option($used_key)) {
            return $fail();
        }

        $intent = OsAirwallexApiHelper::get_payment_intent($payment_intent_id);
        if (!$intent || (isset($intent['status']) ? $intent['status'] : '') !== 'SUCCEEDED') {
            return $fail();
        }
        $ref = isset($intent['metadata']['lp_reference']) ? (string) $intent['metadata']['lp_reference'] : '';
        if ($ref === '' || !hash_equals((string) $reference, $ref)) {
            return $fail();
        }
        $currency = self::store_currency();
        if (strtoupper(isset($intent['currency']) ? (string) $intent['currency'] : '') !== $currency) {
            return $fail();
        }
        $decimals = OsAirwallexApiHelper::currency_decimals($currency);
        $paid = round((float) (!empty($intent['captured_amount']) ? $intent['captured_amount'] : (isset($intent['amount']) ? $intent['amount'] : 0)), $decimals);
        if (abs($paid - round((float) $expected_amount, $decimals)) > 0.5 * pow(10, -$decimals)) {
            return $fail();
        }

        // Mark it used (add_option is atomic: only one request can create the row).
        if (!add_option($used_key, time(), '', 'no')) {
            return $fail();
        }
        return true;
    }

    /**
     * AJAX: Test connection
     */
    public static function ajax_test_connection()
    {

        if (!current_user_can('manage_options')) {
            wp_send_json_error(array('message' => __('Unauthorized.', 'latepoint-plus')));
        }

        $result = OsAirwallexApiHelper::test_connection();

        if ($result['success']) {
            wp_send_json_success(array('message' => $result['message']));
        } else {
            wp_send_json_error(array('message' => $result['message']));
        }
    }
}
