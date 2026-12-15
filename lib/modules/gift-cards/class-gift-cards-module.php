<?php
/**
 * Gift Cards Module
 *
 * Reusable gift card credit that customers can spend across several bookings, plus
 * selling gift cards online (offers, a shop shortcode, buyer pages and printable
 * digital cards).
 *
 * A gift card is treated as a payment (store credit), not as a discount: the order
 * total stays the same, the amount sent to the payment processor is reduced, and the
 * card is recorded as a LatePoint transaction.
 */

if (!defined('ABSPATH')) {
    exit;
}

if (!class_exists('OsPlusGiftCardsModule')):

    class OsPlusGiftCardsModule extends OsPlusModuleBase
    {

        /**
         * Module name
         */
        protected static $module_name = 'gift-cards';

        /**
         * Module version
         */
        protected static $module_version = '1.2.0';

        /**
         * Schema version of the gift card tables (bump when register_database_tables changes).
         * Existing sites that only had the cards and transactions tables get the offers and
         * purchases tables when this differs from the stored value.
         */
        const DB_VERSION = '6';

        /**
         * Initialize the module
         */
        public static function init()
        {
            // The standalone "LatePoint Gift Cards" plugin defines the same classes. Running both
            // would be a fatal error, so the module stands down and says why.
            if (LatePointPlus::standalone_gift_cards_active()) {
                add_action('admin_notices', array(__CLASS__, 'standalone_active_notice'));
                return;
            }

            // Constants for the database tables and the module folder
            self::define_constants();

            // Load models first (they define status constants)
            self::load_models();

            // Register the table definitions BEFORE we try to install them.
            add_filter('latepoint_addons_sqls', array(__CLASS__, 'register_database_tables'));

            // Create / upgrade the tables only when the stored schema version differs.
            self::maybe_create_database_tables();

            // Admin assets (LatePoint+ admin hook; the feature helper also hooks LatePoint's own).
            add_action('latepoint_plus_enqueue_admin_assets', array('OsGiftCardsFeatureHelper', 'enqueue_admin_assets'));

            // Let managers and agents with the right transaction permissions open Gift Cards
            add_filter('latepoint_capabilities_for_controllers', array(__CLASS__, 'register_capabilities'));

            // Checkout, admin menu, refunds, selling
            if (class_exists('OsGiftCardsFeatureHelper')) {
                OsGiftCardsFeatureHelper::init_hooks();
            }
            if (class_exists('OsGiftCardSalesHelper')) {
                OsGiftCardSalesHelper::init_hooks();
            }
            if (class_exists('OsStoreCreditHelper')) {
                OsStoreCreditHelper::init_hooks();
            }

            // Housekeeping: mark expired cards and finish gift card sales whose payment
            // notification was missed.
            add_action('latepoint_plus_gift_cards_maintenance', array(__CLASS__, 'run_maintenance'));
            if (!wp_next_scheduled('latepoint_plus_gift_cards_maintenance')) {
                wp_schedule_event(time() + 300, 'hourly', 'latepoint_plus_gift_cards_maintenance');
            }

            // Let LatePoint's coupon box accept gift card codes too.
            add_action('wp_ajax_latepoint_route_call', array(__CLASS__, 'intercept_coupon_route'), 1);
            add_action('wp_ajax_nopriv_latepoint_route_call', array(__CLASS__, 'intercept_coupon_route'), 1);
        }

        /**
         * Notice shown when the standalone plugin is also active.
         */
        public static function standalone_active_notice()
        {
            if (!current_user_can('activate_plugins')) {
                return;
            }
            echo '<div class="notice notice-warning"><p>' . wp_kses_post(
                __('<strong>LatePoint+</strong> now includes gift cards, but the separate <strong>LatePoint Gift Cards</strong> plugin is still active. Deactivate the separate plugin (your gift cards and sales are kept) so the LatePoint+ Gift Cards module can run.', 'latepoint-plus')
            ) . '</p></div>';
        }

        /**
         * Create or upgrade the tables when the stored schema version differs from this build.
         */
        private static function maybe_create_database_tables()
        {
            if (get_option('latepoint_plus_gift_cards_db_version') === self::DB_VERSION) {
                return;
            }

            require_once ABSPATH . 'wp-admin/includes/upgrade.php';
            foreach (self::register_database_tables(array()) as $sql) {
                dbDelta($sql);
            }
            update_option('latepoint_plus_gift_cards_db_version', self::DB_VERSION, false);
        }

        /**
         * Define module constants
         */
        private static function define_constants()
        {
            global $wpdb;

            $constants = array(
                'LATEPOINT_TABLE_GIFT_CARDS' => $wpdb->prefix . 'latepoint_gift_cards',
                'LATEPOINT_TABLE_GIFT_CARD_TRANSACTIONS' => $wpdb->prefix . 'latepoint_gift_card_transactions',
                'LATEPOINT_TABLE_GIFT_CARD_OFFERS' => $wpdb->prefix . 'latepoint_gift_card_offers',
                'LATEPOINT_TABLE_GIFT_CARD_PURCHASES' => $wpdb->prefix . 'latepoint_gift_card_purchases',
                'LATEPOINT_GIFT_CARDS_MODULE_PATH' => LATEPOINT_PLUS_PLUGIN_PATH . 'lib/modules/gift-cards/',
            );
            foreach ($constants as $name => $value) {
                if (!defined($name)) {
                    define($name, $value);
                }
            }
        }

        /**
         * Load model files
         */
        private static function load_models()
        {
            self::define_constants();
            foreach (array('gift_card_model', 'gift_card_transaction_model', 'gift_card_offer_model', 'gift_card_purchase_model') as $model) {
                $file = LATEPOINT_GIFT_CARDS_MODULE_PATH . 'models/' . $model . '.php';
                if (file_exists($file)) {
                    require_once $file;
                }
            }
        }

        /**
         * Hourly housekeeping.
         */
        public static function register_capabilities($capabilities)
        {
            // Gift cards are money held for a customer, so they follow the transaction permissions.
            $rules = array(
                'default'    => array('transaction__edit'),
                'per_action' => array(
                    'index'        => array('transaction__view'),
                    'transactions' => array('transaction__view'),
                    'export_csv'   => array('transaction__view'),
                    'destroy'      => array('transaction__delete'),
                ),
            );
            $capabilities['OsGiftCardsController'] = $rules;
            $capabilities['OsGiftCardOffersController'] = $rules;
            return $capabilities;
        }

        public static function run_maintenance()
        {
            self::load_models();
            foreach (array('gift_cards_helper', 'gift_card_sales_helper', 'store_credit_helper') as $helper) {
                require_once LATEPOINT_GIFT_CARDS_MODULE_PATH . 'helpers/' . $helper . '.php';
            }
            OsGiftCardsHelper::expire_old_cards();
            OsGiftCardSalesHelper::recover_sales();
            OsGiftCardSalesHelper::deliver_scheduled();
            OsGiftCardSalesHelper::send_expiry_reminders();
        }

        /**
         * If a gift card code is typed into the coupon box, apply it as a gift card.
         */
        public static function intercept_coupon_route()
        {
            // phpcs:disable WordPress.Security.NonceVerification.Recommended
            $route_name = isset($_REQUEST['route_name']) ? sanitize_text_field(wp_unslash($_REQUEST['route_name'])) : '';
            if ('coupons__apply' !== $route_name) {
                return;
            }

            self::load_models();
            if (!class_exists('OsGiftCardsHelper')) {
                require_once LATEPOINT_GIFT_CARDS_MODULE_PATH . 'helpers/gift_cards_helper.php';
            }

            $params = array();
            $raw = isset($_REQUEST['params']) ? wp_unslash($_REQUEST['params']) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
            if (is_string($raw)) {
                parse_str($raw, $params);
            } else {
                $params = (array) $raw;
            }
            // phpcs:enable

            $code = isset($params['coupon_code']) && is_scalar($params['coupon_code']) ? strtoupper(sanitize_text_field($params['coupon_code'])) : '';
            if ('' === $code || !OsGiftCardsHelper::find_by_code($code)) {
                return; // Not a gift card: LatePoint's coupon handling carries on.
            }

            $result = OsGiftCardsHelper::apply_code_to_current_cart($code);
            wp_send_json(
                array(
                    'status' => $result['is_valid'] ? 'success' : 'error',
                    'message' => $result['message'],
                )
            );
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
            self::define_constants();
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
                kind varchar(10) NOT NULL DEFAULT 'gift',
                service_ids varchar(255) NOT NULL DEFAULT '',
                reminded_at datetime DEFAULT NULL,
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
                notes text,
                created_at datetime,
                PRIMARY KEY  (id),
                KEY gift_card_id_index (gift_card_id),
                KEY order_id_index (order_id)
            ) $charset_collate;";

            // Gift cards that can be bought online
            $sqls[] = "CREATE TABLE " . LATEPOINT_TABLE_GIFT_CARD_OFFERS . " (
                id mediumint(9) NOT NULL AUTO_INCREMENT,
                token varchar(40) NOT NULL,
                name varchar(110) NOT NULL,
                price decimal(20,4) NOT NULL,
                value decimal(20,4) NOT NULL,
                valid_days int(11) NOT NULL DEFAULT 0,
                custom_amount tinyint(1) NOT NULL DEFAULT 0,
                min_amount decimal(20,4) NOT NULL DEFAULT 0,
                max_amount decimal(20,4) NOT NULL DEFAULT 0,
                amount_presets varchar(120) NOT NULL DEFAULT '',
                bonus_percent decimal(7,2) NOT NULL DEFAULT 0,
                service_ids varchar(255) NOT NULL DEFAULT '',
                status varchar(20) NOT NULL DEFAULT 'active',
                created_at datetime,
                updated_at datetime,
                PRIMARY KEY  (id),
                UNIQUE KEY token_index (token)
            ) $charset_collate;";

            // One row per online sale
            $sqls[] = "CREATE TABLE " . LATEPOINT_TABLE_GIFT_CARD_PURCHASES . " (
                id mediumint(9) NOT NULL AUTO_INCREMENT,
                offer_id mediumint(9) NOT NULL,
                order_id mediumint(9) NOT NULL,
                invoice_id mediumint(9) NOT NULL,
                offer_name varchar(110),
                buyer_name varchar(190),
                buyer_email varchar(190),
                recipient_name varchar(190),
                recipient_email varchar(190),
                message text,
                deliver_on date DEFAULT NULL,
                delivered_at datetime DEFAULT NULL,
                view_token varchar(40),
                price decimal(20,4) NOT NULL,
                value decimal(20,4) NOT NULL,
                valid_days int(11) NOT NULL DEFAULT 0,
                service_ids varchar(255) NOT NULL DEFAULT '',
                gift_card_id mediumint(9) DEFAULT NULL,
                status varchar(20) NOT NULL DEFAULT 'pending',
                created_at datetime,
                updated_at datetime,
                PRIMARY KEY  (id),
                KEY order_id_index (order_id),
                KEY invoice_id_index (invoice_id),
                KEY view_token_index (view_token)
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
