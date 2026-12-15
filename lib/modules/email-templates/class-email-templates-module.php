<?php
/**
 * Email Templates Module
 *
 * More smart variables and templates for LatePoint emails:
 *  - every date of an event, not just the start,
 *  - more agent variables, agent / organizer templates, and an agent daily digest,
 *  - course session lists,
 *  - a per-date event reminder trigger,
 *  - a Location / Organizer switch on the event form (choose from LatePoint or type your own),
 *  - your own title and description for the event customers add to their calendar.
 */

if (!defined('ABSPATH')) {
    exit;
}

if (!class_exists('OsPlusEmailTemplatesModule')):

    class OsPlusEmailTemplatesModule extends OsPlusModuleBase
    {
        protected static $module_name = 'email-templates';
        protected static $module_version = '1.0.0';

        public static function init()
        {
            $base = LATEPOINT_PLUS_PLUGIN_PATH . 'lib/modules/email-templates/helpers/';
            require_once $base . 'class-email-templates-helper.php';
            require_once $base . 'class-email-templates-process-helper.php';
            require_once $base . 'class-email-templates-event-form-helper.php';
            require_once $base . 'class-email-templates-calendar-helper.php';

            // Variables. LatePoint's own event variables run at priority 10; ours follow.
            add_filter('latepoint_replace_all_vars_in_template', ['OsPlusEmailTemplatesHelper', 'replace_event_vars'], 11, 3);
            add_filter('latepoint_replace_all_vars_in_template', ['OsPlusEmailTemplatesHelper', 'replace_course_vars'], 12, 3);
            add_filter('latepoint_replace_agent_vars', ['OsPlusEmailTemplatesHelper', 'replace_agent_vars'], 10, 3);
            add_action('latepoint_available_vars_after', ['OsPlusEmailTemplatesHelper', 'output_available_vars'], 20);

            // Triggers, recipients, templates, reminders, digest.
            OsPlusEmailTemplatesProcessHelper::init_hooks();

            // Event form: Location / Organizer switches.
            OsPlusEmailTemplatesEventFormHelper::init_hooks();

            // Title and description of the event customers add to their calendar.
            OsPlusEmailTemplatesCalendarHelper::init_hooks();
        }
    }

endif;
