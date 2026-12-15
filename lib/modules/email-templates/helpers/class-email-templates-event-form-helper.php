<?php
/**
 * Email Templates module: Location and Organizer on the event form.
 *
 * LatePoint core 5.7 ships the event form with plain text fields for the location and the
 * organizer (stored as event meta). The columns for a real location and a real agent exist
 * but their dropdowns are switched off. This adds, for each of the two, a switch:
 *
 *   on  = choose from LatePoint's own locations / agents (saves location_id / agent_id)
 *   off = type your own text (core's field, plus an organizer email for the typed organizer)
 *
 * The controls are printed in a hidden template through latepoint_event_form_after and a small
 * script moves them into core's Location / Organizer row, moving core's own text fields into
 * the "type my own" slot. Without JavaScript core's form is left exactly as it is.
 *
 * Core shows the typed text in preference to the record, so whichever side is NOT chosen is
 * cleared when the event is saved. That keeps what the form shows, what emails say and what the
 * front end shows the same.
 */

if (!defined('ABSPATH')) {
    exit;
}

if (!class_exists('OsPlusEmailTemplatesEventFormHelper')):

    class OsPlusEmailTemplatesEventFormHelper
    {
        const FIELD_LOCATION_MODE = 'lp_use_location_record';
        const FIELD_ORGANIZER_MODE = 'lp_use_agent_record';

        public static function init_hooks()
        {
            add_action('latepoint_event_form_after', [__CLASS__, 'render_controls']);
            add_action('latepoint_event_created', [__CLASS__, 'apply_posted_choice']);
            add_action('latepoint_event_saved', [__CLASS__, 'apply_posted_choice']);
            add_action('latepoint_plus_enqueue_admin_assets', [__CLASS__, 'enqueue_assets']);
        }

        public static function enqueue_assets()
        {
            wp_enqueue_script(
                'latepoint-plus-event-form',
                LATEPOINT_PLUS_PLUGIN_URL . 'assets/email-templates/js/event-form.js',
                ['jquery'],
                LATEPOINT_PLUS_VERSION,
                true
            );
        }

        /** Which mode a stored event is in: true = a LatePoint record, false = typed text. */
        public static function location_uses_record($event, $has_locations = true)
        {
            if ($event->get_meta_by_key('location_text', '') !== '') {
                return false;
            }
            return !empty($event->location_id) || $has_locations;
        }

        public static function organizer_uses_record($event, $has_agents = true)
        {
            if ($event->get_meta_by_key('organizer_name', '') !== '') {
                return false;
            }
            return !empty($event->agent_id) || $has_agents;
        }

        public static function render_controls($event)
        {
            if (!class_exists('OsFormHelper') || !is_object($event)) {
                return;
            }
            $locations = class_exists('OsLocationHelper') ? OsLocationHelper::get_locations_list() : [];
            $agents = class_exists('OsAgentHelper') ? OsAgentHelper::get_agents_list() : [];

            $location_options = array_merge([['value' => '', 'label' => __('No location', 'latepoint-plus')]], $locations);
            $agent_options = array_merge([['value' => '', 'label' => __('No organizer', 'latepoint-plus')]], $agents);

            $use_location = self::location_uses_record($event, !empty($locations));
            $use_agent = self::organizer_uses_record($event, !empty($agents));
            ?>
            <div id="lp-plus-event-locorg-template" style="display:none;">
                <div data-lp-plus-col="location">
                    <?php
                    echo OsFormHelper::toggler_field(
                        'event[' . self::FIELD_LOCATION_MODE . ']',
                        __('Use a LatePoint location', 'latepoint-plus'),
                        $use_location,
                        'lpPlusLocationSelectWrap',
                        false,
                        ['sub_label' => __('Off: type your own location.', 'latepoint-plus')]
                    );
                    ?>
                    <div id="lpPlusLocationSelectWrap"<?php echo $use_location ? '' : ' style="display:none;"'; ?>>
                        <?php echo OsFormHelper::select_field('event[location_id]', __('Location', 'latepoint-plus'), $location_options, $event->location_id); ?>
                    </div>
                    <div data-lp-plus-typed-slot="location"<?php echo $use_location ? ' style="display:none;"' : ''; ?>></div>
                </div>
                <div data-lp-plus-col="organizer">
                    <?php
                    echo OsFormHelper::toggler_field(
                        'event[' . self::FIELD_ORGANIZER_MODE . ']',
                        __('Use a LatePoint agent as organizer', 'latepoint-plus'),
                        $use_agent,
                        'lpPlusOrganizerSelectWrap',
                        false,
                        ['sub_label' => __('Off: type your own organizer.', 'latepoint-plus')]
                    );
                    ?>
                    <div id="lpPlusOrganizerSelectWrap"<?php echo $use_agent ? '' : ' style="display:none;"'; ?>>
                        <?php echo OsFormHelper::select_field('event[agent_id]', __('Organizer', 'latepoint-plus'), $agent_options, $event->agent_id); ?>
                    </div>
                    <div data-lp-plus-typed-slot="organizer"<?php echo $use_agent ? ' style="display:none;"' : ''; ?>>
                        <div data-lp-plus-extra="organizer">
                            <?php echo OsFormHelper::text_field('event[organizer_email]', __('Organizer email', 'latepoint-plus'), $event->get_meta_by_key('organizer_email', ''), ['theme' => 'simple']); ?>
                        </div>
                    </div>
                </div>
            </div>
            <?php
        }

        /**
         * Runs after core has saved the event and its meta. Applies the chosen side and clears
         * the other so the typed text can never override a chosen record (or the reverse).
         */
        public static function apply_posted_choice($event)
        {
            try {
                self::apply_posted_choice_unsafe($event);
            } catch (\Throwable $e) {
                if (class_exists('OsPlusEmailTemplatesHelper')) {
                    OsPlusEmailTemplatesHelper::log_failure('event form', $e);
                }
            }
        }

        private static function apply_posted_choice_unsafe($event)
        {
            if (!is_object($event) || empty($event->id)) {
                return;
            }
            $posted = class_exists('OsParamsHelper') ? OsParamsHelper::get_param('event') : [];
            if (!is_array($posted)) {
                return;
            }
            $changes = self::plan_changes($posted);

            foreach ($changes['clear_columns'] as $column) {
                self::set_column($event, $column, 0);
            }
            foreach ($changes['meta'] as $key => $value) {
                $event->save_meta_by_key($key, $value);
            }
        }

        /**
         * Pure decision step (unit tested): from the posted form values, which columns to zero
         * and which meta to write. A form posted without the switches (an old page, another
         * client) changes nothing.
         *
         * @return array{clear_columns: string[], meta: array<string,string>}
         */
        public static function plan_changes(array $posted)
        {
            $plan = ['clear_columns' => [], 'meta' => []];

            if (array_key_exists(self::FIELD_LOCATION_MODE, $posted)) {
                if (self::is_on($posted[self::FIELD_LOCATION_MODE])) {
                    $plan['meta']['location_text'] = '';
                } else {
                    $plan['clear_columns'][] = 'location_id';
                }
            }

            if (array_key_exists(self::FIELD_ORGANIZER_MODE, $posted)) {
                if (self::is_on($posted[self::FIELD_ORGANIZER_MODE])) {
                    $plan['meta']['organizer_name'] = '';
                    $plan['meta']['organizer_email'] = '';
                } else {
                    $plan['clear_columns'][] = 'agent_id';
                    $plan['meta']['organizer_email'] = isset($posted['organizer_email']) ? sanitize_email($posted['organizer_email']) : '';
                }
            }

            return $plan;
        }

        private static function is_on($value)
        {
            if (class_exists('OsUtilHelper') && method_exists('OsUtilHelper', 'is_on')) {
                return OsUtilHelper::is_on($value);
            }
            return $value === 'on' || $value === true || $value === 1 || $value === '1';
        }

        private static function set_column($event, $column, $value)
        {
            global $wpdb;
            if (isset($wpdb) && !empty($event->table_name)) {
                $wpdb->update($event->table_name, [$column => $value], ['id' => $event->id]);
            }
            $event->$column = $value;
        }
    }

endif;
