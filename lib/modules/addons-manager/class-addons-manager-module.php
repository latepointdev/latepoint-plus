<?php
if (!defined('ABSPATH')) {
    exit; // Exit if accessed directly.
}

if (!class_exists('OsPlusAddonsManagerModule')):

    class OsPlusAddonsManagerModule extends OsPlusModuleBase
    {
        /**
         * Initialize module
         */
        public static function init()
        {
            // Register menu
            add_filter('latepoint_side_menu', array(__CLASS__, 'add_menu_item'), 10, 2);
        }

        /**
         * Add menu item
         */
        public static function add_menu_item($menus, $user_role)
        {
            $menus[] = array(
                'id' => 'addons_manager',
                'label' => __('Addons+', 'latepoint-plus'),
                'icon' => 'latepoint-icon latepoint-icon-grid',
                'link' => OsRouterHelper::build_link(array('addons_manager', 'index')),
                'position' => 100 // Position at the bottom
            );

            return $menus;
        }
    }

endif;
