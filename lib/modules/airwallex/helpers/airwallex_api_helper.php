<?php
/**
 * Airwallex API Helper
 *
 * Handles all API communication with Airwallex.
 */

if (!defined('ABSPATH')) {
    exit;
}

class OsAirwallexApiHelper
{

    /**
     * Cached access token
     */
    private static $access_token = null;
    private static $token_expires_at = 0;

    /**
     * Get access token from Airwallex
     *
     * @return string|false Access token or false on failure
     */
    public static function get_access_token()
    {
        // Return cached token if still valid (with 60 second buffer)
        if (self::$access_token && time() < (self::$token_expires_at - 60)) {
            return self::$access_token;
        }

        $client_id = OsSettingsHelper::get_settings_value('airwallex_client_id', '');
        $api_key = OsSettingsHelper::get_settings_value('airwallex_api_key', '');

        if (empty($client_id) || empty($api_key)) {
            return false;
        }

        $api_url = OsPlusAirwallexModule::get_api_url();
        $response = wp_remote_post($api_url . '/authentication/login', array(
            'headers' => array(
                'Content-Type' => 'application/json',
                'x-client-id' => $client_id,
                'x-api-key' => $api_key,
                'x-api-version' => '2024-06-30'
            ),
            'body' => '{}',
            'timeout' => 30,
        ));

        if (is_wp_error($response)) {
            error_log('Airwallex API: Authentication failed - ' . $response->get_error_message());
            return false;
        }

        $body = json_decode(wp_remote_retrieve_body($response), true);
        $status_code = wp_remote_retrieve_response_code($response);

        if ($status_code !== 201 || empty($body['token'])) {
            error_log('Airwallex API: Authentication failed - Status: ' . $status_code);
            return false;
        }

        self::$access_token = $body['token'];
        // Token expires in 30 minutes by default
        self::$token_expires_at = time() + (isset($body['expires_in']) ? $body['expires_in'] : 1800);

        return self::$access_token;
    }

    /**
     * Make API request to Airwallex
     *
     * @param string $endpoint API endpoint
     * @param string $method HTTP method
     * @param array $data Request data
     * @return array|false Response data or false on failure
     */
    public static function api_request($endpoint, $method = 'GET', $data = array())
    {
        $token = self::get_access_token();
        if (!$token) {
            return false;
        }

        $api_url = OsPlusAirwallexModule::get_api_url();
        $args = array(
            'method' => $method,
            'headers' => array(
                'Content-Type' => 'application/json',
                'Authorization' => 'Bearer ' . $token,
            ),
            'timeout' => 30,
        );

        if (!empty($data) && in_array($method, array('POST', 'PUT', 'PATCH'))) {
            $args['body'] = json_encode($data);
        }

        $response = wp_remote_request($api_url . $endpoint, $args);

        if (is_wp_error($response)) {
            error_log('Airwallex API: Request failed - ' . $response->get_error_message());
            return false;
        }

        $body = json_decode(wp_remote_retrieve_body($response), true);
        $status_code = wp_remote_retrieve_response_code($response);

        if ($status_code >= 400) {
            // Log the status and Airwallex's error code only, not the whole response body.
            $error_code = is_array($body) && isset($body['code']) ? (string) $body['code'] : 'unknown';
            error_log('Airwallex API: Request failed - Status: ' . $status_code . ' - Code: ' . sanitize_text_field($error_code));
            return false;
        }

        return $body;
    }

    /**
     * Number of decimal places Airwallex accepts for a currency.
     *
     * @param string $currency ISO code.
     * @return int
     */
    public static function currency_decimals($currency)
    {
        $zero = array('JPY', 'KRW', 'VND', 'CLP', 'ISK', 'UGX', 'XAF', 'XOF', 'XPF', 'PYG', 'RWF', 'KMF', 'GNF', 'DJF', 'VUV');
        $three = array('BHD', 'JOD', 'KWD', 'OMR', 'TND');
        $currency = strtoupper((string) $currency);
        if (in_array($currency, $zero, true)) {
            return 0;
        }
        if (in_array($currency, $three, true)) {
            return 3;
        }
        return 2;
    }

