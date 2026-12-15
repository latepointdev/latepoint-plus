<?php
/**
 * UI Updates Module
 * 
 * Provides UI enhancements and improvements for LatePoint
 * This module is always active (no toggle)
 */

if (!defined('ABSPATH')) {
    exit;
}

if (!class_exists('OsPlusUiUpdatesModule')):

    class OsPlusUiUpdatesModule extends OsPlusModuleBase
    {
        /**
         * Initialize the module
         */
        public static function init()
        {
            // Add appointment status styles to customer bookings list
            add_action('latepoint_customer_edit_form_after', ['OsPlusUiUpdatesHelper', 'add_appointment_status_styles'], 10, 1);
        }
    }

endif;
