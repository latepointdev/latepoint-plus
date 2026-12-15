<?php
/**
 * Dynamic Pricing Settings View
 */
$has_rules = !empty($rules);
?>
<div class="os-section-header">
    <h3><?php esc_html_e('Pricing Rules', 'latepoint-plus'); ?></h3>
    <a href="#" class="latepoint-btn latepoint-btn-primary latepoint-plus-add-rule-btn"
        data-os-action="<?php echo esc_attr(OsRouterHelper::build_route_name('latepoint_plus_dynamic_pricing', 'new_rule')); ?>"
        data-os-output-target=".latepoint-plus-pricing-rules-list" data-os-output-target-do="append"
        data-os-after-call="latepoint_plus_after_add_rule">
        <i class="latepoint-icon latepoint-icon-plus"></i>
        <span><?php esc_html_e('Add Rule', 'latepoint-plus'); ?></span>
    </a>
</div>

<div class="latepoint-message latepoint-message-subtle">
    <?php esc_html_e("Define rules that will modify booking prices based on conditions like date, time, service, agent, location and number of attendees.", 'latepoint-plus'); ?>
</div>

<form action=""
    data-os-action="<?php echo esc_attr(OsRouterHelper::build_route_name('latepoint_plus_dynamic_pricing', 'save_rules')); ?>"
    class="latepoint-plus-pricing-rules-form">

    <div class="latepoint-plus-pricing-rules-list os-form-blocks-w">
        <?php if ($has_rules): ?>
            <?php foreach ($rules as $rule_id => $rule): ?>
                <?php include(LATEPOINT_PLUS_PLUGIN_PATH . 'lib/modules/dynamic-pricing/views/rule_item.php'); ?>
            <?php endforeach; ?>
        <?php else: ?>
            <div class="os-form-blocks-placeholder">
                <div class="os-form-blocks-placeholder-icon"><i class="latepoint-icon latepoint-icon-dollar-sign"></i></div>
                <div class="os-form-blocks-placeholder-text">
                    <?php esc_html_e('No pricing rules defined yet. Click "Add Rule" to create your first dynamic pricing rule.', 'latepoint-plus'); ?>
                </div>
            </div>
        <?php endif; ?>
    </div>

    <div class="os-form-buttons latepoint-plus-save-rules-btn" style="<?php echo $has_rules ? '' : 'display:none;'; ?>">
        <button type="submit" class="latepoint-btn latepoint-btn-primary">
            <span><?php esc_html_e('Save Rules', 'latepoint-plus'); ?></span>
        </button>
    </div>
</form>