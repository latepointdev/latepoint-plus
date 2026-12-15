<?php
/**
 * Dynamic Pricing Settings Helper
 * 
 * Handles storage and retrieval of dynamic pricing settings
 */

if (!defined('ABSPATH')) {
    exit;
}

if (!class_exists('OsPlusDynamicPricingHelper')):

    class OsPlusDynamicPricingHelper
    {
        /**
         * Option prefix for all dynamic pricing settings
         */
        const OPTION_PREFIX = 'latepoint_plus_dynamic_pricing_';

        /**
         * Get a setting value
         */
        public static function get_setting($key, $default = '')
        {
            return OsSettingsHelper::get_settings_value(self::OPTION_PREFIX . $key, $default);
        }

        /**
         * Save a setting value
         */
        public static function save_setting($key, $value)
        {
            return OsSettingsHelper::save_setting_by_name(self::OPTION_PREFIX . $key, $value);
        }

        /**
         * Get all pricing rules
         */
        public static function get_rules()
        {
            $rules = self::get_setting('rules', '');
            if (empty($rules)) {
                return array();
            }
            $decoded = json_decode($rules, true);
            return is_array($decoded) ? $decoded : array();
        }

        /**
         * Save all pricing rules
         */
        public static function save_rules($rules)
        {
            return self::save_setting('rules', wp_json_encode($rules));
        }

        /**
         * Get a single rule by ID
         */
        public static function get_rule($rule_id)
        {
            $rules = self::get_rules();
            return isset($rules[$rule_id]) ? $rules[$rule_id] : null;
        }

        /**
         * Save a single rule
         */
        public static function save_rule($rule)
        {
            $rules = self::get_rules();
            $rule_id = isset($rule['id']) ? $rule['id'] : self::generate_rule_id();
            $rule['id'] = $rule_id;
            $rules[$rule_id] = $rule;
            return self::save_rules($rules);
        }

        /**
         * Delete a rule
         */
        public static function delete_rule($rule_id)
        {
            $rules = self::get_rules();
            if (isset($rules[$rule_id])) {
                unset($rules[$rule_id]);
                return self::save_rules($rules);
            }
            return false;
        }

        /**
         * Generate unique rule ID
         */
        public static function generate_rule_id()
        {
            return 'rule_' . str_replace('.', '', uniqid('', true));
        }

        /**
         * Turn one rule as posted by the settings form into a clean, safe rule.
         * Everything is checked against a whitelist: the amounts here change what customers
         * are charged, and the rules are stored and echoed back into admin pages.
         *
         * @param string $rule_id
         * @param array  $raw
         * @return array|null null when the rule is unusable
         */
        public static function sanitize_rule($rule_id, $raw)
        {
            if (!is_array($raw)) {
                return null;
            }
            $id = preg_replace('/[^A-Za-z0-9_\-]/', '', (string) (isset($raw['id']) && $raw['id'] !== '' ? $raw['id'] : $rule_id));
            if ($id === '') {
                return null;
            }

            $on_off = function ($key, $default = 'off') use ($raw) {
                if (!isset($raw[$key])) {
                    return $default;
                }
                return in_array($raw[$key], array('on', '1', 1, true), true) ? 'on' : 'off';
            };
            $choice = function ($key, $allowed, $default) use ($raw) {
                $v = isset($raw[$key]) ? (string) $raw[$key] : $default;
                return in_array($v, $allowed, true) ? $v : $default;
            };

            $modifier = $choice('modifier', array('+', '-'), '+');
            $type = $choice('modifier_type', array('fixed', 'percent'), 'fixed');

            // Amount: a plain non-negative number. A decrease can never be more than 100% of
            // the price, and nothing is ever below zero.
            $amount_raw = isset($raw['modifier_amount']) ? (string) $raw['modifier_amount'] : '0';
            $amount_raw = str_replace(array(',', ' '), array('', ''), preg_replace('/[^0-9.,\-]/', '', $amount_raw));
            $amount = is_numeric($amount_raw) ? max(0.0, (float) $amount_raw) : 0.0;
            if ($type === 'percent' && $amount > 100 && $modifier === '-') {
                $amount = 100.0;
            }
            $amount = min($amount, 1000000);

            $name = isset($raw['name']) ? sanitize_text_field($raw['name']) : '';
            if ($name === '') {
                $name = __('Price Modifier', 'latepoint-plus');
            }

            $rule = array(
                'id' => $id,
                'name' => mb_substr($name, 0, 120),
                'enabled' => $on_off('enabled'),
                'modifier' => $modifier,
                'modifier_type' => $type,
                'modifier_amount' => (string) $amount,
                'modifier_target' => $choice('modifier_target', array('booking', 'service'), 'booking'),
                'modifier_multiplier' => $choice('modifier_multiplier', array('', 'booking__total_attendies'), ''),
                'apply_to_full_amount' => $on_off('apply_to_full_amount'),
                'apply_to_deposit_amount' => $on_off('apply_to_deposit_amount'),
                'show_on_summary' => $on_off('show_on_summary', 'on'),
                'show_modifier_on_summary' => $on_off('show_modifier_on_summary', 'on'),
                'conditions' => array(),
            );

            if (!empty($raw['conditions']) && is_array($raw['conditions'])) {
                foreach ($raw['conditions'] as $condition_id => $condition) {
                    $clean = self::sanitize_condition($condition_id, $condition);
                    if ($clean) {
                        $rule['conditions'][$clean['id']] = $clean;
                    }
                }
            }

            return $rule;
        }

        /**
         * Clean one condition (target, comparison and value are checked against what the
         * rule editor offers for that target).
         */
        public static function sanitize_condition($condition_id, $raw)
        {
            if (!is_array($raw)) {
                return null;
            }
            $id = preg_replace('/[^A-Za-z0-9_\-]/', '', (string) (isset($raw['id']) && $raw['id'] !== '' ? $raw['id'] : $condition_id));
            if ($id === '') {
                return null;
            }

            $targets = OsPlusDynamicPricingRulesHelper::get_simple_condition_targets();
            $target = isset($raw['target']) ? (string) $raw['target'] : 'agent';
            if (!isset($targets[$target])) {
                return null;
            }

            $comparisons = OsPlusDynamicPricingRulesHelper::get_simple_comparison_options($target);
            $comparison = isset($raw['comparison']) ? (string) $raw['comparison'] : '';
            if (!isset($comparisons[$comparison])) {
                $comparison = (string) array_key_first($comparisons);
            }

            $gate = (isset($raw['gate']) && $raw['gate'] === 'or') ? 'or' : 'and';
            $value = OsPlusDynamicPricingRulesHelper::sanitize_condition_value($target, $comparison, isset($raw['value']) ? $raw['value'] : '');

            return array(
                'id' => $id,
                'target' => $target,
                'comparison' => $comparison,
                'value' => $value,
                'gate' => $gate,
            );
        }

        /**
         * Get default rule properties
         */
        public static function get_default_rule()
        {
            return array(
                'id' => '',
                'name' => __('New Rule', 'latepoint-plus'),
                'enabled' => 'on',
                'modifier' => '+',
                'modifier_type' => 'fixed',
                'modifier_amount' => '0.00',
                'modifier_target' => 'booking',
                'modifier_multiplier' => '',
                'apply_to_full_amount' => 'on',
                'apply_to_deposit_amount' => 'off',
                'show_on_summary' => 'on',
                'show_modifier_on_summary' => 'on',
                'conditions' => array()
            );
        }
    }

endif;
