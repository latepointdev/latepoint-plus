<?php
/**
 * Gift Cards Module
 *
 * Adds gift card functionality to LatePoint - reusable credit balance
 * that customers can use across multiple bookings.
 */

if (!defined('ABSPATH')) {
    exit;
}

if (!class_exists('OsPlusGiftCardsModule')):

    /**
     * Gift Cards Module Class
     */
    class OsPlusGiftCardsModule extends OsPlusModuleBase
    {

        /**
         * Module name
         */
        protected static $module_name = 'gift-cards';

        /**
         * Module version
         */
        protected static $module_version = '1.1.3';

        /**
         * Schema version of the gift card tables (bump when register_database_tables changes).
         */
        const DB_VERSION = '2';

        /**
         * Initialize the module
         */
        public static function init()
        {
            // Define constants for database tables
            self::define_constants();

            // Load models first (they define status constants)
            self::load_models();

            // Register the table definitions BEFORE we try to install them.
            add_filter('latepoint_addons_sqls', array(__CLASS__, 'register_database_tables'));

            // Create / upgrade the tables only when the stored schema version differs.
            self::maybe_create_database_tables();

            // Enqueue admin assets
            add_action('latepoint_plus_enqueue_admin_assets', array(__CLASS__, 'enqueue_admin_assets'));

            // Enqueue frontend assets
            add_action('latepoint_wp_enqueue_scripts', array(__CLASS__, 'enqueue_frontend_assets'));

            // Initialize feature helper hooks
            if (class_exists('OsGiftCardsFeatureHelper')) {
                OsGiftCardsFeatureHelper::init_hooks();
            }

            // Housekeeping: expire old cards and release checkout reservations that never became orders.
            add_action('latepoint_plus_gift_cards_maintenance', array(__CLASS__, 'run_maintenance'));
            if (!wp_next_scheduled('latepoint_plus_gift_cards_maintenance')) {
                wp_schedule_event(time() + 300, 'hourly', 'latepoint_plus_gift_cards_maintenance');
            }

            // Register AJAX interception early for coupon route
            add_action('wp_ajax_latepoint_route_call', array(__CLASS__, 'intercept_coupon_route'), 1);
            add_action('wp_ajax_nopriv_latepoint_route_call', array(__CLASS__, 'intercept_coupon_route'), 1);
        }

        /**
         * Check if database tables exist and create them if not
         */
        private static function maybe_create_database_tables()
        {
            // Only look at the database when the stored schema version differs from this
            // build, instead of running SHOW TABLES on every request.
            if (get_option('latepoint_plus_gift_cards_db_version') === self::DB_VERSION) {
                return;
            }

            if (class_exists('OsDatabaseHelper')) {
                OsDatabaseHelper::install_database_for_addons();
                update_option('latepoint_plus_gift_cards_db_version', self::DB_VERSION, false);
            }
        }

        /**
         * Define module constants
         */
        private static function define_constants()
        {
            global $wpdb;

            if (!defined('LATEPOINT_TABLE_GIFT_CARDS')) {
                define('LATEPOINT_TABLE_GIFT_CARDS', $wpdb->prefix . 'latepoint_gift_cards');
            }
            if (!defined('LATEPOINT_TABLE_GIFT_CARD_TRANSACTIONS')) {
                define('LATEPOINT_TABLE_GIFT_CARD_TRANSACTIONS', $wpdb->prefix . 'latepoint_gift_card_transactions');
            }
        }

        /**
         * Load model files
         */
        private static function load_models()
        {
            $models_path = self::get_module_path('models/');

            if (file_exists($models_path . 'gift_card_model.php')) {
                require_once $models_path . 'gift_card_model.php';
            }
            if (file_exists($models_path . 'gift_card_transaction_model.php')) {
                require_once $models_path . 'gift_card_transaction_model.php';
            }
        }

        /**
         * Enqueue admin scripts and styles
         */
        public static function enqueue_admin_assets()
        {
            wp_enqueue_style(
                'latepoint-plus-gift-cards-admin',
                LATEPOINT_PLUS_PLUGIN_URL . 'assets/gift-cards/css/gift-cards-admin.css',
                array(),
                self::$module_version
            );

            wp_enqueue_script(
                'latepoint-plus-gift-cards-admin',
                LATEPOINT_PLUS_PLUGIN_URL . 'assets/gift-cards/js/gift-cards-admin.js',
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
            wp_enqueue_style(
                'latepoint-plus-gift-cards-front',
                LATEPOINT_PLUS_PLUGIN_URL . 'public/gift-cards/css/gift-cards-front.css',
                array(),
                self::$module_version
            );

            wp_enqueue_script(
                'latepoint-plus-gift-cards-front',
                LATEPOINT_PLUS_PLUGIN_URL . 'public/gift-cards/js/gift-cards-front.js',
                array('jquery'),
                self::$module_version,
                true
            );
        }

        /**
         * Hourly housekeeping.
         */
        public static function run_maintenance()
        {
            if (!class_exists('OsGiftCardModel')) {
                self::load_models();
            }
            if (!class_exists('OsGiftCardsHelper')) {
                require_once self::get_module_path('helpers/gift_cards_helper.php');
            }
            OsGiftCardsHelper::expire_old_cards();
            OsGiftCardsHelper::release_orphaned_reservations();
        }

        /**
         * Resolve the cart UUID for the current request: the LatePoint cart cookie first
         * (it cannot be spoofed to point at someone else's cart without knowing their
         * cookie), then explicit params.
         *
         * @param array $params Parsed request params.
         * @return string
         */
        private static function resolve_cart_uuid($params)
        {
            $cart_uuid = '';
            if (class_exists('OsCartsHelper') && method_exists('OsCartsHelper', 'get_cart_uuid')) {
                $cart_uuid = OsCartsHelper::get_cart_uuid() ?: '';
            } elseif (defined('LATEPOINT_CART_COOKIE') && isset($_COOKIE[LATEPOINT_CART_COOKIE])) {
                $cart_uuid = sanitize_text_field(wp_unslash($_COOKIE[LATEPOINT_CART_COOKIE]));
            }

            // Fallback (courses checkout sends it differently).
            if (empty($cart_uuid)) {
                if (isset($params['cart']) && is_array($params['cart']) && isset($params['cart']['uuid'])) {
                    $cart_uuid = sanitize_text_field($params['cart']['uuid']);
                } elseif (isset($params['cart_uuid'])) {
                    $cart_uuid = sanitize_text_field($params['cart_uuid']);
                }
            }

            return OsGiftCardsHelper::clean_cart_uuid($cart_uuid);
        }

        /**
         * Does an ordinary LatePoint coupon with this code exist?
         */
        private static function coupon_code_exists($code)
        {
            if (!class_exists('OsCouponModel')) {
                return false;
            }
            $coupon = new OsCouponModel();
            $found = $coupon->where(array('code' => $code))->set_limit(1)->get_results_as_models();
            return !empty($found) && !empty($found->id);
        }

        /**
         * Intercept coupon route to check for gift cards first
         */
        public static function intercept_coupon_route()
        {
            $route_name = isset($_REQUEST['route_name']) ? sanitize_text_field(wp_unslash($_REQUEST['route_name'])) : '';

            if ($route_name !== 'coupons__apply') {
                return;
            }

            // Make sure models/helpers are loaded
            if (!class_exists('OsGiftCardModel')) {
                self::load_models();
            }
            if (!class_exists('OsGiftCardsHelper')) {
                require_once self::get_module_path('helpers/gift_cards_helper.php');
            }

            // Get the coupon code from params
            $params_raw = isset($_REQUEST['params']) ? wp_unslash($_REQUEST['params']) : '';
            $params = array();

            if (is_string($params_raw) && !empty($params_raw)) {
                parse_str($params_raw, $params);
            } elseif (is_array($params_raw)) {
                $params = $params_raw;
            }

            $coupon_code = '';

            if (isset($params['coupon_code'])) {
                $coupon_code = sanitize_text_field($params['coupon_code']);
            } elseif (isset($_REQUEST['coupon_code'])) {
                $coupon_code = sanitize_text_field(wp_unslash($_REQUEST['coupon_code']));
            }

            if (empty($coupon_code)) {
                return;
            }

            $coupon_code = strtoupper(trim($coupon_code));

            $status_error = defined('LATEPOINT_STATUS_ERROR') ? LATEPOINT_STATUS_ERROR : 'error';
            $status_success = defined('LATEPOINT_STATUS_SUCCESS') ? LATEPOINT_STATUS_SUCCESS : 'success';

            // Anything shaped like one of our codes is subject to the guess limiter.
            $looks_like_gift_card = OsGiftCardsHelper::looks_like_gift_card_code($coupon_code);
            if ($looks_like_gift_card && OsGiftCardsHelper::throttle_blocked('apply')) {
                wp_send_json(array(
                    'status' => $status_error,
                    'message' => OsGiftCardsHelper::throttle_message(),
                ));
                exit;
            }

            // Check if it's a gift card code
            $result = OsGiftCardsHelper::is_gift_card_code($coupon_code);

            if (!$result['is_gift_card']) {
                // Count a miss against the limiter only when the code is not an ordinary
                // coupon either (so shoppers using real coupons that happen to look like
                // gift card codes are never throttled). The coupon system then gives its
                // own "not found" answer.
                if ($looks_like_gift_card && !self::coupon_code_exists($coupon_code)) {
                    OsGiftCardsHelper::throttle_hit('apply');
                }
                return;
            }

            $validation = OsGiftCardsHelper::validate_gift_card_for_use($coupon_code);

            if (!$validation['is_valid']) {
                OsGiftCardsHelper::throttle_hit('apply');
                wp_send_json(array(
                    'status' => $status_error,
                    'message' => $validation['message'],
                ));
                exit;
            }

            $gift_card = $validation['gift_card'];

            $cart_uuid = self::resolve_cart_uuid($params);
            if (!empty($cart_uuid)) {
                OsGiftCardsHelper::apply_gift_card_to_cart($gift_card, $cart_uuid);
            }

            wp_send_json(array(
                'status' => $status_success,
                'is_gift_card' => true,
                'message' => sprintf(
                    __('Gift card applied! Available balance: %s', 'latepoint-plus'),
                    $gift_card->get_formatted_balance()
                ),
                'gift_card_code' => esc_html($gift_card->code),
                'gift_card_balance_formatted' => esc_html($gift_card->get_formatted_balance()),
                'gift_card_credit_formatted' => class_exists('OsMoneyHelper')
                    ? esc_html(OsMoneyHelper::format_price($gift_card->current_balance, true, false))
                    : esc_html(number_format((float) $gift_card->current_balance, 2)),
            ));
            exit;
        }

        /**
         * Register database tables
         *
         * @param array $sqls Array of SQL statements.
         * @return array
         */
        public static function register_database_tables($sqls)
        {
            global $wpdb;
            $charset_collate = $wpdb->get_charset_collate();

            // Gift Cards table
            $sqls[] = "CREATE TABLE " . LATEPOINT_TABLE_GIFT_CARDS . " (
                id mediumint(9) NOT NULL AUTO_INCREMENT,
                code varchar(50) NOT NULL,
                name varchar(110),
                initial_balance decimal(20,4) NOT NULL,
                current_balance decimal(20,4) NOT NULL,
                status varchar(20) NOT NULL DEFAULT 'active',
                customer_id mediumint(9) DEFAULT NULL,
                expires_at date DEFAULT NULL,
                notes text,
                created_at datetime,
                updated_at datetime,
                PRIMARY KEY  (id),
                UNIQUE KEY code_index (code),
                KEY customer_id_index (customer_id),
                KEY status_index (status)
            ) $charset_collate;";

            // Gift Card Transactions table
            $sqls[] = "CREATE TABLE " . LATEPOINT_TABLE_GIFT_CARD_TRANSACTIONS . " (
                id mediumint(9) NOT NULL AUTO_INCREMENT,
                gift_card_id mediumint(9) NOT NULL,
                order_id mediumint(9) DEFAULT NULL,
                customer_id mediumint(9) DEFAULT NULL,
                amount decimal(20,4) NOT NULL,
                balance_before decimal(20,4) NOT NULL,
                balance_after decimal(20,4) NOT NULL,
                transaction_type varchar(20) NOT NULL,
                reference varchar(80) DEFAULT NULL,
                notes text,
                created_at datetime,
                PRIMARY KEY  (id),
                KEY gift_card_id_index (gift_card_id),
                KEY order_id_index (order_id),
                KEY reference_index (reference)
            ) $charset_collate;";

            return $sqls;
        }

        /**
         * Get the views folder path
         */
        public static function get_views_path()
        {
            return self::get_module_path('views/gift_cards/');
        }
    }

endif;
