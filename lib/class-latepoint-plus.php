<?php
/**
 * LatePoint+ Main Class
 * 
 * Coordinates all modules and integrates with LatePoint core
 */

if (!defined('ABSPATH')) {
    exit; // Exit if accessed directly.
}

if (!class_exists('LatePointPlus')):

    /**
     * Main LatePoint+ Class
     */
    class LatePointPlus
    {

        /**
         * Plugin version
         */
        public $version = '1.2.0';
        public $db_version = '1.2.0';
        public $addon_name = 'latepoint-plus';

        /**
         * Constructor
         */
        public function __construct()
        {
            // Load module base class immediately - must be loaded before modules
            require_once LATEPOINT_PLUS_PLUGIN_PATH . 'lib/modules/class-module-base.php';

            // Call includes directly - the latepoint_includes hook has already fired by the time we load
            $this->includes();

            // Register hooks
            $this->init_hooks();
        }

        /**
         * Initialize hooks
         */
        public function init_hooks()
        {
            // Hook into the latepoint initialization action and initialize this addon
            add_action('latepoint_init', array($this, 'latepoint_init'));

            // Register this addon with LatePoint
            add_filter('latepoint_installed_addons', array($this, 'register_addon'));

            // Load admin scripts and styles
            add_action('latepoint_admin_enqueue_scripts', array($this, 'load_admin_scripts_and_styles'));

            // Initialize WordPress
            add_action('init', array($this, 'init'), 0);

            // Handle addon deactivation
            add_action('latepoint_on_addon_deactivate', array($this, 'on_addon_deactivate'), 10, 2);

            // BULK SERVICES: Register hook directly here (like original plugin does)
            // This hook needs to be registered early, not waiting for latepoint_init_hooks
            add_action('latepoint_order_quick_edit_form_content_after', array($this, 'add_bulk_services_to_order_form'));
        }

        /**
         * Initialize when LatePoint is ready
         * This is called by the latepoint_init hook
         */
        public function latepoint_init()
        {
            // Initialize the addon with LatePoint's router system
            // This is CRITICAL for LatePoint to recognize and route to our addon
            LatePoint\Cerber\Router::init_addon();
        }

        /**
         * Add bulk services interface to order form
         * This is called by the latepoint_order_quick_edit_form_content_after hook
         */
        public function add_bulk_services_to_order_form($order)
        {
            // Delegate to the Bulk Services module class if not already loaded
            if (!class_exists('OsPlusBulkServicesModule')) {
                require_once LATEPOINT_PLUS_PLUGIN_PATH . 'lib/modules/bulk-services/class-bulk-services-module.php';
            }

            // Call the module's method to add the interface
            OsPlusBulkServicesModule::add_bulk_services_to_order_form($order);
        }

        /**
         * Load required files
         */
        public function includes()
        {
            // Load all module helpers
            $this->load_module_helpers();

            // Load all module controllers
            $this->load_module_controllers();

            // Load module classes so they're available when needed
            $this->load_module_classes();
        }

        /**
         * Get list of available modules
         */
        public function get_available_modules()
        {
            return array(
                'bulk-services' => array(
                    'name' => __('Bulk Services', 'latepoint-plus'),
                    'path' => 'bulk-services',
                    'class' => 'OsPlusBulkServicesModule',
                    'description' => __('Add multiple services to an order at once.', 'latepoint-plus'),
                    'icon' => 'latepoint-icon latepoint-icon-layers',
                    'image_url' => LATEPOINT_PLUS_PLUGIN_URL . 'assets/images/modules/bulk-services.png',
                    'version' => '1.0.0'
                ),
                'quick-status' => array(
                    'name' => __('Quick Status', 'latepoint-plus'),
                    'path' => 'quick-status',
                    'class' => 'OsPlusQuickStatusModule',
                    'description' => __('Quickly change booking statuses from the dashboard.', 'latepoint-plus'),
                    'icon' => 'latepoint-icon latepoint-icon-zap',
                    'image_url' => LATEPOINT_PLUS_PLUGIN_URL . 'assets/images/modules/quick-status.png',
                    'version' => '1.0.0'
                ),
                'quick-button' => array(
                    'name' => __('Quick Button', 'latepoint-plus'),
                    'path' => 'quick-button',
                    'class' => 'OsPlusQuickButtonModule',
                    'description' => __('Add a quick action button to the admin header.', 'latepoint-plus'),
                    'icon' => 'latepoint-icon latepoint-icon-plus-circle',
                    'image_url' => LATEPOINT_PLUS_PLUGIN_URL . 'assets/images/modules/quick-button.png',
                    'version' => '1.0.0'
                ),
                'courses' => array(
                    'name' => __('Courses', 'latepoint-plus'),
                    'path' => 'courses',
                    'class' => 'OsPlusCoursesModule',
                    'description' => __('Create courses and block bookings with specific session dates, holiday awareness, and enrolment management.', 'latepoint-plus'),
                    'icon' => 'latepoint-icon latepoint-icon-calendar',
                    'image_url' => LATEPOINT_PLUS_PLUGIN_URL . 'assets/images/modules/courses.png',
                    'version' => '1.1.2',
                    'requires' => 'Pro Features'
                ),
                'dynamic-pricing' => array(
                    'name' => __('Dynamic Pricing', 'latepoint-plus'),
                    'path' => 'dynamic-pricing',
                    'class' => 'OsPlusDynamicPricingModule',
                    'description' => __('Create pricing rules based on date, time, service, and other conditions.', 'latepoint-plus'),
                    'icon' => 'latepoint-icon latepoint-icon-trending-up',
                    'image_url' => LATEPOINT_PLUS_PLUGIN_URL . 'assets/images/modules/dynamic-pricing.png',
                    'version' => '1.1.3',
                    'requires' => 'Pro Features'
                ),
                'gift-cards' => array(
                    'name' => __('Gift Cards', 'latepoint-plus'),
                    'path' => 'gift-cards',
                    'class' => 'OsPlusGiftCardsModule',
                    'description' => __('Gift cards customers can spend across several bookings, and sell online with a shop page, payment, email delivery and a printable digital card.', 'latepoint-plus'),
                    'icon' => 'latepoint-icon latepoint-icon-tag',
                    'image_url' => LATEPOINT_PLUS_PLUGIN_URL . 'assets/images/modules/gift-cards.png',
                    'version' => '1.2.0'
                ),
                'airwallex' => array(
                    'name' => __('Airwallex Payments', 'latepoint-plus'),
                    'path' => 'airwallex',
                    'class' => 'OsPlusAirwallexModule',
                    'description' => __('Accept payments via Airwallex - global payment processing with competitive rates.', 'latepoint-plus'),
                    'icon' => 'latepoint-icon latepoint-icon-credit-card',
                    'image_url' => LATEPOINT_PLUS_PLUGIN_URL . 'assets/images/modules/airwallex.png',
                    'version' => '1.1.2',
                    'beta' => true
                ),
                'email-templates' => array(
                    'name' => __('Email Templates', 'latepoint-plus'),
                    'path' => 'email-templates',
                    'class' => 'OsPlusEmailTemplatesModule',
                    'description' => __('Email variables for every date of an event, more agent variables, agent and organizer templates, per-date event reminders, an agent daily digest, and a Location / Organizer switch on the event form.', 'latepoint-plus'),
                    'icon' => 'latepoint-icon latepoint-icon-mail',
                    'version' => '1.2.0',
                    'on_by_default' => true
                ),
                'reschedule-limit' => array(
                    'name' => __('Reschedule Limit', 'latepoint-plus'),
                    'path' => 'reschedule-limit',
                    'class' => 'OsPlusRescheduleLimitModule',
                    'description' => __('Set how many times a customer can reschedule one booking. After that they can only cancel.', 'latepoint-plus'),
                    'icon' => 'latepoint-icon latepoint-icon-rotate-cw',
                    'version' => '1.2.0',
                    'on_by_default' => true,
                    'requires' => 'Pro Features'
                ),
                'uiupdates' => array(
                    'name' => __('UI Updates', 'latepoint-plus'),
                    'path' => 'uiupdates',
                    'class' => 'OsPlusUiUpdatesModule',
                    'description' => __('UI enhancements and improvements for LatePoint admin interface.', 'latepoint-plus'),
                    'icon' => 'latepoint-icon latepoint-icon-layout',
                    'version' => '1.0.0',
                    'always_on' => true
                ),
            );
        }

        /**
         * Check if the LatePoint Pro Features addon is installed and active.
         *
         * @return bool
         */
        public function is_pro_features_active()
        {
            // Pro Features registers OsBundlesController and defines LATEPOINT_ADDON_PRO_VIEWS_ABSPATH
            return class_exists('OsBundlesController') || defined('LATEPOINT_ADDON_PRO_VIEWS_ABSPATH');
        }

        /**
         * Check if a module is active
         */
        public function is_module_active($module_id)
        {
            // Get module definition to check for special flags
            $modules = $this->get_available_modules();

            // If module doesn't exist in our list, it's not active
            if (!isset($modules[$module_id])) {
                return false;
            }

            $module = $modules[$module_id];

            // Modules marked as "disabled" are never active
            if (!empty($module['disabled'])) {
                return false;
            }

            // The separate "LatePoint Gift Cards" plugin defines the same classes and tables.
            // While it is active the module stays off so the two cannot collide; deactivate
            // the separate plugin and the module takes over with all data intact.
            if ($module_id === 'gift-cards' && self::standalone_gift_cards_active()) {
                return false;
            }

            // Modules that require Pro Features cannot be active if Pro Features is not installed
            if (!empty($module['requires']) && $module['requires'] === 'Pro Features' && !$this->is_pro_features_active()) {
                return false;
            }

            // Beta modules require the global beta toggle to be enabled
            if (!empty($module['beta'])) {
                $beta_enabled = get_option('latepoint_plus_beta_enabled', false);
                if (!$beta_enabled) {
                    return false;
                }
            }

            // Modules marked as "always_on" are always active
            if (!empty($module['always_on'])) {
                return true;
            }

            $active_modules = get_option('latepoint_plus_active_modules', false);

            // If the option was never saved, stable modules are on by default (existing
            // installs keep working). Beta modules are never on by default: they must be
            // switched on explicitly, in addition to the beta toggle.
            if ($active_modules === false || !is_array($active_modules)) {
                return empty($module['beta']);
            }

            // A module added after the admin last saved the list is on unless the module says otherwise.
            if (!array_key_exists($module_id, $active_modules) && !empty($module['on_by_default'])) {
                return true;
            }

            return !empty($active_modules[$module_id]);
        }

        /**
         * Is the separate LatePoint Gift Cards plugin active?
         *
         * @return bool
         */
        public static function standalone_gift_cards_active()
        {
            if (class_exists('LatePointGiftCards', false) || defined('LATEPOINT_GIFT_CARDS_PLUGIN_FILE')) {
                return true;
            }
            $file = 'latepoint-gift-cards/latepoint-gift-cards.php';
            if (in_array($file, (array) get_option('active_plugins', array()), true)) {
                return true;
            }
            return is_multisite() && isset(get_site_option('active_sitewide_plugins', array())[$file]);
        }

        /**
         * Load module helpers
         */
        private function load_module_helpers()
        {
            $modules = $this->get_available_modules();
            foreach ($modules as $id => $module) {
                if ($this->is_module_active($id)) {
                    // Load main helper
                    $helper_path = LATEPOINT_PLUS_PLUGIN_PATH . 'lib/modules/' . $module['path'] . '/helpers/class-' . $module['path'] . '-helper.php';
                    if (file_exists($helper_path)) {
                        require_once $helper_path;
                    }

                    if ($id === 'dynamic-pricing') {
                        require_once LATEPOINT_PLUS_PLUGIN_PATH . 'lib/modules/dynamic-pricing/helpers/class-dynamic-pricing-rules-helper.php';
                        require_once LATEPOINT_PLUS_PLUGIN_PATH . 'lib/modules/dynamic-pricing/helpers/class-dynamic-pricing-money-helper.php';
                        require_once LATEPOINT_PLUS_PLUGIN_PATH . 'lib/modules/dynamic-pricing/helpers/class-dynamic-pricing-booking-helper.php';
                        require_once LATEPOINT_PLUS_PLUGIN_PATH . 'lib/modules/dynamic-pricing/helpers/class-dynamic-pricing-preview-helper.php';
                    }

                    if ($id === 'gift-cards') {
                        require_once LATEPOINT_PLUS_PLUGIN_PATH . 'lib/modules/gift-cards/helpers/gift_cards_helper.php';
                        require_once LATEPOINT_PLUS_PLUGIN_PATH . 'lib/modules/gift-cards/helpers/gift_cards_feature_helper.php';
                        require_once LATEPOINT_PLUS_PLUGIN_PATH . 'lib/modules/gift-cards/helpers/gift_card_sales_helper.php';
                        require_once LATEPOINT_PLUS_PLUGIN_PATH . 'lib/modules/gift-cards/helpers/store_credit_helper.php';
                    }
                    if ($id === 'airwallex') {
                        require_once LATEPOINT_PLUS_PLUGIN_PATH . 'lib/modules/airwallex/helpers/airwallex_api_helper.php';
                        require_once LATEPOINT_PLUS_PLUGIN_PATH . 'lib/modules/airwallex/helpers/airwallex_payment_helper.php';
                    }
                }
            }
        }

        /**
         * Load module controllers
         */
        private function load_module_controllers()
        {
            // Always load Addons Manager controller
            if (file_exists(LATEPOINT_PLUS_PLUGIN_PATH . 'lib/modules/addons-manager/controllers/class-addons-manager-controller.php')) {
                require_once LATEPOINT_PLUS_PLUGIN_PATH . 'lib/modules/addons-manager/controllers/class-addons-manager-controller.php';
            }

            $modules = $this->get_available_modules();
            foreach ($modules as $id => $module) {
                if ($this->is_module_active($id)) {
                    // Standard controller
                    $controller_path = LATEPOINT_PLUS_PLUGIN_PATH . 'lib/modules/' . $module['path'] . '/controllers/class-' . $module['path'] . '-controller.php';
                    if (file_exists($controller_path)) {
                        require_once $controller_path;
                    }


                    if ($id === 'gift-cards') {
                        if (file_exists(LATEPOINT_PLUS_PLUGIN_PATH . 'lib/modules/gift-cards/controllers/gift_cards_controller.php')) {
                            require_once LATEPOINT_PLUS_PLUGIN_PATH . 'lib/modules/gift-cards/controllers/gift_cards_controller.php';
                        }
                        if (file_exists(LATEPOINT_PLUS_PLUGIN_PATH . 'lib/modules/gift-cards/controllers/gift_card_offers_controller.php')) {
                            require_once LATEPOINT_PLUS_PLUGIN_PATH . 'lib/modules/gift-cards/controllers/gift_card_offers_controller.php';
                        }
                    }
                }
            }
        }

        /**
         * Load module classes
         */
        private function load_module_classes()
        {
            // Always load Addons Manager module
            if (file_exists(LATEPOINT_PLUS_PLUGIN_PATH . 'lib/modules/addons-manager/class-addons-manager-module.php')) {
                require_once LATEPOINT_PLUS_PLUGIN_PATH . 'lib/modules/addons-manager/class-addons-manager-module.php';
                if (class_exists('OsPlusAddonsManagerModule')) {
                    OsPlusAddonsManagerModule::init();
                }
            }

            $modules = $this->get_available_modules();
            foreach ($modules as $id => $module) {
                if ($this->is_module_active($id)) {
                    $class_path = LATEPOINT_PLUS_PLUGIN_PATH . 'lib/modules/' . $module['path'] . '/class-' . $module['path'] . '-module.php';
                    if (file_exists($class_path)) {
                        require_once $class_path;
                        if (class_exists($module['class'])) {
                            $module['class']::init();
                        }
                    }
                }
            }
        }

        /**
         * Init when WordPress initializes
         */
        public function init()
        {
            // Set up localization
            $this->load_plugin_textdomain();
        }

        /**
         * Load plugin text domain for translations
         */
        public function load_plugin_textdomain()
        {
            load_plugin_textdomain(
                'latepoint-plus',
                false,
                dirname(plugin_basename(LATEPOINT_PLUS_PLUGIN_FILE)) . '/languages'
            );
        }

        /**
         * Register addon with LatePoint
         */
        public function register_addon($installed_addons)
        {
            $installed_addons[] = array(
                'name' => $this->addon_name,
                'db_version' => $this->db_version,
                'version' => $this->version
            );

            return $installed_addons;
        }

        /**
         * Load admin scripts and styles
         */
        public function load_admin_scripts_and_styles()
        {
            // Each module will enqueue its own assets
            do_action('latepoint_plus_enqueue_admin_assets');
        }

        /**
         * Handle addon deactivation cleanup
         */
        public function on_addon_deactivate($addon_name, $addon_version)
        {
            if ($addon_name !== $this->addon_name) {
                return;
            }

            // Clean up router cache if using LatePoint Pro
            if (class_exists('LatePoint\\Cerber\\RouterPro')) {
                LatePoint\Cerber\RouterPro::wipe($addon_name, $addon_version);
            }

            // Remove from routed addons list
            if (class_exists('OsAddonsHelper')) {
                OsAddonsHelper::remove_routed_addon($addon_name);
            }
        }

        /**
         * Get plugin URL for assets
         */
        public static function plugin_url()
        {
            return LATEPOINT_PLUS_PLUGIN_URL;
        }

        /**
         * Get plugin path
         */
        public static function plugin_path()
        {
            return LATEPOINT_PLUS_PLUGIN_PATH;
        }
    }

endif;
