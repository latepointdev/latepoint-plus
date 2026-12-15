<?php
/**
 * Single Condition Item View - Simplified
 * 
 * Simple condition format: [Target] is [Value from dropdown]
 * e.g., "Agent is Bob" or "Location is Home"
 */
$condition_id = isset($condition['id']) ? $condition['id'] : 'cond_' . uniqid();
$target = isset($condition['target']) ? $condition['target'] : 'agent';
$comparison = isset($condition['comparison']) ? $condition['comparison'] : 'is';
$value = isset($condition['value']) ? $condition['value'] : '';
$gate = isset($condition['gate']) ? $condition['gate'] : 'and';

// Get actual items from database based on target type
$value_options = OsPlusDynamicPricingRulesHelper::get_value_options_for_target($target);
$comparison_options = OsPlusDynamicPricingRulesHelper::get_simple_comparison_options($target);
?>

<div class="os-form-block-condition os-form-block-condition-row"
    data-condition-id="<?php echo esc_attr($condition_id); ?>" data-rule-id="<?php echo esc_attr($rule_id); ?>">
    <button type="button" class="os-form-block-condition-remove"
        onclick="jQuery(this).closest('.os-form-block-condition').remove();">
        <i class="latepoint-icon latepoint-icon-cross"></i>
    </button>

    <div class="os-form-block-condition-gate-w">
        <?php echo OsFormHelper::select_field(
            "rules[{$rule_id}][conditions][{$condition_id}][gate]",
            false,
            array('and' => __('AND', 'latepoint-plus'), 'or' => __('OR', 'latepoint-plus')),
            $gate
        ); ?>
    </div>

    <div class="os-form-block-condition-target-w">
        <?php echo OsFormHelper::select_field(
            "rules[{$rule_id}][conditions][{$condition_id}][target]",
            false,
            OsPlusDynamicPricingRulesHelper::get_simple_condition_targets(),
            $target,
            array(
                'class' => 'os-form-block-condition-target',
                'data-rule-id' => $rule_id,
                'data-condition-id' => $condition_id
            )
        ); ?>
    </div>

    <div class="os-form-block-condition-comparison-w">
        <?php echo OsFormHelper::select_field(
            "rules[{$rule_id}][conditions][{$condition_id}][comparison]",
            false,
            $comparison_options,
            $comparison,
            array(
                'class' => 'os-form-block-condition-comparison',
                'data-rule-id' => $rule_id,
                'data-condition-id' => $condition_id
            )
        ); ?>
    </div>

    <div class="os-form-block-condition-value-w" data-target="<?php echo esc_attr($target); ?>">
        <?php
        $field_name = "rules[{$rule_id}][conditions][{$condition_id}][value]";

        // Special handling for different targets
        switch ($target) {
            case 'start_date':
            case 'end_date':
                // Date field with weekday selector for "is on a"
                if ($comparison === 'on_a' || $comparison === 'not_on_a') {
                    echo OsFormHelper::multi_select_field(
                        $field_name,
                        false,
                        OsPlusDynamicPricingRulesHelper::get_weekday_names(),
                        is_array($value) ? $value : explode(',', $value)
                    );
                } elseif ($comparison === 'between') {
                    $start = is_array($value) && isset($value['start']) ? $value['start'] : '';
                    $end = is_array($value) && isset($value['end']) ? $value['end'] : '';
                    ?>
                    <div class="os-date-range">
                        <?php echo OsFormHelper::text_field("{$field_name}[start]", __('Start', 'latepoint-plus'), $start, array('class' => 'os-datepicker', 'theme' => 'bordered')); ?>
                        <?php echo OsFormHelper::text_field("{$field_name}[end]", __('End', 'latepoint-plus'), $end, array('class' => 'os-datepicker', 'theme' => 'bordered')); ?>
                    </div>
                    <?php
                } else {
                    echo OsFormHelper::text_field($field_name, false, $value, array('class' => 'os-datepicker', 'theme' => 'bordered'));
                }
                break;

            case 'start_time':
            case 'end_time':
                // Time field
                if ($comparison === 'between') {
                    $start = is_array($value) && isset($value['start']) ? $value['start'] : 540;
                    $end = is_array($value) && isset($value['end']) ? $value['end'] : 1020;
                    ?>
                    <div class="os-time-range">
                        <?php echo OsFormHelper::time_field("{$field_name}[start]", __('Start', 'latepoint-plus'), $start, true); ?>
                        <?php echo OsFormHelper::time_field("{$field_name}[end]", __('End', 'latepoint-plus'), $end, true); ?>
                    </div>
                    <?php
                } else {
                    echo OsFormHelper::time_field($field_name, false, $value, true);
                }
                break;

            case 'total_attendees':
            case 'duration':
                // Numeric field
                echo OsFormHelper::text_field($field_name, false, $value, array('type' => 'number', 'theme' => 'bordered', 'min' => 0));
                break;

            default:
                // Dropdown of actual items (agents, services, locations, etc.)
                if (!empty($value_options)) {
                    echo OsFormHelper::select_field(
                        $field_name,
                        false,
                        $value_options,
                        $value,
                        array('class' => 'os-form-block-condition-value-select')
                    );
                } else {
                    echo '<span class="os-no-options">' . esc_html__('No options available', 'latepoint-plus') . '</span>';
                }
        }
        ?>
    </div>
</div>