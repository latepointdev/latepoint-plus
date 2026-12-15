<?php
/**
 * Single Rule Item View
 */
$rule_id = isset($rule['id']) ? $rule['id'] : 'rule_' . uniqid();
$rule_name = isset($rule['name']) ? $rule['name'] : __('New Rule', 'latepoint-plus');
$enabled = isset($rule['enabled']) && $rule['enabled'] === 'on';
$modifier = isset($rule['modifier']) ? $rule['modifier'] : '+';
$modifier_type = isset($rule['modifier_type']) ? $rule['modifier_type'] : 'fixed';
$modifier_amount = isset($rule['modifier_amount']) ? $rule['modifier_amount'] : '0.00';
$modifier_target = isset($rule['modifier_target']) ? $rule['modifier_target'] : 'booking';
$conditions = isset($rule['conditions']) ? $rule['conditions'] : array();

// New rules should be expanded by default
$is_new_rule = isset($is_new) && $is_new;
$expanded_class = $is_new_rule ? 'is-expanded' : '';
?>

<div class="os-form-block <?php echo $enabled ? '' : 'is-disabled'; ?> <?php echo $expanded_class; ?>"
    data-rule-id="<?php echo esc_attr($rule_id); ?>">
    <div class="os-form-block-header"
        onclick="if(!event.target.closest('.os-form-block-toggle, .os-toggler')){this.closest('.os-form-block').classList.toggle('is-expanded');}">
        <div class="os-form-block-drag-handle">
            <i class="latepoint-icon latepoint-icon-menu"></i>
        </div>
        <div class="os-form-block-name">
            <?php echo esc_html($rule_name); ?>
        </div>
        <div class="os-form-block-type">
            <?php
            $type_label = $modifier . ($modifier_type === 'percent' ? floatval($modifier_amount) . '%' : OsMoneyHelper::format_price(floatval($modifier_amount), true, false));
            echo esc_html($type_label);
            ?>
        </div>
        <div class="os-form-block-toggle">
            <?php echo OsFormHelper::toggler_field("rules[{$rule_id}][enabled]", false, $enabled); ?>
        </div>
        <button class="os-form-block-expand-toggle" type="button">
            <i class="latepoint-icon latepoint-icon-chevron-down"></i>
        </button>
    </div>

    <div class="os-form-block-content">
        <input type="hidden" name="rules[<?php echo esc_attr($rule_id); ?>][id]"
            value="<?php echo esc_attr($rule_id); ?>">

        <div class="sub-section-row">
            <div class="sub-section-label">
                <h3><?php esc_html_e('Rule Name', 'latepoint-plus'); ?></h3>
            </div>
            <div class="sub-section-content">
                <?php echo OsFormHelper::text_field("rules[{$rule_id}][name]", false, $rule_name); ?>
            </div>
        </div>

        <div class="sub-section-row">
            <div class="sub-section-label">
                <h3><?php esc_html_e('Modifier', 'latepoint-plus'); ?></h3>
            </div>
            <div class="sub-section-content">
                <div class="os-row">
                    <div class="os-col-lg-4">
                        <?php echo OsFormHelper::select_field(
                            "rules[{$rule_id}][modifier]",
                            false,
                            OsPlusDynamicPricingRulesHelper::get_modifiers(),
                            $modifier
                        ); ?>
                    </div>
                    <div class="os-col-lg-4">
                        <?php echo OsFormHelper::text_field(
                            "rules[{$rule_id}][modifier_amount]",
                            __('Amount', 'latepoint-plus'),
                            $modifier_amount,
                            array('class' => $modifier_type === 'percent' ? 'os-mask-percent' : 'os-mask-money')
                        ); ?>
                    </div>
                    <div class="os-col-lg-4">
                        <?php echo OsFormHelper::select_field(
                            "rules[{$rule_id}][modifier_type]",
                            false,
                            OsPlusDynamicPricingRulesHelper::get_modifier_types(),
                            $modifier_type
                        ); ?>
                    </div>
                </div>
                <div class="os-row mt-2">
                    <div class="os-col-lg-4">
                        <?php echo OsFormHelper::select_field(
                            "rules[{$rule_id}][modifier_target]",
                            __('Apply to', 'latepoint-plus'),
                            OsPlusDynamicPricingRulesHelper::get_modifier_targets(),
                            $modifier_target
                        ); ?>
                    </div>
                    <div class="os-col-lg-4">
                        <?php echo OsFormHelper::select_field(
                            "rules[{$rule_id}][modifier_multiplier]",
                            __('Multiply', 'latepoint-plus'),
                            array('' => __('Once per booking', 'latepoint-plus'), 'booking__total_attendies' => __('Per attendee', 'latepoint-plus')),
                            isset($rule['modifier_multiplier']) ? $rule['modifier_multiplier'] : ''
                        ); ?>
                    </div>
                </div>
                <div class="os-row mt-2">
                    <div class="os-col-lg-4">
                        <?php echo OsFormHelper::toggler_field(
                            "rules[{$rule_id}][apply_to_full_amount]",
                            __('Apply to full amount', 'latepoint-plus'),
                            isset($rule['apply_to_full_amount']) && $rule['apply_to_full_amount'] === 'on'
                        ); ?>
                    </div>
                    <div class="os-col-lg-4">
                        <?php echo OsFormHelper::toggler_field(
                            "rules[{$rule_id}][apply_to_deposit_amount]",
                            __('Apply to deposit', 'latepoint-plus'),
                            isset($rule['apply_to_deposit_amount']) && $rule['apply_to_deposit_amount'] === 'on'
                        ); ?>
                    </div>
                </div>
            </div>
        </div>

        <div class="sub-section-row">
            <div class="sub-section-label">
                <h3><?php esc_html_e('Conditions', 'latepoint-plus'); ?></h3>
            </div>
            <div class="sub-section-content">
                <p class="description"><?php esc_html_e('A percentage is a percentage of the service price. With no conditions the rule applies to every booking. Conditions are checked from top to bottom, each one joined to the result so far by its AND / OR.', 'latepoint-plus'); ?></p>
                <div class="os-form-block-conditions" data-rule-id="<?php echo esc_attr($rule_id); ?>">
                    <?php if (!empty($conditions)): ?>
                        <?php foreach ($conditions as $condition_id => $condition): ?>
                            <?php include(LATEPOINT_PLUS_PLUGIN_PATH . 'lib/modules/dynamic-pricing/views/condition_item.php'); ?>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
                <a href="#" class="latepoint-btn latepoint-btn-outline latepoint-btn-sm"
                    data-os-action="<?php echo esc_attr(OsRouterHelper::build_route_name('latepoint_plus_dynamic_pricing', 'new_condition')); ?>"
                    data-os-params="rule_id=<?php echo esc_attr($rule_id); ?>"
                    data-os-output-target=".os-form-block-conditions[data-rule-id='<?php echo esc_attr($rule_id); ?>']"
                    data-os-output-target-do="append">
                    <i class="latepoint-icon latepoint-icon-plus"></i>
                    <span><?php esc_html_e('Add Condition', 'latepoint-plus'); ?></span>
                </a>
            </div>
        </div>

        <div class="sub-section-row">
            <div class="sub-section-label">
                <h3><?php esc_html_e('Display', 'latepoint-plus'); ?></h3>
            </div>
            <div class="sub-section-content">
                <div class="os-row">
                    <div class="os-col-lg-6">
                        <?php echo OsFormHelper::toggler_field(
                            "rules[{$rule_id}][show_on_summary]",
                            __('Show on booking summary', 'latepoint-plus'),
                            isset($rule['show_on_summary']) ? $rule['show_on_summary'] === 'on' : true
                        ); ?>
                    </div>
                    <div class="os-col-lg-6">
                        <?php echo OsFormHelper::toggler_field(
                            "rules[{$rule_id}][show_modifier_on_summary]",
                            __('Show modifier value', 'latepoint-plus'),
                            isset($rule['show_modifier_on_summary']) ? $rule['show_modifier_on_summary'] === 'on' : true
                        ); ?>
                    </div>
                </div>
            </div>
        </div>

        <div class="os-form-block-buttons">
            <a href="#" class="latepoint-btn latepoint-btn-danger latepoint-btn-sm"
                data-os-action="<?php echo esc_attr(OsRouterHelper::build_route_name('latepoint_plus_dynamic_pricing', 'delete_rule')); ?>"
                data-os-params="rule_id=<?php echo esc_attr($rule_id); ?>"
                data-os-after-call="latepoint_plus_remove_rule"
                data-os-prompt="<?php esc_attr_e('Are you sure you want to delete this rule?', 'latepoint-plus'); ?>">
                <i class="latepoint-icon latepoint-icon-trash-2"></i>
                <span><?php esc_html_e('Delete Rule', 'latepoint-plus'); ?></span>
            </a>
        </div>
    </div>
</div>