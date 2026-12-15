<?php
/**
 * Dynamic Pricing Money Helper
 *
 * Handles price calculations with dynamic pricing modifiers.
 *
 * One rule, one amount: calculate_rule_amount() decides how much a rule adds or takes
 * off, and both the price that is charged and the line shown in the price breakdown use
 * it, so what the customer is shown is what they are charged. A percentage is always a
 * percentage of the service's own price.
 */

if (!defined('ABSPATH')) {
    exit;
}

if (!class_exists('OsPlusDynamicPricingMoneyHelper')):

    class OsPlusDynamicPricingMoneyHelper
    {
        /**
         * Last result per calculation kind and booking: [kind|object id] => [input, output].
         * LatePoint can offer the same booking's amount to more than one of the filters we
         * are attached to; see already_applied().
         */
        private static $applied = array();

        /**
         * Calculate full amount with modifiers (booking-level)
         */
        public static function calculate_full_amount($amount, $booking, $apply_coupons = null, $apply_taxes = null)
        {
            return self::apply_rules('full_booking', $amount, $booking, 'booking', 'apply_to_full_amount');
        }

        /**
         * Calculate full amount for service (service-level)
         */
        public static function calculate_full_amount_for_service($amount, $booking, $apply_coupons = null, $apply_taxes = null)
        {
            return self::apply_rules('full_service', $amount, $booking, 'service', 'apply_to_full_amount');
        }

        /**
         * Calculate deposit amount with modifiers
         */
        public static function calculate_deposit_amount($amount, $booking, $apply_coupons = null)
        {
            return self::apply_rules('deposit_booking', $amount, $booking, 'booking', 'apply_to_deposit_amount');
        }

        /**
         * Calculate deposit amount for service
         */
        public static function calculate_deposit_amount_for_service($amount, $booking)
        {
            return self::apply_rules('deposit_service', $amount, $booking, 'service', 'apply_to_deposit_amount');
        }

        /**
         * Run every enabled rule that targets this level, applies to this kind of amount and
         * is satisfied by the booking.
         */
        private static function apply_rules($kind, $amount, $booking, $target, $apply_flag)
        {
            if (!$booking || !is_numeric($amount)) {
                return $amount;
            }

            if (self::already_applied($kind, $booking, $amount)) {
                return $amount;
            }
            $input = $amount;

            foreach (OsPlusDynamicPricingRulesHelper::get_enabled_rules() as $rule) {
                if (OsPlusDynamicPricingRulesHelper::get_setting_value($rule, 'modifier_target', 'booking') !== $target) {
                    continue;
                }
                if (!OsPlusDynamicPricingRulesHelper::is_on($rule, $apply_flag)) {
                    continue;
                }
                if (!OsPlusDynamicPricingRulesHelper::is_rule_satisfied($rule, $booking)) {
                    continue;
                }
                self::modify_amount($amount, $rule, $booking);
            }

            self::remember($kind, $booking, $input, $amount);
            return $amount;
        }

        /**
         * True when $amount is exactly what this class returned for the same booking and the
         * same kind of amount a moment ago, i.e. a second filter on the same calculation is
         * handing back our own result. Applying the rules again would charge them twice.
         */
        private static function already_applied($kind, $booking, $amount)
        {
            if (!is_object($booking)) {
                return false;
            }
            $key = $kind . '|' . spl_object_id($booking);
            if (!isset(self::$applied[$key])) {
                return false;
            }
            list($input, $output) = self::$applied[$key];
            // Only a result that actually changed something can be "applied twice".
            return abs((float) $output - (float) $input) > 0.00001 && abs((float) $amount - (float) $output) < 0.00001;
        }

        private static function remember($kind, $booking, $input, $output)
        {
            if (!is_object($booking)) {
                return;
            }
            if (count(self::$applied) > 100) {
                self::$applied = array();
            }
            self::$applied[$kind . '|' . spl_object_id($booking)] = array($input, $output);
        }

        /**
         * Apply modifier to amount
         */
        public static function modify_amount(&$amount, $rule, $booking)
        {
            $change = self::calculate_rule_amount($rule, $booking);

            if (OsPlusDynamicPricingRulesHelper::get_setting_value($rule, 'modifier', '+') === '-') {
                $amount -= $change;
            } else {
                $amount += $change;
            }

            // Never below zero, never float noise.
            $amount = max(0, round((float) $amount, 4));
        }

        /**
         * How much a rule adds or takes off for a booking (always positive; the rule's
         * direction says which). Used for the charge and for the breakdown line.
         */
        public static function calculate_rule_amount($rule, $booking)
        {
            $modifier_amount = max(0, floatval(OsPlusDynamicPricingRulesHelper::get_setting_value($rule, 'modifier_amount', 0)));
            $modifier_type = OsPlusDynamicPricingRulesHelper::get_setting_value($rule, 'modifier_type', 'fixed');

            // A percentage is a percentage of the service's own price, so it does not depend on
            // which other rules, extras, coupons or taxes have already been applied.
            if ($modifier_type === 'percent') {
                $modifier_amount = self::service_base_price($booking) * ($modifier_amount / 100);
            }

            // Multiplier (for example "per attendee")
            $multiplier = OsPlusDynamicPricingRulesHelper::get_setting_value($rule, 'modifier_multiplier', '');
            if ($multiplier === 'booking__total_attendies') {
                $attendees = isset($booking->total_attendies) ? (int) $booking->total_attendies : 1;
                $modifier_amount *= max(1, $attendees);
            }

            return round($modifier_amount, 4);
        }

        /**
         * The service's own price for this booking.
         */
        private static function service_base_price($booking)
        {
            $service = null;
            if (isset($booking->service) && is_object($booking->service)) {
                $service = $booking->service;
            } elseif (!empty($booking->service_id)) {
                $service = new OsServiceModel($booking->service_id);
            }
            if ($service && isset($service->charge_amount)) {
                return floatval($service->charge_amount);
            }
            return 0.0;
        }
    }

endif;
