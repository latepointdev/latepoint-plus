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
    <?php esc_html_e('Example for a time-based discount: set the modifier to a minus percentage (for example -5%) and add the condition "Booking Time is between 09:00 and 12:00".', 'latepoint-plus'); ?>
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

<?php
$lpdp_services = array();
foreach ((new OsServiceModel())->get_results_as_models() as $lpdp_service) {
    $lpdp_services[] = array('value' => $lpdp_service->id, 'label' => $lpdp_service->name);
}
$lpdp_agents = array();
foreach ((new OsAgentModel())->get_results_as_models() as $lpdp_agent) {
    $lpdp_agents[] = array('value' => $lpdp_agent->id, 'label' => $lpdp_agent->full_name);
}
$lpdp_locations = array();
foreach ((new OsLocationModel())->get_results_as_models() as $lpdp_location) {
    $lpdp_locations[] = array('value' => $lpdp_location->id, 'label' => $lpdp_location->name);
}
?>

<div class="white-box os-mt-3 lpdp-preview" data-route="<?php echo esc_attr(OsRouterHelper::build_route_name('latepoint_plus_dynamic_pricing', 'preview')); ?>"
    data-label-base="<?php esc_attr_e('Service price', 'latepoint-plus'); ?>"
    data-label-total="<?php esc_attr_e('Price for this booking', 'latepoint-plus'); ?>"
    data-label-error="<?php esc_attr_e('Could not work out the price. Please try again.', 'latepoint-plus'); ?>">
    <div class="white-box-header">
        <div class="os-form-sub-header">
            <h3><?php esc_html_e('Price check', 'latepoint-plus'); ?></h3>
        </div>
    </div>
    <div class="white-box-content">
        <p><?php esc_html_e('Pick a service and a day and time to see which saved rules apply and what the customer would pay, before taxes, extras and coupons.', 'latepoint-plus'); ?></p>
        <div class="os-row">
            <div class="os-col-lg-4"><?php echo OsFormHelper::select_field('lpdp_service_id', __('Service', 'latepoint-plus'), $lpdp_services, '', array('placeholder' => __('Choose a service', 'latepoint-plus'))); ?></div>
            <div class="os-col-lg-4"><?php echo OsFormHelper::select_field('lpdp_agent_id', __('Agent', 'latepoint-plus'), $lpdp_agents, '', array('placeholder' => __('Any agent', 'latepoint-plus'))); ?></div>
            <div class="os-col-lg-4"><?php echo OsFormHelper::select_field('lpdp_location_id', __('Location', 'latepoint-plus'), $lpdp_locations, '', array('placeholder' => __('Any location', 'latepoint-plus'))); ?></div>
        </div>
        <div class="os-row">
            <div class="os-col-lg-4"><div class="os-form-group os-form-textfield-group"><label for="lpdp_date"><?php esc_html_e('Date', 'latepoint-plus'); ?></label><input type="date" id="lpdp_date" class="os-form-control"></div></div>
            <div class="os-col-lg-4"><div class="os-form-group os-form-textfield-group"><label for="lpdp_time"><?php esc_html_e('Start time', 'latepoint-plus'); ?></label><input type="time" id="lpdp_time" class="os-form-control"></div></div>
            <div class="os-col-lg-4"><div class="os-form-group os-form-textfield-group"><label for="lpdp_attendees"><?php esc_html_e('Attendees', 'latepoint-plus'); ?></label><input type="number" id="lpdp_attendees" class="os-form-control" min="1" max="500" value="1"></div></div>
        </div>
        <button type="button" class="latepoint-btn latepoint-btn-primary lpdp-preview-btn"><span><?php esc_html_e('Check price', 'latepoint-plus'); ?></span></button>
        <div class="lpdp-preview-result os-mt-2" aria-live="polite"></div>
    </div>
</div>

<div class="white-box os-mt-3">
    <div class="white-box-header">
        <div class="os-form-sub-header">
            <h3><?php esc_html_e('Options', 'latepoint-plus'); ?></h3>
        </div>
    </div>
    <div class="white-box-content">
        <form data-os-action="<?php echo esc_attr(OsRouterHelper::build_route_name('latepoint_plus_dynamic_pricing', 'save_options')); ?>">
            <?php echo OsFormHelper::toggler_field('show_from_price', __('Show a "From" price on the service step', 'latepoint-plus'), OsPlusDynamicPricingPreviewHelper::is_from_price_on(), false, false, array('sub_label' => __('When a discount rule can lower a service\'s price, the service list shows the lowest price a customer can get.', 'latepoint-plus'))); ?>
            <div class="os-form-buttons">
                <button type="submit" class="latepoint-btn latepoint-btn-primary"><span><?php esc_html_e('Save', 'latepoint-plus'); ?></span></button>
            </div>
        </form>
    </div>
</div>
