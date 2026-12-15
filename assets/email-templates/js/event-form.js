/*
 * LatePoint+ Email Templates: Location and Organizer switches on the event form.
 * Moves the controls printed by OsPlusEmailTemplatesEventFormHelper into core's
 * Location / Organizer row and moves core's own text fields into the "type my own" slot.
 * If anything is missing the core form is left untouched.
 */
(function ($) {
    'use strict';

    function place(which, coreFieldName, modeName) {
        var $template = $('#lp-plus-event-locorg-template [data-lp-plus-col="' + which + '"]');
        var $coreInput = $('input[name="' + coreFieldName + '"]').not($template.find('input'));
        if (!$template.length || !$coreInput.length) {
            return;
        }
        var $coreGroup = $coreInput.closest('.os-form-group');
        var $column = $coreInput.closest('[class*="os-col-"]');
        if (!$coreGroup.length || !$column.length) {
            return;
        }
        var $slot = $template.find('[data-lp-plus-typed-slot="' + which + '"]');
        // core's text field goes first in the slot, extras (organizer email) after it
        $slot.prepend($coreGroup);
        $column.empty().append($template.children());

        var $mode = $column.find('input[name="event[' + modeName + ']"]');
        var $select = $column.find('[id^="lpPlus"][id$="SelectWrap"]');
        function sync() {
            var on = $mode.val() === 'on';
            $select.toggle(on);
            $slot.toggle(!on);
        }
        $mode.on('change', sync);
        sync();
    }

    function init() {
        if (!$('#lp-plus-event-locorg-template').length) {
            return;
        }
        place('location', 'event[location_text]', 'lp_use_location_record');
        place('organizer', 'event[organizer_name]', 'lp_use_agent_record');
    }

    $(init);
})(jQuery);