    /**
     * Create a PaymentIntent
     *
     * @param float $amount Amount in decimal (e.g., 100.00)
     * @param string $currency Currency code (e.g., 'usd')
     * @param array $metadata Additional metadata
     * @return array|false PaymentIntent data or false on failure
     */
    public static function create_payment_intent($amount, $currency, $metadata = array())
    {
        $data = array(
            'amount' => round((float) $amount, self::currency_decimals($currency)),
            'currency' => strtoupper($currency),
            'request_id' => wp_generate_uuid4(),
            'merchant_order_id' => isset($metadata['order_id']) ? (string) $metadata['order_id'] : wp_generate_uuid4(),
        );

        if (!empty($metadata)) {
            $data['metadata'] = $metadata;
        }

        $response = self::api_request('/pa/payment_intents/create', 'POST', $data);

        if (!$response || empty($response['id'])) {
            return false;
        }

        return $response;
    }

    /**
     * Confirm a PaymentIntent
     *
     * @param string $payment_intent_id PaymentIntent ID
     * @param array $payment_method Payment method details
     * @return array|false Confirmation result or false on failure
     */
    public static function confirm_payment_intent($payment_intent_id, $payment_method = array())
    {
        $data = array(
            'request_id' => wp_generate_uuid4(),
        );

        if (!empty($payment_method)) {
            $data['payment_method'] = $payment_method;
        }

        return self::api_request('/pa/payment_intents/' . $payment_intent_id . '/confirm', 'POST', $data);
    }

    /**
     * Get PaymentIntent details
     *
     * @param string $payment_intent_id PaymentIntent ID
     * @return array|false PaymentIntent data or false on failure
     */
    public static function get_payment_intent($payment_intent_id)
    {
        return self::api_request('/pa/payment_intents/' . $payment_intent_id);
    }

    /**
     * Request body for a refund. Airwallex takes the amount in decimals, rounded to the currency.
     *
     * @param string $payment_intent_id PaymentIntent that was paid.
     * @param float  $amount            Amount to give back.
     * @param string $currency          Currency of the payment.
     * @param string $request_id        Unique id for this attempt.
     * @return array
     */
    public static function build_refund_request($payment_intent_id, $amount, $currency, $request_id = '')
    {
        return array(
            'request_id' => $request_id !== '' ? $request_id : wp_generate_uuid4(),
            'payment_intent_id' => (string) $payment_intent_id,
            'amount' => round((float) $amount, self::currency_decimals($currency)),
            'reason' => 'Requested by merchant',
        );
    }

    /**
     * Refund (part of) a payment.
     *
     * @return array|false Airwallex's refund object, or false when Airwallex refused it.
     */
    public static function create_refund($payment_intent_id, $amount, $currency)
    {
        $response = self::api_request('/pa/refunds/create', 'POST', self::build_refund_request($payment_intent_id, $amount, $currency));
        if (!is_array($response) || empty($response['id'])) {
            return false;
        }
        if (isset($response['status']) && strtoupper((string) $response['status']) === 'FAILED') {
            return false;
        }
        return $response;
    }

    /**
     * Test API connection
     *
     * @return array Result with 'success' and 'message'
     */
    public static function test_connection()
    {
        $token = self::get_access_token();

        if (!$token) {
            error_log('Airwallex API test_connection failed due to missing/invalid token.');
            return array(
                'success' => false,
                'message' => __('Failed to authenticate with Airwallex. Please check your credentials.', 'latepoint-plus'),
            );
        }

        return array(
            'success' => true,
            'message' => __('Successfully connected to Airwallex.', 'latepoint-plus'),
        );
    }
}
