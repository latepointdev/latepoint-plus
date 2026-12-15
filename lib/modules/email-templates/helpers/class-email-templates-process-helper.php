<?php
/**
 * Email Templates module: workflow triggers, recipients and ready-made templates.
 *
 * Adds two workflow triggers:
 *   - "Event Date Starts": one email per registration PER DATE of the event (so a three-date
 *     event reminds on all three), timed from each date's start with the workflow's own
 *     "before / after" offset.
 *   - "Agent Daily Digest": once a day an agent gets today's and the coming week's bookings.
 *
 * It makes {{agent_*}} work in event emails (the event's organizer, or the admin when the
 * organizer is typed text with no email) and adds agent / organizer email templates.
 *
 * Nothing is sent until a workflow is created that uses these triggers or templates.
 */

if (!defined('ABSPATH')) {
    exit;
}

if (!class_exists('OsPlusEmailTemplatesProcessHelper')):

    class OsPlusEmailTemplatesProcessHelper
    {
        const EVENT_DATE_START = 'event_date_start';
        const AGENT_DIGEST = 'agent_daily_digest';
        const CRON_HOOK = 'latepoint_plus_email_templates_maintenance';
        const DIGEST_LAST_RUN_OPTION = 'latepoint_plus_agent_digest_last_run';
        const REMINDER_HORIZON_DAYS = 60;

        public static function init_hooks()
        {
            add_filter('latepoint_process_event_types', [__CLASS__, 'add_process_event_types']);
            add_filter('latepoint_process_event_names', [__CLASS__, 'add_process_event_names']);
            add_filter('latepoint_get_object_model_type_for_process', [__CLASS__, 'set_object_model_type'], 10, 3);
            add_filter('latepoint_get_event_time_utc_for_process', [__CLASS__, 'set_event_time_utc'], 10, 3);
            add_filter('latepoint_prepare_replacement_vars_from_data_objects', [__CLASS__, 'prepare_replacement_vars'], 11, 3);
            add_filter('latepoint_load_templates_for_action_type', [__CLASS__, 'add_templates'], 20, 3);
            add_filter('latepoint_should_run_process_job', [__CLASS__, 'maybe_veto_job'], 10, 2);

            // Schedule reminders as registrations arrive and when an event's dates change.
            add_action('latepoint_event_registration_created', [__CLASS__, 'handle_registration_created']);
            add_action('latepoint_event_saved', [__CLASS__, 'handle_event_saved']);

            add_action(self::CRON_HOOK, [__CLASS__, 'run_maintenance']);
            if (!wp_next_scheduled(self::CRON_HOOK)) {
                wp_schedule_event(time() + 600, 'hourly', self::CRON_HOOK);
            }
        }

        // -----------------------------------------------------------------
        // Trigger registration
        // -----------------------------------------------------------------

        public static function events_available()
        {
            return class_exists('OsEventDateModel') && class_exists('OsEventRegistrationModel');
        }

        public static function add_process_event_types($types)
        {
            if (self::events_available()) {
                $types[] = self::EVENT_DATE_START;
            }
            $types[] = self::AGENT_DIGEST;
            return $types;
        }

        public static function add_process_event_names($names)
        {
            if (self::events_available()) {
                $names[self::EVENT_DATE_START] = __('Event Date Starts (once per date)', 'latepoint-plus');
            }
            $names[self::AGENT_DIGEST] = __('Agent Daily Digest', 'latepoint-plus');
            return $names;
        }

        public static function set_object_model_type($type, $process, $objects)
        {
            if ($process->event_type === self::EVENT_DATE_START) {
                return 'event_registration';
            }
            if ($process->event_type === self::AGENT_DIGEST) {
                return 'agent';
            }
            return $type;
        }

        public static function set_event_time_utc($time, $process, $objects)
        {
            if ($process->event_type === self::AGENT_DIGEST) {
                return new OsWpDateTime('now', new DateTimeZone('UTC'));
            }
            return $time;
        }

        // -----------------------------------------------------------------
        // Replacement variables: the date a reminder is about, and the agent of an event
        // -----------------------------------------------------------------

        public static function prepare_replacement_vars($vars, $data_objects = [], $other_vars = [])
        {
            try {
                return self::prepare_replacement_vars_unsafe($vars, $data_objects);
            } catch (\Throwable $e) {
                OsPlusEmailTemplatesHelper::log_failure('replacement vars', $e);
                return $vars;
            }
        }

        private static function prepare_replacement_vars_unsafe($vars, $data_objects)
        {
            foreach ((array) $data_objects as $data_object) {
                if (($data_object['model'] ?? '') === 'event_date' && !empty($data_object['model_ready'])) {
                    $vars['event_date'] = $data_object['model_ready'];
                }
            }

            if (empty($vars['agent'])) {
                $event = OsPlusEmailTemplatesHelper::event_from_vars((array) $vars);
                if ($event && !empty($event->id)) {
                    $agent = self::agent_for_event($event);
                    if ($agent) {
                        $vars['agent'] = $agent;
                    }
                }
            }
            return $vars;
        }

        /**
         * The organizer as an agent object: the chosen LatePoint agent, or, for a typed
         * organizer, a stand-in with the typed name and email (the site admin's email when none
         * was typed) so {{agent_*}} and the recipient field always resolve.
         */
        public static function agent_for_event($event)
        {
            if (!empty($event->agent_id)) {
                $agent = $event->get_agent();
                if ($agent && !empty($agent->id)) {
                    return $agent;
                }
            }
            if (!class_exists('OsAgentModel')) {
                return null;
            }
            $name = (string) $event->get_meta_by_key('organizer_name', '');
            $email = OsPlusEmailTemplatesHelper::organizer_email($event);
            $stand_in = new OsAgentModel();
            $stand_in->first_name = $name !== '' ? $name : get_bloginfo('name');
            $stand_in->last_name = '';
            $stand_in->email = $email !== '' ? $email : get_option('admin_email');
            return $stand_in;
        }

        // -----------------------------------------------------------------
        // Ready-made templates (shown in the workflow "send email" template picker)
        // -----------------------------------------------------------------

        public static function add_templates($templates, $action_type, $wp_filesystem)
        {
            try {
                return self::add_templates_unsafe($templates, $action_type, $wp_filesystem);
            } catch (\Throwable $e) {
                OsPlusEmailTemplatesHelper::log_failure('templates', $e);
                return $templates;
            }
        }

        private static function add_templates_unsafe($templates, $action_type, $wp_filesystem)
        {
            if ($action_type !== 'send_email' || !is_object($wp_filesystem)) {
                return $templates;
            }
            $dir = LATEPOINT_PLUS_PLUGIN_PATH . 'lib/modules/email-templates/views/mailers/';
            $customer = '{{customer_full_name}} <{{customer_email}}>';
            $agent = '{{agent_full_name}} <{{agent_email}}>';

            $defs = [];
            if (self::events_available()) {
                $defs[] = ['plus_event_registration_created__all_dates__to_customer', 'customer', __('Event Registration Confirmation (all dates)', 'latepoint-plus'), $customer, __('Your registration for {{event_name}}', 'latepoint-plus'), 'customer/event_registration_all_dates.html'];
                $defs[] = ['plus_event_registration_created__to_agent', 'agent', __('New Event Registration (organizer)', 'latepoint-plus'), $agent, __('New registration: {{event_name}}', 'latepoint-plus'), 'agent/event_registration_created.html'];
                $defs[] = ['plus_event_registration_cancelled__to_agent', 'agent', __('Event Registration Cancelled (organizer)', 'latepoint-plus'), $agent, __('Registration cancelled: {{event_name}}', 'latepoint-plus'), 'agent/event_registration_cancelled.html'];
                $defs[] = ['plus_event_date_start__to_customer', 'customer', __('Event Reminder (per date)', 'latepoint-plus'), $customer, __('Reminder: {{event_name}}', 'latepoint-plus'), 'customer/event_date_reminder.html'];
                $defs[] = ['plus_event_date_start__to_agent', 'agent', __('Event Reminder (organizer, per date)', 'latepoint-plus'), $agent, __('Reminder: {{event_name}}', 'latepoint-plus'), 'agent/event_date_reminder.html'];
            }
            $defs[] = ['plus_agent_daily_digest__to_agent', 'agent', __('Daily Schedule Digest', 'latepoint-plus'), $agent, __('Your bookings today and this week', 'latepoint-plus'), 'agent/daily_digest.html'];

            foreach ($defs as $d) {
                $content = $wp_filesystem->get_contents($dir . $d[5]);
                if ($content === false || $content === '') {
                    continue;
                }
                $templates[] = [
                    'id' => $d[0],
                    'to_user_type' => $d[1],
                    'name' => $d[2],
                    'to_email' => $d[3],
                    'subject' => $d[4],
                    'content' => OsEmailHelper::get_email_layout($content),
                ];
            }
            return $templates;
        }

        // -----------------------------------------------------------------
        // Per-date reminders
        // -----------------------------------------------------------------

        public static function active_processes($event_type)
        {
            $found = (new OsProcessModel())->where(['event_type' => $event_type])->should_be_active()->get_results_as_models();
            return is_array($found) ? $found : [];
        }

        public static function confirmed_registrations_for_event($event_id)
        {
            $found = (new OsEventRegistrationModel())->where([
                'event_id' => $event_id,
                'status' => [LATEPOINT_EVENT_REGISTRATION_STATUS_CONFIRMED],
            ])->get_results_as_models();
            return is_array($found) ? $found : [];
        }

        public static function handle_registration_created($registration)
        {
            if (!self::events_available() || !is_object($registration) || empty($registration->event_id)) {
                return;
            }
            try {
                self::schedule_for_registration($registration);
            } catch (\Throwable $e) {
                OsPlusEmailTemplatesHelper::log_failure('scheduling reminders', $e);
            }
        }

        public static function handle_event_saved($event)
        {
            if (!self::events_available() || !is_object($event) || empty($event->id)) {
                return;
            }
            try {
                foreach (self::confirmed_registrations_for_event($event->id) as $registration) {
                    self::schedule_for_registration($registration);
                }
            } catch (\Throwable $e) {
                OsPlusEmailTemplatesHelper::log_failure('rescheduling reminders', $e);
            }
        }

        public static function schedule_for_registration($registration)
        {
            $processes = self::active_processes(self::EVENT_DATE_START);
            if (!$processes || $registration->status !== LATEPOINT_EVENT_REGISTRATION_STATUS_CONFIRMED) {
                return 0;
            }
            $event = $registration->get_event();
            if (!$event) {
                return 0;
            }
            $created = 0;
            foreach ($processes as $process) {
                $process->build_from_json();
                foreach (OsPlusEmailTemplatesHelper::event_dates($event) as $date) {
                    if (empty($date->id)) {
                        continue;
                    }
                    if (self::ensure_job($process, $registration, $date)) {
                        $created++;
                    }
                }
            }
            return $created;
        }

        /** UTC time a reminder for this date is due, or null. */
        public static function due_time($process, $date)
        {
            if (empty($date->start_datetime_utc)) {
                return null;
            }
            $due = new OsWpDateTime($date->start_datetime_utc, new DateTimeZone('UTC'));
            $modify_by = OsProcessJobsHelper::should_modify_event_time($process);
            if (!empty($modify_by)) {
                $due->modify($modify_by);
            }
            return $due;
        }

        /** True when the job already exists. A job is identified by process + registration + date. */
        public static function job_exists($process_id, $registration_id, $date_id)
        {
            $existing = (new OsProcessJobModel())->where([
                'process_id' => $process_id,
                'object_id' => $registration_id,
                'status' => LATEPOINT_JOB_STATUS_SCHEDULED,
            ])->get_results_as_models();
            foreach ((array) $existing as $job) {
                $settings = json_decode($job->settings, true);
                if ((int) ($settings['lp_event_date_id'] ?? 0) === (int) $date_id) {
                    return true;
                }
            }
            return false;
        }

        /** Creates the job for one (process, registration, date). Returns true when one was created. */
        public static function ensure_job($process, $registration, $date)
        {
            $due = self::due_time($process, $date);
            if (!$due) {
                return false;
            }
            $now = new OsWpDateTime('now', new DateTimeZone('UTC'));
            $buffered = clone $due;
            $buffered->modify('+5 minutes');
            if ($buffered < $now) {
                return false; // already past, nothing to remind about
            }
            if (self::job_exists($process->id, $registration->id, $date->id)) {
                return false;
            }
            $objects = [
                ['model' => 'event_registration', 'id' => $registration->id, 'model_ready' => $registration],
                ['model' => 'event_date', 'id' => $date->id, 'model_ready' => $date],
            ];
            if (!$process->check_if_objects_satisfy_trigger_conditions($objects)) {
                return false;
            }

            $job_settings = ['lp_event_date_id' => (int) $date->id, 'lp_event_date_start' => $date->start_datetime_utc];
            foreach ($process->actions as $action) {
                if ($action->status != LATEPOINT_STATUS_ACTIVE) {
                    continue;
                }
                $action->selected_data_objects = $objects;
                $action->prepare_data_for_run();
                $job_settings['action_info'][$action->id] = ['type' => $action->type];
                $job_settings['action_data'][$action->id] = $action->prepared_data_for_run;
            }

            $job = new OsProcessJobModel();
            $job->process_id = $process->id;
            $job->object_id = $registration->id;
            $job->object_model_type = 'event_registration';
            $job->to_run_after_utc = $due->format(LATEPOINT_DATETIME_DB_FORMAT);
            $job->status = LATEPOINT_JOB_STATUS_SCHEDULED;
            $job->settings = wp_json_encode($job_settings);
            $job->process_info = wp_json_encode($process->get_info());
            $job->save();

            // Due already (inside the 5 minute buffer): send now rather than waiting for cron.
            if ($due <= $now) {
                $job->run();
            }
            return true;
        }

        /**
         * Just before a reminder runs: skip it if the registration has since been cancelled,
         * or if the date moved (a new job for the new time is created by the next save or
         * maintenance run).
         */
        public static function maybe_veto_job($run_data, $job = null)
        {
            try {
                return self::maybe_veto_job_unsafe($run_data, $job);
            } catch (\Throwable $e) {
                OsPlusEmailTemplatesHelper::log_failure('job check', $e);
                return $run_data;
            }
        }

        private static function maybe_veto_job_unsafe($run_data, $job)
        {
            if (!is_object($job) || !method_exists($job, 'get_original_process_attribute')) {
                return $run_data;
            }
            if ($job->get_original_process_attribute('event_type') !== self::EVENT_DATE_START) {
                return $run_data;
            }
            $settings = json_decode($job->settings, true);
            $registration = new OsEventRegistrationModel($job->object_id);
            if (empty($registration->id) || $registration->status !== LATEPOINT_EVENT_REGISTRATION_STATUS_CONFIRMED) {
                return ['should_run' => false, 'reason' => __('Registration is no longer confirmed.', 'latepoint-plus')] + (array) $run_data;
            }
            $date = new OsEventDateModel((int) ($settings['lp_event_date_id'] ?? 0));
            if (empty($date->id) || $date->start_datetime_utc !== ($settings['lp_event_date_start'] ?? null)) {
                return ['should_run' => false, 'reason' => __('The event date was changed or removed.', 'latepoint-plus')] + (array) $run_data;
            }
            return $run_data;
        }

        // -----------------------------------------------------------------
        // Maintenance (hourly): backfill reminders, send the daily digest
        // -----------------------------------------------------------------

        public static function run_maintenance()
        {
            try {
                if (self::events_available()) {
                    self::reconcile_reminders();
                }
            } catch (\Throwable $e) {
                OsPlusEmailTemplatesHelper::log_failure('reminder maintenance', $e);
            }
            try {
                self::run_agent_digest();
            } catch (\Throwable $e) {
                OsPlusEmailTemplatesHelper::log_failure('daily digest', $e);
            }
        }

        /** Makes sure every confirmed registration has a job for each upcoming date. */
        public static function reconcile_reminders()
        {
            if (!self::active_processes(self::EVENT_DATE_START)) {
                return 0;
            }
            $from = gmdate('Y-m-d H:i:s', time() - DAY_IN_SECONDS);
            $to = gmdate('Y-m-d H:i:s', time() + self::REMINDER_HORIZON_DAYS * DAY_IN_SECONDS);
            $dates = (new OsEventDateModel())->where(['start_datetime_utc >=' => $from, 'start_datetime_utc <=' => $to])->get_results_as_models();
            $event_ids = [];
            foreach ((array) $dates as $date) {
                $event_ids[$date->event_id] = true;
            }
            $created = 0;
            foreach (array_keys($event_ids) as $event_id) {
                foreach (self::confirmed_registrations_for_event($event_id) as $registration) {
                    $created += self::schedule_for_registration($registration);
                }
            }
            return $created;
        }

        /** The hour of day (site time) the digest goes out. Filter: latepoint_plus_agent_digest_hour. */
        public static function digest_hour()
        {
            return (int) apply_filters('latepoint_plus_agent_digest_hour', 7);
        }

        public static function digest_is_due($hour_now, $today, $last_run_date)
        {
            return (int) $hour_now >= self::digest_hour() && $last_run_date !== $today;
        }

        public static function run_agent_digest()
        {
            $today = wp_date('Y-m-d');
            if (!self::digest_is_due((int) wp_date('G'), $today, get_option(self::DIGEST_LAST_RUN_OPTION, ''))) {
                return 0;
            }
            // Mark first, so an error part way through can never send a second digest today.
            update_option(self::DIGEST_LAST_RUN_OPTION, $today, false);

            $processes = self::active_processes(self::AGENT_DIGEST);
            if (!$processes || !class_exists('OsAgentModel')) {
                return 0;
            }
            $agents = (new OsAgentModel())->where(['status' => LATEPOINT_AGENT_STATUS_ACTIVE])->get_results_as_models();
            $from = OsPlusEmailTemplatesHelper::day_bounds_utc(0);
            $to = OsPlusEmailTemplatesHelper::day_bounds_utc(7);
            $sent = 0;
            foreach ((array) $agents as $agent) {
                if (!OsPlusEmailTemplatesHelper::agent_bookings($agent->id, $from, $to)) {
                    continue; // nothing to tell this agent
                }
                $objects = [['model' => 'agent', 'id' => $agent->id, 'model_ready' => $agent]];
                foreach ($processes as $process) {
                    $process->build_from_json();
                    OsProcessJobsHelper::create_jobs_for_process($process, $objects);
                    $sent++;
                }
            }
            return $sent;
        }
    }

endif;
