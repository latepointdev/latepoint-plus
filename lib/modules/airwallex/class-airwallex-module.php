<?php
/**
 * Airwallex Payment Module
 *
 * Adds Airwallex payment processor support to LatePoint - enables
 * credit card and alternative payment methods via Airwallex.
 */

if (!defined('ABSPATH')) {
    exit;
}

if (!class_exists('OsPlusAirwallexModule')):

    /**
     * Airwallex Payment Module Class
     */
    class OsPlusAirwallexModule extends OsPlusModuleBase
    {

        /**
         * Module name
         */
        protected static $module_name = 'airwallex';

        /**
         * Module version
         */
        protected static $module_version = '1.0.0';

        /**
         * Airwallex API Base URLs
         */
        const API_URL_PRODUCTION = 'https://api.airwallex.com/api/v1';
        const API_URL_SANDBOX = 'https://api-demo.airwallex.com/api/v1';
        const SIGNUP_URL = 'https://www.airwallex.com/signup';

        /**
         * Initialize the module
         */
        public static function init()
        {
            // Enqueue admin assets
            add_action('latepoint_plus_enqueue_admin_assets', array(__CLASS__, 'enqueue_admin_assets'));

            // Enqueue frontend assets
            add_action('latepoint_wp_enqueue_scripts', array(__CLASS__, 'enqueue_frontend_assets'));

            // Initialize payment helper hooks manually due to non-standard filename autoloader miss
            require_once dirname(__FILE__) . '/helpers/airwallex_api_helper.php';
            require_once dirname(__FILE__) . '/helpers/airwallex_payment_helper.php';

            if (class_exists('OsAirwallexPaymentHelper')) {
                OsAirwallexPaymentHelper::init_hooks();
            }
        }

        /**
         * Enqueue admin scripts and styles
         */
        public static function enqueue_admin_assets()
        {
            wp_enqueue_style(
                'latepoint-plus-airwallex-admin',
                LATEPOINT_PLUS_PLUGIN_URL . 'assets/airwallex/css/airwallex-admin.css',
                array(),
                self::$module_version
            );

            wp_enqueue_script(
                'latepoint-plus-airwallex-admin',
                LATEPOINT_PLUS_PLUGIN_URL . 'assets/airwallex/js/airwallex-admin.js',
                array('jquery'),
                self::$module_version,
                true
            );
        }

        /**
         * Enqueue frontend scripts and styles
         */
        public static function enqueue_frontend_assets()
        {
            // Only load if Airwallex is enabled
            if (!OsSettingsHelper::is_on('enable_payment_processor_airwallex')) {
                return;
            }

            $env = OsSettingsHelper::get_settings_value('airwallex_environment', 'sandbox');
            $js_sdk_url = ($env === 'production')
                ? 'https://checkout.airwallex.com/assets/elements.bundle.min.js'
                : 'https://checkout-demo.airwallex.com/assets/elements.bundle.min.js';

            // Airwallex JS SDK
            wp_enqueue_script(
                'airwallex-elements',
                $js_sdk_url,
                array(),
                null,
                true
            );

            wp_enqueue_style(
                'latepoint-plus-airwallex-front',
                LATEPOINT_PLUS_PLUGIN_URL . 'public/airwallex/css/airwallex-front.css',
                array(),
                self::$module_version
            );

            wp_enqueue_script(
                'latepoint-plus-airwallex-front',
                LATEPOINT_PLUS_PLUGIN_URL . 'public/airwallex/js/airwallex-front.js',
                array('jquery', 'airwallex-elements'),
                time(),
                true
            );

            // Localize script with settings
            wp_localize_script('latepoint-plus-airwallex-front', 'latepoint_airwallex_params', array(
                'environment' => $env,
                'checkout_mode' => OsSettingsHelper::get_settings_value('airwallex_checkout_mode', 'dropin'),
                'ajax_url' => admin_url('admin-ajax.php'),
            ));
        }

        /**
         * Get API base URL based on environment
         */
        public static function get_api_url()
        {
            $env = OsSettingsHelper::get_settings_value('airwallex_environment', 'sandbox');
            return ($env === 'production') ? self::API_URL_PRODUCTION : self::API_URL_SANDBOX;
        }

        /**
         * Check if credentials are configured
         */
        public static function has_credentials()
        {
            $client_id = OsSettingsHelper::get_settings_value('airwallex_client_id', '');
            $api_key = OsSettingsHelper::get_settings_value('airwallex_api_key', '');
            return !empty($client_id) && !empty($api_key);
        }
    }

endif;
