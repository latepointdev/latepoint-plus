/**
 * Dynamic Pricing Admin JavaScript
 */
(function ($) {
    'use strict';

    // Initialize on document ready
    $(document).ready(function () {
        initDynamicPricing();
    });

    // Re-initialize on AJAX content loaded
    $(document).on('latepoint:ajaxContentLoaded', function () {
        initDynamicPricing();
    });

    function initDynamicPricing() {
        // Update rule name in header when typing
        $(document).off('input.dpRuleName').on('input.dpRuleName', '.latepoint-plus-pricing-rules-form input[name*="[name]"]', function () {
            var $block = $(this).closest('.os-form-block');
            var newName = $(this).val() || 'New Rule';
            $block.find('.os-form-block-name').text(newName);
        });

        // Update modifier badge when changed
        $(document).off('change.dpModifierBadge').on('change.dpModifierBadge input.dpModifierBadge', '.latepoint-plus-pricing-rules-form select[name*="[modifier]"], .latepoint-plus-pricing-rules-form input[name*="[modifier_amount]"], .latepoint-plus-pricing-rules-form select[name*="[modifier_type]"]', function () {
            var $block = $(this).closest('.os-form-block');
            var modifier = $block.find('select[name*="[modifier]"]').val() || '+';
            var amount = $block.find('input[name*="[modifier_amount]"]').val() || '0';
            var type = $block.find('select[name*="[modifier_type]"]').val() || 'fixed';

            var num = parseFloat(String(amount).replace(/[^0-9.]/g, '')) || 0;
            var label = modifier + (type === 'percent' ? num + '%' : num.toFixed(2));
            $block.find('.os-form-block-type').text(label);
        });

        // Toggle modifier type mask class
        $(document).off('change.dpModifier').on('change.dpModifier', '.latepoint-plus-pricing-rules-form select[name*="[modifier_type]"]', function () {
            var $block = $(this).closest('.os-form-block');
            var $amountField = $block.find('input[name*="[modifier_amount]"]');

            if ($(this).val() === 'percent') {
                $amountField.removeClass('os-mask-money').addClass('os-mask-percent');
            } else {
                $amountField.removeClass('os-mask-percent').addClass('os-mask-money');
            }
        });

        // When the target or the comparison of a condition changes, rebuild that row: the value
        // field depends on both (a weekday picker, a date range, a time, a number or a list).
        $(document).off('change.dpCondition').on('change.dpCondition', '.os-form-block-condition-row .os-form-block-condition-target-w select, .os-form-block-condition-row .os-form-block-condition-comparison-w select', function () {
            var $conditionRow = $(this).closest('.os-form-block-condition-row');
            var ruleId = $conditionRow.attr('data-rule-id');
            var conditionId = $conditionRow.attr('data-condition-id');
            var changedTarget = $(this).closest('.os-form-block-condition-target-w').length > 0;

            var target = $conditionRow.find('.os-form-block-condition-target-w select').val();
            var comparison = changedTarget ? '' : $conditionRow.find('.os-form-block-condition-comparison-w select').val();
            var gate = $conditionRow.find('.os-form-block-condition-gate-w select').val();

            $conditionRow.addClass('lpdp-is-loading');

            $.ajax({
                url: latepoint_helper.ajaxurl,
                type: 'POST',
                dataType: 'json',
                data: {
                    action: 'latepoint_route_call',
                    route_name: 'latepoint_plus_dynamic_pricing__refresh_condition',
                    rule_id: ruleId,
                    condition_id: conditionId,
                    target: target,
                    comparison: comparison,
                    gate: gate
                },
                success: function (response) {
                    if (response && response.status === 'success' && response.html) {
                        $conditionRow.replaceWith(response.html);
                    } else {
                        $conditionRow.removeClass('lpdp-is-loading');
                    }
                },
                error: function () {
                    $conditionRow.removeClass('lpdp-is-loading');
                }
            });
        });
    }

    // Price check: ask the server what an imaginary booking would cost.
    $(document).on('click', '.lpdp-preview-btn', function () {
        var $box = $(this).closest('.lpdp-preview');
        var $result = $box.find('.lpdp-preview-result').empty();
        var $button = $(this).addClass('os-loading').prop('disabled', true);

        $.ajax({
            url: latepoint_helper.ajaxurl,
            type: 'POST',
            dataType: 'json',
            data: {
                action: 'latepoint_route_call',
                route_name: $box.data('route'),
                return_format: 'json',
                params: $.param({
                    service_id: $box.find('[name="lpdp_service_id"]').val(),
                    agent_id: $box.find('[name="lpdp_agent_id"]').val(),
                    location_id: $box.find('[name="lpdp_location_id"]').val(),
                    date: $box.find('#lpdp_date').val(),
                    time: $box.find('#lpdp_time').val(),
                    attendees: $box.find('#lpdp_attendees').val()
                })
            }
        }).done(function (r) {
            if (!r || r.status !== 'success') {
                $result.append($('<div class="latepoint-message latepoint-message-error">').text((r && r.message) || $box.data('label-error')));
                return;
            }
            var $table = $('<table class="os-table lpdp-preview-table">');
            var row = function (label, value, strong) {
                var $tr = $('<tr>').append($('<td>').text(label), $('<td class="lpdp-num">').text(value));
                if (strong) { $tr.addClass('lpdp-total'); }
                $table.append($tr);
            };
            row($box.data('label-base'), r.base);
            $.each(r.lines, function (i, line) { row(line.name, line.amount); });
            row($box.data('label-total'), r.total, true);
            $result.append($table);
            if (r.note) {
                $result.append($('<p class="lpdp-preview-note">').text(r.note));
            }
        }).fail(function () {
            $result.append($('<div class="latepoint-message latepoint-message-error">').text($box.data('label-error')));
        }).always(function () {
            $button.removeClass('os-loading').prop('disabled', false);
        });
    });

    // Called after a new rule is added via AJAX
    window.latepoint_plus_after_add_rule = function (response, $button) {
        // Remove placeholder if it exists
        $('.latepoint-plus-pricing-rules-list .os-form-blocks-placeholder').remove();

        // Show save button
        $('.latepoint-plus-save-rules-btn').show();

        // Expand the newly added rule (last one)
        var $newRule = $('.latepoint-plus-pricing-rules-list .os-form-block').last();
        $newRule.addClass('is-expanded');

        // Scroll to new rule
        if ($newRule.length) {
            $('html, body').animate({
                scrollTop: $newRule.offset().top - 100
            }, 300);
        }
    };

    // Remove rule callback - called after successful delete
    window.latepoint_plus_remove_rule = function (response, $button) {
        if (response.status === 'success') {
            $button.closest('.os-form-block').slideUp(300, function () {
                $(this).remove();

                // Show placeholder if no rules left
                if ($('.latepoint-plus-pricing-rules-list .os-form-block').length === 0) {
                    $('.latepoint-plus-pricing-rules-list').html(
                        '<div class="os-form-blocks-placeholder">' +
                        '<div class="os-form-blocks-placeholder-icon"><i class="latepoint-icon latepoint-icon-dollar-sign"></i></div>' +
                        '<div class="os-form-blocks-placeholder-text">No pricing rules defined yet. Click "Add Rule" to create your first dynamic pricing rule.</div>' +
                        '</div>'
                    );
                    $('.latepoint-plus-save-rules-btn').hide();
                }
            });
        }
    };

})(jQuery);
