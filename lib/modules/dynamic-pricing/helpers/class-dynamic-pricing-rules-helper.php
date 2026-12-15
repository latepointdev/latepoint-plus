<?php
/**
 * Dynamic Pricing Rules Helper
 * 
 * Core conditional rule evaluation logic ported from TechXela's FormBlock traits.
 * Handles rule conditions, comparisons, and evaluation against bookings.
 */

if (!defined('ABSPATH')) {
    exit;
}

if (!class_exists('OsPlusDynamicPricingRulesHelper')):

    class OsPlusDynamicPricingRulesHelper
    {
        /**
         * Get all enabled rules
         */
        public static function get_enabled_rules()
        {
            $rules = OsPlusDynamicPricingHelper::get_rules();
            return array_filter($rules, function ($rule) {
                return isset($rule['enabled']) && $rule['enabled'] === 'on';
            });
        }

        /**
         * Get setting value from rule array
         */
        public static function get_setting_value($rule, $key, $default = '')
        {
            return isset($rule[$key]) ? $rule[$key] : $default;
        }

        /**
         * Check if a rule setting is 'on'
         */
        public static function is_on($rule, $key)
        {
            return isset($rule[$key]) && $rule[$key] === 'on';
        }

        /**
         * Check if a rule is satisfied for a given booking
         */
        public static function is_rule_satisfied($rule, $booking)
        {
            // If no conditions, rule is always satisfied
            if (!isset($rule['conditions']) || empty($rule['conditions'])) {
                return true;
            }

            // Check if rule is enabled
            if (!self::is_on($rule, 'enabled')) {
                return false;
            }

            // Check custom form block conditions
            return self::evaluate_conditions($rule['conditions'], $booking);
        }

        /**
         * Evaluate all conditions for a rule
         */
        public static function evaluate_conditions($conditions, $booking)
        {
            if (empty($conditions)) {
                return true;
            }

            $result = true;
            $first = true;

            foreach ($conditions as $condition) {
                $condition_result = self::evaluate_single_condition($condition, $booking);

                $gate = isset($condition['gate']) ? $condition['gate'] : 'and';

                if ($first) {
                    $result = $condition_result;
                    $first = false;
                } else {
                    if ($gate === 'or') {
                        $result = $result || $condition_result;
                    } else {
                        $result = $result && $condition_result;
                    }
                }
            }

            return $result;
        }

        /**
         * Evaluate a single condition
         */
        public static function evaluate_single_condition($condition, $booking)
        {
            $target = isset($condition['target']) ? $condition['target'] : 'agent';
            $comparison = isset($condition['comparison']) ? $condition['comparison'] : 'is';
            $value = isset($condition['value']) ? $condition['value'] : '';

            // For simplified targets, get the ID directly from booking
            $actual_value = self::get_simplified_target_value($target, $booking);

            // Compare values
            return self::compare_simplified_values($actual_value, $comparison, $value, $target);
        }

        /**
         * Get value for simplified targets (agent, service, location, etc.)
         */
        public static function get_simplified_target_value($target, $booking)
        {
            if (!$booking) {
                return null;
            }

            switch ($target) {
                case 'agent':
                    return isset($booking->agent_id) ? $booking->agent_id : null;

                case 'service':
                    return isset($booking->service_id) ? $booking->service_id : null;

                case 'service_category':
                    if (isset($booking->service_id)) {
                        $service = new OsServiceModel($booking->service_id);
                        return isset($service->category_id) ? $service->category_id : null;
                    }
                    return null;

                case 'location':
                    return isset($booking->location_id) ? $booking->location_id : null;

                case 'start_date':
                    return isset($booking->start_date) ? $booking->start_date : null;

                case 'end_date':
                    return isset($booking->end_date) ? $booking->end_date : null;

                case 'start_time':
                    return isset($booking->start_time) ? $booking->start_time : null;

                case 'end_time':
                    return isset($booking->end_time) ? $booking->end_time : null;

                case 'total_attendees':
                    return isset($booking->total_attendies) ? $booking->total_attendies : 1;

                case 'duration':
                    return isset($booking->duration) ? $booking->duration : null;

                default:
                    return null;
            }
        }

        /**
         * Compare values for simplified conditions
         */
        public static function compare_simplified_values($actual, $comparison, $expected, $target)
        {
            if ($actual === null) {
                return false;
            }

            // For entity comparisons (agent, service, location)
            if (in_array($target, array('agent', 'service', 'service_category', 'location'))) {
                switch ($comparison) {
                    case 'is':
                        return (string) $actual === (string) $expected;
                    case 'not':
                        return (string) $actual !== (string) $expected;
                    default:
                        return false;
                }
            }

            // For date comparisons
            if (in_array($target, array('start_date', 'end_date'))) {
                return self::compare_values($actual, $comparison, $expected, $target);
            }

            // For time comparisons (minutes after midnight, so 00:00 is a real value, not "empty")
            if (in_array($target, array('start_time', 'end_time'))) {
                return self::compare_times($actual, $comparison, $expected);
            }

            // For numeric comparisons
            if (in_array($target, array('total_attendees', 'duration'))) {
                return self::compare_values($actual, $comparison, $expected, 'numeric');
            }

            return false;
        }

        /**
         * Compare a time of day (minutes after midnight) with the rule's value. Plain numbers:
         * the date helpers treat 0 (midnight) as "no date", which would make a 00:00 booking
         * match nothing.
         */
        public static function compare_times($actual, $comparison, $expected)
        {
            if (!is_numeric($actual)) {
                return false;
            }
            $actual = (int) $actual;

            if ($comparison === 'between') {
                if (!is_array($expected) || !isset($expected['start'], $expected['end']) || !is_numeric($expected['start']) || !is_numeric($expected['end'])) {
                    return false;
                }
                return $actual >= (int) $expected['start'] && $actual <= (int) $expected['end'];
            }

            if (is_array($expected) || !is_numeric($expected)) {
                return false;
            }
            $expected = (int) $expected;

            switch ($comparison) {
                case 'is':
                    return $actual === $expected;
                case 'not':
                    return $actual !== $expected;
                case 'before':
                    return $actual < $expected;
                case 'after':
                    return $actual > $expected;
                default:
                    return false;
            }
        }

        /**
         * Clean a condition value for storage. What is valid depends on the target and the
         * comparison; anything that does not fit becomes empty (and so never matches).
         */
        public static function sanitize_condition_value($target, $comparison, $value)
        {
            switch ($target) {
                case 'agent':
                case 'service':
                case 'service_category':
                case 'location':
                    return is_scalar($value) ? (string) absint($value) : '';

                case 'start_date':
                case 'end_date':
                    if ($comparison === 'on_a' || $comparison === 'not_on_a') {
                        $days = is_array($value) ? $value : explode(',', (string) $value);
                        $days = array_values(array_unique(array_filter(array_map('strval', $days), function ($d) {
                            return in_array($d, array('1', '2', '3', '4', '5', '6', '7'), true);
                        })));
                        return $days;
                    }
                    if ($comparison === 'between') {
                        $value = is_array($value) ? $value : array();
                        return array(
                            'start' => isset($value['start']) ? sanitize_text_field($value['start']) : '',
                            'end' => isset($value['end']) ? sanitize_text_field($value['end']) : '',
                        );
                    }
                    return is_scalar($value) ? sanitize_text_field($value) : '';

                case 'start_time':
                case 'end_time':
                    $clamp = function ($v) {
                        return (string) max(0, min(1440, absint($v)));
                    };
                    if ($comparison === 'between') {
                        $value = is_array($value) ? $value : array();
                        return array(
                            'start' => $clamp(isset($value['start']) ? $value['start'] : 0),
                            'end' => $clamp(isset($value['end']) ? $value['end'] : 0),
                        );
                    }
                    return is_scalar($value) && $value !== '' ? $clamp($value) : '';

                case 'total_attendees':
                case 'duration':
                    return is_scalar($value) ? (string) absint($value) : '';
            }
            return '';
        }

        /**
         * Compare two values using the specified comparison operator
         */
        public static function compare_values($actual, $comparison, $expected, $prop_type = 'string')
        {
            // Handle null actual values
            if ($actual === null) {
                return false;
            }

            switch ($comparison) {
                // String/text comparisons
                case 'is':
                    return self::compare_is($actual, $expected, $prop_type);

                case 'not':
                    return !self::compare_is($actual, $expected, $prop_type);

                case 'starts_with':
                    return strpos((string) $actual, (string) $expected) === 0;

                case 'not_starts_with':
                    return strpos((string) $actual, (string) $expected) !== 0;

                case 'ends_with':
                    return substr((string) $actual, -strlen((string) $expected)) === (string) $expected;

                case 'not_ends_with':
                    return substr((string) $actual, -strlen((string) $expected)) !== (string) $expected;

                case 'contains':
                    return strpos((string) $actual, (string) $expected) !== false;

                case 'not_contains':
                    return strpos((string) $actual, (string) $expected) === false;

                // Numeric comparisons
                case 'lt':
                    return floatval($actual) < floatval($expected);

                case 'lte':
                    return floatval($actual) <= floatval($expected);

                case 'eq':
                    return floatval($actual) == floatval($expected);

                case 'neq':
                    return floatval($actual) != floatval($expected);

                case 'gt':
                    return floatval($actual) > floatval($expected);

                case 'gte':
                    return floatval($actual) >= floatval($expected);

                case 'even':
                    return intval($actual) % 2 === 0;

                case 'odd':
                    return intval($actual) % 2 !== 0;

                // Multi-select/model comparisons
                case 'includes':
                    return self::value_in_list($actual, $expected);

                case 'excludes':
                    return !self::value_in_list($actual, $expected);

                // Date comparisons
                case 'before':
                    return self::compare_dates($actual, $expected, '<');

                case 'on_before':
                    return self::compare_dates($actual, $expected, '<=');

                case 'after':
                    return self::compare_dates($actual, $expected, '>');

                case 'on_after':
                    return self::compare_dates($actual, $expected, '>=');

                case 'between':
                    return self::date_between($actual, $expected);

                case 'on_a':
                    return self::is_on_weekday($actual, $expected);

                case 'not_on_a':
                    return !self::is_on_weekday($actual, $expected);

                default:
                    return false;
            }
        }

        /**
         * Basic is comparison
         */
        private static function compare_is($actual, $expected, $prop_type)
        {
            // Handle date property
            if ($prop_type === 'start_date' || $prop_type === 'end_date') {
                return self::compare_dates($actual, $expected, '=');
            }

            return (string) $actual === (string) $expected;
        }

        /**
         * Check if value is in a comma-separated list
         */
        private static function value_in_list($actual, $list)
        {
            if (is_string($list)) {
                $list = explode(',', $list);
            }
            if (!is_array($list)) {
                return false;
            }

            // Handle "__any__" (any value matches)
            if (in_array('__any__', $list)) {
                return true;
            }

            return in_array((string) $actual, array_map('trim', $list));
        }

        /**
         * Compare two dates
         */
        private static function compare_dates($date1, $date2, $operator)
        {
            $timestamp1 = self::to_timestamp($date1);
            $timestamp2 = self::to_timestamp($date2);

            if ($timestamp1 === false || $timestamp2 === false) {
                return false;
            }

            switch ($operator) {
                case '<':
                    return $timestamp1 < $timestamp2;
                case '<=':
                    return $timestamp1 <= $timestamp2;
                case '>':
                    return $timestamp1 > $timestamp2;
                case '>=':
                    return $timestamp1 >= $timestamp2;
                case '=':
                    // For dates, compare only the date part
                    return date('Y-m-d', $timestamp1) === date('Y-m-d', $timestamp2);
                default:
                    return false;
            }
        }

        /**
         * A date string (Y-m-d, or anything strtotime understands) as a timestamp; false when
         * it is empty or unreadable.
         */
        private static function to_timestamp($date)
        {
            if (is_array($date) || $date === null || $date === '') {
                return false;
            }
            if (is_numeric($date)) {
                return (int) $date;
            }
            $ts = strtotime((string) $date);
            return $ts === false ? false : $ts;
        }

        /**
         * Check if date is between two dates
         */
        private static function date_between($date, $range)
        {
            if (!is_array($range) || !isset($range['start']) || !isset($range['end'])) {
                return false;
            }

            $timestamp = self::to_timestamp($date);
            $start = self::to_timestamp($range['start']);
            $end = self::to_timestamp($range['end']);

            // An empty or unreadable end of the range must not match everything.
            if ($timestamp === false || $start === false || $end === false) {
                return false;
            }

            return $timestamp >= $start && $timestamp <= $end;
        }

        /**
         * Check if date falls on specific weekdays
         */
        private static function is_on_weekday($date, $weekdays)
        {
            if (is_string($weekdays)) {
                $weekdays = explode(',', $weekdays);
            }
            if (!is_array($weekdays)) {
                return false;
            }

            $timestamp = self::to_timestamp($date);
            if ($timestamp === false) {
                return false;
            }

            // Get day of week (1 = Monday, 7 = Sunday)
            $day_of_week = date('N', $timestamp);

            // Map day names to numbers
            $day_map = array(
                'monday' => '1',
                'mon' => '1',
                '1' => '1',
                'tuesday' => '2',
                'tue' => '2',
                '2' => '2',
                'wednesday' => '3',
                'wed' => '3',
                '3' => '3',
                'thursday' => '4',
                'thu' => '4',
                '4' => '4',
                'friday' => '5',
                'fri' => '5',
                '5' => '5',
                'saturday' => '6',
                'sat' => '6',
                '6' => '6',
                'sunday' => '7',
                'sun' => '7',
                '7' => '7',
                '0' => '7'
            );

            foreach ($weekdays as $day) {
                $day_lower = strtolower(trim($day));
                $day_num = isset($day_map[$day_lower]) ? $day_map[$day_lower] : $day_lower;
                if ((string) $day_of_week === (string) $day_num) {
                    return true;
                }
            }

            return false;
        }

        /**
         * Get modifier types
         */
        public static function get_modifier_types()
        {
            return array(
                'fixed' => __('Fixed Amount', 'latepoint-plus'),
                'percent' => __('Percent', 'latepoint-plus')
            );
        }

        /**
         * Get modifier directions
         */
        public static function get_modifiers()
        {
            return array(
                '+' => __('Increase', 'latepoint-plus'),
                '-' => __('Decrease', 'latepoint-plus')
            );
        }

        /**
         * Get modifier targets
         */
        public static function get_modifier_targets()
        {
            return array(
                'booking' => __('Booking', 'latepoint-plus'),
                'service' => __('Service', 'latepoint-plus')
            );
        }

        /**
         * Get weekday names for select
         */
        public static function get_weekday_names()
        {
            return array(
                '1' => __('Monday', 'latepoint-plus'),
                '2' => __('Tuesday', 'latepoint-plus'),
                '3' => __('Wednesday', 'latepoint-plus'),
                '4' => __('Thursday', 'latepoint-plus'),
                '5' => __('Friday', 'latepoint-plus'),
                '6' => __('Saturday', 'latepoint-plus'),
                '7' => __('Sunday', 'latepoint-plus')
            );
        }

        /**
         * Get simplified condition targets for the UI
         * These are the main entities users want to target
         */
        public static function get_simple_condition_targets()
        {
            return array(
                'agent' => __('Agent', 'latepoint-plus'),
                'service' => __('Service', 'latepoint-plus'),
                'service_category' => __('Service Category', 'latepoint-plus'),
                'location' => __('Location', 'latepoint-plus'),
                'start_date' => __('Booking Date', 'latepoint-plus'),
                'start_time' => __('Booking Time', 'latepoint-plus'),
                'total_attendees' => __('Number of Attendees', 'latepoint-plus')
            );
        }

        /**
         * Get value options for a target - loads actual items from database
         */
        public static function get_value_options_for_target($target)
        {
            $options = array();

            switch ($target) {
                case 'agent':
                    // Use LatePoint's built-in helper to get agents for select
                    if (class_exists('OsAgentsHelper') && method_exists('OsAgentsHelper', 'get_agents_for_select')) {
                        $options = OsAgentsHelper::get_agents_for_select();
                    } else {
                        // Fallback to manual query
                        $agents = new OsAgentModel();
                        $agents_list = $agents->where(array('status' => LATEPOINT_AGENT_STATUS_ACTIVE))->get_results_as_models();
                        if ($agents_list) {
                            foreach ($agents_list as $agent) {
                                $options[$agent->id] = $agent->full_name;
                            }
                        }
                    }
                    break;

                case 'service':
                    // Use LatePoint's built-in helper to get services for select
                    if (class_exists('OsServicesHelper') && method_exists('OsServicesHelper', 'get_services_for_select')) {
                        $options = OsServicesHelper::get_services_for_select();
                    } else {
                        // Fallback to manual query
                        $services = new OsServiceModel();
                        $services_list = $services->where(array('status' => LATEPOINT_SERVICE_STATUS_ACTIVE))->get_results_as_models();
                        if ($services_list) {
                            foreach ($services_list as $service) {
                                $options[$service->id] = $service->name;
                            }
                        }
                    }
                    break;

                case 'service_category':
                    // Get service categories
                    if (class_exists('OsServiceCategoriesHelper') && method_exists('OsServiceCategoriesHelper', 'get_service_categories_for_select')) {
                        $options = OsServiceCategoriesHelper::get_service_categories_for_select();
                    } else {
                        $categories = new OsServiceCategoryModel();
                        $categories_list = $categories->get_results_as_models();
                        if ($categories_list) {
                            foreach ($categories_list as $category) {
                                $options[$category->id] = $category->name;
                            }
                        }
                    }
                    break;

                case 'location':
                    // Use LatePoint's built-in helper to get locations for select
                    if (class_exists('OsLocationsHelper') && method_exists('OsLocationsHelper', 'get_locations_for_select')) {
                        $options = OsLocationsHelper::get_locations_for_select();
                    } else {
                        // Fallback to manual query
                        $locations = new OsLocationModel();
                        $locations_list = $locations->where(array('status' => LATEPOINT_LOCATION_STATUS_ACTIVE))->get_results_as_models();
                        if ($locations_list) {
                            foreach ($locations_list as $location) {
                                $options[$location->id] = $location->name;
                            }
                        }
                    }
                    break;

                case 'customer':
                    // Too many customers to list - leave empty for text input
                    break;
            }

            return $options;
        }

        /**
         * Get simplified comparison options for a target
         */
        public static function get_simple_comparison_options($target)
        {
            switch ($target) {
                case 'agent':
                case 'service':
                case 'service_category':
                case 'location':
                    return array(
                        'is' => __('is', 'latepoint-plus'),
                        'not' => __('is not', 'latepoint-plus')
                    );

                case 'start_date':
                case 'end_date':
                    return array(
                        'is' => __('is', 'latepoint-plus'),
                        'on_a' => __('is on a', 'latepoint-plus'),
                        'not_on_a' => __('is not on a', 'latepoint-plus'),
                        'before' => __('is before', 'latepoint-plus'),
                        'after' => __('is after', 'latepoint-plus'),
                        'between' => __('is between', 'latepoint-plus')
                    );

                case 'start_time':
                case 'end_time':
                    return array(
                        'is' => __('is', 'latepoint-plus'),
                        'before' => __('is before', 'latepoint-plus'),
                        'after' => __('is after', 'latepoint-plus'),
                        'between' => __('is between', 'latepoint-plus')
                    );

                case 'total_attendees':
                case 'duration':
                    return array(
                        'eq' => __('equals', 'latepoint-plus'),
                        'neq' => __('does not equal', 'latepoint-plus'),
                        'lt' => __('is less than', 'latepoint-plus'),
                        'gt' => __('is greater than', 'latepoint-plus'),
                        'lte' => __('is at most', 'latepoint-plus'),
                        'gte' => __('is at least', 'latepoint-plus')
                    );

                default:
                    return array(
                        'is' => __('is', 'latepoint-plus'),
                        'not' => __('is not', 'latepoint-plus')
                    );
            }
        }
    }

endif;

