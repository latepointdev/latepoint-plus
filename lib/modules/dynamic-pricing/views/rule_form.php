<?php
/**
 * Rule Form View - for new rules and edit
 */
$rule = isset($rule) ? $rule : OsPlusDynamicPricingHelper::get_default_rule();
$is_new = isset($is_new) ? $is_new : false;
$rule_id = $rule['id'];

// Include the rule_item view
include(LATEPOINT_PLUS_PLUGIN_PATH . 'lib/modules/dynamic-pricing/views/rule_item.php');
