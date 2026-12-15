<?php
/**
 * Dynamic Pricing Booking Helper
 * 
 * Handles price breakdown display with dynamic pricing modifiers
 */

if (!defined('ABSPATH')) {
    exit;
}

if (!class_exists('OsPlusDynamicPricingBookingHelper')):

    class OsPlusDynamicPricingBookingHelper
    {
        /**
         * Add pricing modifier rows to price breakdown
         */
        public static function price_breakdown_rows($rows, $booking, $rows_to_hide)
        {
            // Handle both cart and booking objects (LatePoint 5.2.4+ support)
            $bookings = array();

            if (is_a($booking, 'OsCartModel')) {
                $cart = $booking;
                $items = $cart->get_items();
                if (empty($items)) {
                    return $rows;
                }
                foreach ($items as $cart_item) {
                    $booking_obj = $cart_item->build_original_object_from_item_data();
                    if (is_a($booking_obj, 'OsBookingModel')) {
                        $bookings[] = $booking_obj;
                    }
                }
            } else if (is_a($booking, 'OsBookingModel')) {
                $bookings[] = $booking;
            }

            if (empty($bookings)) {
                return $rows;
            }

            $rules = OsPlusDynamicPricingRulesHelper::get_enabled_rules();
            $modifiers_before_subtotal = array('items' => array());
            $modifiers_after_subtotal = array(
                'heading' => __('Price Modifiers', 'latepoint-plus'),
                'items' => array()
            );

            // Process rules for each booking
            foreach ($bookings as $current_booking) {
                // Get service name for multi-booking clarity
                $service_name = '';
                if (isset($current_booking->service) && $current_booking->service) {
                    $service_name = $current_booking->service->name;
                } elseif (isset($current_booking->service_id)) {
                    $service = new OsServiceModel($current_booking->service_id);
                    if ($service) {
                        $service_name = $service->name;
                    }
                }

                foreach ($rules as $rule) {
                    $show_on_summary = OsPlusDynamicPricingRulesHelper::is_on($rule, 'show_on_summary');
                    // A rule that only changes the deposit does not change the total: showing it
                    // as a charge would put a line on the summary that is not in the price.
                    if (!OsPlusDynamicPricingRulesHelper::is_on($rule, 'apply_to_full_amount')) {
                        continue;
                    }
                    $satisfied = OsPlusDynamicPricingRulesHelper::is_rule_satisfied($rule, $current_booking);

                    if (!$show_on_summary || !$satisfied) {
                        continue;
                    }

                    $modifier = OsPlusDynamicPricingRulesHelper::get_setting_value($rule, 'modifier', '+');
                    $modifier_amount_raw = OsPlusDynamicPricingRulesHelper::get_setting_value($rule, 'modifier_amount', 0);
                    $modifier_type = OsPlusDynamicPricingRulesHelper::get_setting_value($rule, 'modifier_type', 'fixed');
                    $rule_name = OsPlusDynamicPricingRulesHelper::get_setting_value($rule, 'name', __('Price Modifier', 'latepoint-plus'));

                    $rule_amount = OsPlusDynamicPricingMoneyHelper::calculate_rule_amount($rule, $current_booking);

                    if ($rule_amount <= 0) {
                        continue;
                    }

                    // Build label
                    $show_modifier = OsPlusDynamicPricingRulesHelper::is_on($rule, 'show_modifier_on_summary');
                    if ($modifier_type === 'fixed') {
                        $label = $rule_name;
                    } else {
                        $label = $show_modifier ? $rule_name . ' (' . $modifier . floatval($modifier_amount_raw) . '%)' : $rule_name;
                    }

                    // Add service name for multi-booking carts
                    if (count($bookings) > 1 && !empty($service_name)) {
                        $label = $service_name . ': ' . $label;
                    }
                    $label = esc_html($label);

                    // Build row
                    $row = array(
                        'label' => $label,
                        'style' => 'strong',
                        'raw_value' => OsMoneyHelper::pad_to_db_format($rule_amount),
                        'value' => OsMoneyHelper::format_price($rule_amount, true, false)
                    );

                    if ($modifier === '-') {
                        $row['raw_value'] = -$row['raw_value'];
                        $row['value'] = "-{$row['value']}";
                        $row['type'] = 'credit';
                    }

                    // Determine placement (before or after subtotal)
                    $modifier_target = OsPlusDynamicPricingRulesHelper::get_setting_value($rule, 'modifier_target', 'booking');
                    if ($modifier_target === 'booking') {
                        $modifiers_after_subtotal['items'][] = $row;
                    } else {
                        $modifiers_before_subtotal['items'][] = $row;
                    }
                }
            }

            // Add modifiers to rows
            if (!empty($modifiers_before_subtotal['items'])) {
                if (!isset($rows['before_subtotal'])) {
                    $rows['before_subtotal'] = array();
                }
                $rows['before_subtotal'][] = $modifiers_before_subtotal;
            }

            if (!empty($modifiers_after_subtotal['items'])) {
                if (!isset($rows['after_subtotal'])) {
                    $rows['after_subtotal'] = array();
                }
                $rows['after_subtotal'][] = $modifiers_after_subtotal;

                // Note: We do NOT modify the subtotal here.
                // The subtotal represents the service/booking price BEFORE modifiers.
                // Dynamic pricing modifiers are shown as separate line items that get
                // added to the total. LatePoint's core calculates the total correctly
                // by summing subtotal + after_subtotal items.
            }

            return $rows;
        }
    }

endif;
