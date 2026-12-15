<?php
/**
 * Dynamic Pricing: the "from" price on the service step and the price check in the admin.
 *
 * Neither changes what anyone is charged. Both read the same rules and the same
 * calculate_rule_amount() as the real price.
 */

if (!defined('ABSPATH')) {
    exit;
}

if (!class_exists('OsPlusDynamicPricingPreviewHelper')):

    class OsPlusDynamicPricingPreviewHelper
    {
        /**
         * Is the "from" price switched on?
         */
        public static function is_from_price_on()
        {
            return OsPlusDynamicPricingHelper::get_setting('show_from_price', 'off') === 'on';
        }

        /**
         * LatePoint's filter for the price on a service tile.
         *
         * @param string         $price   Price as LatePoint would show it.
         * @param OsServiceModel $service Service.
         * @return string
         */
        public static function filter_service_price($price, $service)
        {
            if (!self::is_from_price_on() || !is_object($service)) {
                return $price;
            }
            $from = self::get_from_price($service);
            if ($from === null) {
                return $price;
            }
            $formatted = OsMoneyHelper::format_price($from, true, false);
            // With a price range LatePoint already adds "Starts From" next to the price.
            if (isset($service->price_max) && round((float) $service->price_min, 4) !== round((float) $service->price_max, 4)) {
                return $formatted;
            }
            /* translators: %s: price */
            return sprintf(__('From %s', 'latepoint-plus'), $formatted);
        }

        /**
         * The lowest price the rules can bring a service down to, or null when the rules
         * do not lower it.
         *
         * Rules that always apply to the service (no conditions, or conditions on the service
         * or its category only) are part of the price. For the rules that depend on the day,
         * time, agent and so on, the single biggest discount counts: it is a price a customer
         * can really get. Discounts are never added together, because they may exclude each
         * other (weekday and weekend, for instance).
         *
         * @param OsServiceModel $service Service.
         * @return float|null
         */
        public static function get_from_price($service)
        {
            $base = (float) $service->price_min;
            if ($base <= 0) {
                return null;
            }

            $probe = new OsBookingModel();
            $probe->service_id = $service->id;
            $probe->total_attendies = 1;

            $always = 0.0;
            $best_conditional = 0.0;

            foreach (OsPlusDynamicPricingRulesHelper::get_enabled_rules() as $rule) {
                if (!OsPlusDynamicPricingRulesHelper::is_on($rule, 'apply_to_full_amount')) {
                    continue;
                }
                $state = self::applies_to_service($rule, $service);
                if ($state === 'never') {
                    continue;
                }
                $change = OsPlusDynamicPricingMoneyHelper::calculate_rule_amount($rule, $probe);
                $change = OsPlusDynamicPricingRulesHelper::get_setting_value($rule, 'modifier', '+') === '-' ? -$change : $change;

                if ($state === 'always') {
                    $always += $change;
                } elseif ($change < 0) {
                    $best_conditional = min($best_conditional, $change);
                }
            }

            $lowest = max(0, round($base + $always + $best_conditional, 2));

            return $lowest < round($base, 2) ? $lowest : null;
        }

        /**
         * Can this rule apply to this service: always, maybe (depends on date, time and so on) or never.
         */
        private static function applies_to_service($rule, $service)
        {
            $conditions = isset($rule['conditions']) && is_array($rule['conditions']) ? $rule['conditions'] : array();
            if (!$conditions) {
                return 'always';
            }

            $probe = new OsBookingModel();
            $probe->service_id = $service->id;

            $result = true;
            $first = true;
            $has_unknown = false;
            foreach ($conditions as $condition) {
                $target = isset($condition['target']) ? $condition['target'] : '';
                if (in_array($target, array('service', 'service_category'), true)) {
                    $value = OsPlusDynamicPricingRulesHelper::evaluate_single_condition($condition, $probe);
                } else {
                    $value = true; // depends on the booking: it might.
                    $has_unknown = true;
                }
                $gate = isset($condition['gate']) ? $condition['gate'] : 'and';
                if ($first) {
                    $result = $value;
                    $first = false;
                } else {
                    $result = $gate === 'or' ? ($result || $value) : ($result && $value);
                }
            }

            if (!$result) {
                return 'never';
            }

            return $has_unknown ? 'maybe' : 'always';
        }

        /**
         * Work out the price of an imaginary booking, step by step.
         *
         * @param array $input service_id, agent_id, location_id, date (Y-m-d), time (H:i), attendees.
         * @return array|WP_Error
         */
        public static function preview($input)
        {
            $service = new OsServiceModel(isset($input['service_id']) ? (int) $input['service_id'] : 0);
            if (!$service->id) {
                return new WP_Error('lpdp_preview', __('Choose a service.', 'latepoint-plus'));
            }

            $date = isset($input['date']) ? (string) $input['date'] : '';
            $time = isset($input['time']) ? (string) $input['time'] : '';
            $minutes = null;
            if ($time !== '' && preg_match('/^(\d{1,2}):(\d{2})$/', $time, $m) && (int) $m[1] < 24 && (int) $m[2] < 60) {
                $minutes = (int) $m[1] * 60 + (int) $m[2];
            }
            if ($date !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
                $date = '';
            }

            $booking = new OsBookingModel();
            $booking->service_id = $service->id;
            $booking->agent_id = !empty($input['agent_id']) ? (int) $input['agent_id'] : null;
            $booking->location_id = !empty($input['location_id']) ? (int) $input['location_id'] : null;
            $booking->start_date = $date !== '' ? $date : null;
            $booking->start_time = $minutes;
            $booking->total_attendies = max(1, min(500, !empty($input['attendees']) ? (int) $input['attendees'] : 1));
            $booking->duration = isset($input['duration']) && (int) $input['duration'] > 0 ? (int) $input['duration'] : (int) $service->duration;

            $base = (float) $service->get_full_amount_for_duration($booking->duration);

            $lines = array();
            foreach (OsPlusDynamicPricingRulesHelper::get_enabled_rules() as $rule) {
                if (!OsPlusDynamicPricingRulesHelper::is_on($rule, 'apply_to_full_amount')) {
                    continue;
                }
                if (!OsPlusDynamicPricingRulesHelper::is_rule_satisfied($rule, $booking)) {
                    continue;
                }
                $change = OsPlusDynamicPricingMoneyHelper::calculate_rule_amount($rule, $booking);
                $negative = OsPlusDynamicPricingRulesHelper::get_setting_value($rule, 'modifier', '+') === '-';
                $lines[] = array(
                    'name' => (string) OsPlusDynamicPricingRulesHelper::get_setting_value($rule, 'name', ''),
                    'amount' => $negative ? -$change : $change,
                );
            }

            // The real calculation, so the answer is what LatePoint would charge for the service.
            $total = (float) OsBookingHelper::calculate_full_amount_for_booking($booking);

            return array(
                'base' => $base,
                'lines' => $lines,
                'total' => $total,
                'has_date' => $date !== '',
                'has_time' => $minutes !== null,
            );
        }
    }

endif;
