<?php
/**
 * Reschedule Limit Module
 *
 * Lets you set how many times a customer can reschedule one booking.
 * After that the customer can only cancel (if you allow cancelling).
 */

if (!defined('ABSPATH')) {
    exit;
}

if (!class_exists('OsPlusRescheduleLimitModule')):

    class OsPlusRescheduleLimitModule extends OsPlusModuleBase
    {
        protected static $module_name = 'reschedule-limit';
        protected static $module_version = '1.0.0';

        public static function init()
        {
            require_once LATEPOINT_PLUS_PLUGIN_PATH . 'lib/modules/reschedule-limit/helpers/class-reschedule-limit-helper.php';
            OsPlusRescheduleLimitHelper::init_hooks();
        }
    }

endif;
