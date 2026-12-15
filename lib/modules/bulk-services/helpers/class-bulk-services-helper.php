<?php
/**
 * Bulk Services Helper
 * 
 * Helper functions for bulk services functionality
 */

if (!defined('ABSPATH')) {
    exit; // Exit if accessed directly
}

if (!class_exists('OsPlusBulkServicesHelper')):

    class OsPlusBulkServicesHelper
    {

        /**
         * Get available services for bulk add
         */
        public static function get_available_services()
        {
            $services_model = new OsServiceModel();
            $services = $services_model->where(array('status' => LATEPOINT_SERVICE_STATUS_ACTIVE))->get_results_as_models();

            // One query for all category names instead of one per service.
            $category_names = array();
            $categories = new OsServiceCategoryModel();
            foreach ($categories->get_results_as_models() as $category) {
                $category_names[(int) $category->id] = $category->name;
            }

            $formatted_services = array();
            foreach ($services as $service) {
                $price = $service->price ? $service->price : '0';
                $price_formatted = OsMoneyHelper::format_price($price);

                // Get category name if service has a category
                $category_name = $service->category_id && isset($category_names[(int) $service->category_id]) ? $category_names[(int) $service->category_id] : '';

                $formatted_services[] = array(
                    'id' => $service->id,
                    'name' => $service->name,
                    'short_description' => $service->short_description,
                    'duration' => $service->duration,
                    'price' => $price,
                    'price_formatted' => $price_formatted,
                    'category_id' => $service->category_id,
                    'category_name' => $category_name
                );
            }

            return $formatted_services;
        }

        /**
         * Get available service categories for filtering
         */
        public static function get_service_categories()
        {
            $categories_model = new OsServiceCategoryModel();
            $categories = $categories_model->get_results_as_models();

            $formatted_categories = array();

            // Add "All Categories" option
            $formatted_categories[] = array(
                'id' => 'all',
                'name' => __('All Categories', 'latepoint-plus')
            );

            // Add "Uncategorized" option if there are services without categories
            $services_model = new OsServiceModel();
            $uncategorized_count = $services_model->where(array(
                'status' => LATEPOINT_SERVICE_STATUS_ACTIVE,
                'category_id' => 0
            ))->count();

            if ($uncategorized_count > 0) {
                $formatted_categories[] = array(
                    'id' => '0',
                    'name' => __('Uncategorized', 'latepoint-plus')
                );
            }

            // Add actual categories
            foreach ($categories as $category) {
                // Only include categories that have active services
                if ($category->count_services() > 0) {
                    $formatted_categories[] = array(
                        'id' => $category->id,
                        'name' => $category->name
                    );
                }
            }

            return $formatted_categories;
        }

        /**
         * Check if bulk services can be added to current order
         */
        public static function can_add_bulk_services($order = null)
        {
            // Check if multiple items are allowed
            if (!OsCartsHelper::can_checkout_multiple_items()) {
                return false;
            }

            // Check user permissions
            if (!OsRolesHelper::can_user('booking__create')) {
                return false;
            }

            return true;
        }
    }

endif;
