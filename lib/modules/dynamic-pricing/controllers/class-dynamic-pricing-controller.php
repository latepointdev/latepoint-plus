<?php
/**
 * Dynamic Pricing Admin Controller
 * 
 * Handles the settings page for dynamic pricing
 * 
 * NOTE: Class name must match LatePoint router convention
 * Route 'latepoint_plus_dynamic_pricing' -> OsLatepointPlusDynamicPricingController
 */

if (!defined('ABSPATH')) {
    exit;
}

if (!class_exists('OsLatepointPlusDynamicPricingController')):

    class OsLatepointPlusDynamicPricingController extends OsController
    {
        public function __construct()
        {
            parent::__construct();

            $this->views_folder = LATEPOINT_PLUS_PLUGIN_PATH . 'lib/modules/dynamic-pricing/views/';
            $this->vars['page_header'] = OsMenuHelper::get_menu_items_by_id('settings');
            $this->vars['breadcrumbs'][] = array(
                'label' => __('Dynamic Pricing', 'latepoint-plus'),
                'link' => OsRouterHelper::build_link(array('latepoint_plus_dynamic_pricing', 'settings'))
            );
        }

        /**
         * These screens decide what customers are charged, so they are for administrators:
         * WordPress administrators, or the LatePoint administrator role.
         */
        private function can_manage()
        {
            if (current_user_can('manage_options')) {
                return true;
            }
            return class_exists('OsAuthHelper') && method_exists('OsAuthHelper', 'is_admin_logged_in') && OsAuthHelper::is_admin_logged_in();
        }

        private function deny()
        {
            $this->send_json(array('status' => LATEPOINT_STATUS_ERROR, 'message' => __('You are not allowed to do this.', 'latepoint-plus')));
        }

        /**
         * Settings page
         */
        public function settings()
        {
            if (!$this->can_manage()) {
                wp_die(esc_html__('You are not allowed to access this page.', 'latepoint-plus'), '', array('response' => 403));
            }
            $this->vars['rules'] = OsPlusDynamicPricingHelper::get_rules();
            $this->format_render(__FUNCTION__);
        }

        /**
         * Save rules via AJAX
         */
        public function save_rules()
        {
            if (!$this->can_manage()) {
                $this->deny();
                return;
            }
            if (!isset($this->params['rules'])) {
                $this->send_json(array('status' => LATEPOINT_STATUS_ERROR, 'message' => __('No rules data received', 'latepoint-plus')));
                return;
            }

            // Every rule and condition is rebuilt from a whitelist (see sanitize_rule()):
            // nothing the browser sends is stored as it came.
            $raw_rules = is_array($this->params['rules']) ? $this->params['rules'] : array();
            $processed_rules = array();

            foreach ($raw_rules as $rule_id => $rule) {
                $clean = OsPlusDynamicPricingHelper::sanitize_rule($rule_id, $rule);
                if ($clean) {
                    $processed_rules[$clean['id']] = $clean;
                }
            }

            OsPlusDynamicPricingHelper::save_rules($processed_rules);

            $this->send_json(array(
                'status' => LATEPOINT_STATUS_SUCCESS,
                'message' => __('Rules saved successfully', 'latepoint-plus')
            ));
        }

        /**
         * Create new rule
         */
        public function new_rule()
        {
            if (!$this->can_manage()) {
                $this->deny();
                return;
            }
            $rule = OsPlusDynamicPricingHelper::get_default_rule();
            $rule['id'] = OsPlusDynamicPricingHelper::generate_rule_id();

            $this->vars['rule'] = $rule;
            $this->vars['is_new'] = true;

            $this->format_render('rule_form');
        }

        /**
         * Delete rule
         */
        public function delete_rule()
        {
            if (!$this->can_manage()) {
                $this->deny();
                return;
            }
            if (!isset($this->params['rule_id'])) {
                $this->send_json(array('status' => LATEPOINT_STATUS_ERROR, 'message' => __('No rule ID provided', 'latepoint-plus')));
                return;
            }

            OsPlusDynamicPricingHelper::delete_rule(preg_replace('/[^A-Za-z0-9_\\-]/', '', (string) $this->params['rule_id']));

            $this->send_json(array(
                'status' => LATEPOINT_STATUS_SUCCESS,
                'message' => __('Rule deleted successfully', 'latepoint-plus')
            ));
        }

        /**
         * Get new condition form
         */
        public function new_condition()
        {
            if (!$this->can_manage()) {
                $this->deny();
                return;
            }
            $rule_id = isset($this->params['rule_id']) ? preg_replace('/[^A-Za-z0-9_\\-]/', '', (string) $this->params['rule_id']) : '';
            $condition_id = 'cond_' . str_replace('.', '', uniqid('', true));

            // Use simplified condition format - agent as default target
            $condition = array(
                'id' => $condition_id,
                'target' => 'agent',
                'comparison' => 'is',
                'value' => '',
                'gate' => 'and'
            );

            $this->vars['rule_id'] = $rule_id;
            $this->vars['condition'] = $condition;
            $this->vars['condition_id'] = $condition_id;

            $this->format_render('condition_form');
        }

        /**
         * Refresh condition segments on target change (for simplified UI)
         */
        public function refresh_condition()
        {
            if (!$this->can_manage()) {
                $this->deny();
                return;
            }
            $clean_id = function ($v) {
                return preg_replace('/[^A-Za-z0-9_\\-]/', '', (string) $v);
            };
            $rule_id = isset($this->params['rule_id']) ? $clean_id($this->params['rule_id']) : '';
            $condition_id = isset($this->params['condition_id']) ? $clean_id($this->params['condition_id']) : '';

            // Target (and, when only the comparison changed, the comparison) must be ones we offer.
            $targets = OsPlusDynamicPricingRulesHelper::get_simple_condition_targets();
            $target = isset($this->params['target']) ? (string) $this->params['target'] : 'agent';
            if (!isset($targets[$target])) {
                $target = 'agent';
            }

            // Get comparison options for this target
            $comparison_options = OsPlusDynamicPricingRulesHelper::get_simple_comparison_options($target);
            $comparison = isset($this->params['comparison']) ? (string) $this->params['comparison'] : '';
            if (!isset($comparison_options[$comparison])) {
                $comparison = (string) array_key_first($comparison_options);
            }
            $gate = (isset($this->params['gate']) && $this->params['gate'] === 'or') ? 'or' : 'and';

            // Get value options for this target (agents, services, locations, etc.)
            $value_options = OsPlusDynamicPricingRulesHelper::get_value_options_for_target($target);

            // Build condition array
            $condition = array(
                'id' => $condition_id,
                'target' => $target,
                'comparison' => $comparison,
                'value' => '',
                'gate' => $gate
            );

            $this->vars['rule_id'] = $rule_id;
            $this->vars['condition'] = $condition;
            $this->vars['condition_id'] = $condition_id;
            $this->vars['comparison_options'] = $comparison_options;
            $this->vars['value_options'] = $value_options;

            // Render the complete condition item HTML
            ob_start();
            include(LATEPOINT_PLUS_PLUGIN_PATH . 'lib/modules/dynamic-pricing/views/condition_item.php');
            $html = ob_get_clean();

            $this->send_json(array(
                'status' => LATEPOINT_STATUS_SUCCESS,
                'html' => $html
            ));
        }
    }

endif;
