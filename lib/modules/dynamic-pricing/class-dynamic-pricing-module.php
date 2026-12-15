<?php
/**
 * Dynamic Pricing Module for LatePoint+
 * 
 * Provides conditional pricing rules for bookings
 */

if (!defined('ABSPATH')) {
    exit;
}

if (!class_exists('OsPlusDynamicPricingModule')):

    class OsPlusDynamicPricingModule extends OsPlusModuleBase
    {
        /**
         * Module identifier
         */
        protected static $module_name = 'dynamic-pricing';

        /**
         * Initialize module
         */
        public static function init()
        {
            // CRITICAL: Register controller for LatePoint routing
            add_filter('latepoint_addon_routed_controllers', array(__CLASS__, 'register_controllers'));

            // Register pricing hooks
            add_filter('latepoint_calculate_full_amount_for_booking', array(__CLASS__, 'apply_full_amount_modifiers'), 12, 2);
            add_filter('latepoint_full_amount', array(__CLASS__, 'apply_full_amount_modifiers'), 12, 4);
            // Rules that apply to the service level (they were never hooked into the full amount before)
            add_filter('latepoint_full_amount_for_service', array(__CLASS__, 'apply_full_amount_modifiers_for_service'), 12, 4);
            add_filter('latepoint_deposit_amount_for_service', array(__CLASS__, 'apply_deposit_modifiers_for_service'), 12, 2);
            add_filter('latepoint_deposit_amount', array(__CLASS__, 'apply_deposit_modifiers'), 12, 3);

            // Price breakdown hooks
            add_filter('latepoint_price_breakdown_rows', array('OsPlusDynamicPricingBookingHelper', 'price_breakdown_rows'), 12, 3);
            add_filter('latepoint_cart_price_breakdown_rows', array('OsPlusDynamicPricingBookingHelper', 'price_breakdown_rows'), 12, 3);

            // Admin menu hook - must accept 2 params
            add_filter('latepoint_side_menu', array(__CLASS__, 'add_menu_item'), 10, 2);

            // Enqueue admin assets
            add_action('latepoint_plus_enqueue_admin_assets', array(__CLASS__, 'enqueue_admin_assets'));
        }

        /**
         * Register controllers for LatePoint routing
         */
        public static function register_controllers($controllers)
        {
            $controllers[] = 'OsLatepointPlusDynamicPricingController';
            return $controllers;
        }

        /**
         * Apply full amount modifiers (booking-level)
         */
        public static function apply_full_amount_modifiers($amount, $booking, $apply_coupons = null, $apply_taxes = null)
        {
            return OsPlusDynamicPricingMoneyHelper::calculate_full_amount($amount, $booking, $apply_coupons, $apply_taxes);
        }

        /**
         * Apply full amount modifiers (service-level)
         */
        public static function apply_full_amount_modifiers_for_service($amount, $booking, $apply_coupons = null, $apply_taxes = null)
        {
            return OsPlusDynamicPricingMoneyHelper::calculate_full_amount_for_service($amount, $booking, $apply_coupons, $apply_taxes);
        }

        /**
         * Apply deposit modifiers for service
         */
        public static function apply_deposit_modifiers_for_service($amount, $booking)
        {
            return OsPlusDynamicPricingMoneyHelper::calculate_deposit_amount_for_service($amount, $booking);
        }

        /**
         * Apply deposit modifiers
         */
        public static function apply_deposit_modifiers($amount, $booking, $apply_coupons = null)
        {
            return OsPlusDynamicPricingMoneyHelper::calculate_deposit_amount($amount, $booking, $apply_coupons);
        }

        /**
         * Add menu item to LatePoint admin Settings submenu
         */
        public static function add_menu_item($menus, $user_role)
        {
            // Find the Settings menu item and add Dynamic Pricing as a child
            foreach ($menus as $key => $menu) {
                if (isset($menu['id']) && $menu['id'] === 'settings' && isset($menu['children'])) {
                    $menus[$key]['children'][] = array(
                        'id' => 'dynamic_pricing',
                        'label' => __('Dynamic Pricing', 'latepoint-plus'),
                        'icon' => '',
                        'link' => OsRouterHelper::build_link(array('latepoint_plus_dynamic_pricing', 'settings')),
                        'parent_id' => 'settings'
                    );
                    break;
                }
            }
            return $menus;
        }

        /**
         * Enqueue admin CSS and JS
         */
        public static function enqueue_admin_assets()
        {
            $css_path = LATEPOINT_PLUS_PLUGIN_PATH . 'lib/modules/dynamic-pricing/assets/css/dynamic-pricing-admin.css';
            if (file_exists($css_path)) {
                wp_enqueue_style(
                    'latepoint-plus-dynamic-pricing-admin',
                    LATEPOINT_PLUS_PLUGIN_URL . 'lib/modules/dynamic-pricing/assets/css/dynamic-pricing-admin.css',
                    array(),
                    LATEPOINT_PLUS_VERSION
                );
            }

            $js_path = LATEPOINT_PLUS_PLUGIN_PATH . 'lib/modules/dynamic-pricing/assets/js/dynamic-pricing-admin.js';
            if (file_exists($js_path)) {
                wp_enqueue_script(
                    'latepoint-plus-dynamic-pricing-admin',
                    LATEPOINT_PLUS_PLUGIN_URL . 'lib/modules/dynamic-pricing/assets/js/dynamic-pricing-admin.js',
                    array('jquery'),
                    LATEPOINT_PLUS_VERSION,
                    true
                );
            }
        }
    }

endif;
