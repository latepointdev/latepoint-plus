<?php
/**
 * Email Templates module: smart variables.
 *
 * Adds email variables LatePoint does not have:
 *   - every date of an event (list, count, first / last / next, end date and time),
 *   - extra agent variables (title, bio, services, today's and upcoming bookings),
 *   - every session of a course.
 *
 * Everything hooks into LatePoint's own replacement filters, so the variables work in any
 * workflow email that has the matching object. Values are escaped, and "{{" in a value is
 * neutralised the same way LatePoint does it, so a value can never become a variable.
 */

if (!defined('ABSPATH')) {
    exit;
}

if (!class_exists('OsPlusEmailTemplatesHelper')):

    class OsPlusEmailTemplatesHelper
    {
        /** Variables this module provides, grouped. Used by the listing panel and the tests. */
        public static function event_variable_codes()
        {
            return [
                '{{event_dates_list}}' => __('All Dates (list)', 'latepoint-plus'),
                '{{event_dates_text}}' => __('All Dates (one line)', 'latepoint-plus'),
                '{{event_date_count}}' => __('Number of Dates', 'latepoint-plus'),
                '{{event_first_date}}' => __('First Date', 'latepoint-plus'),
                '{{event_last_date}}' => __('Last Date', 'latepoint-plus'),
                '{{event_end_date}}' => __('End Date', 'latepoint-plus'),
                '{{event_end_time}}' => __('End Time (last date)', 'latepoint-plus'),
                '{{event_next_date}}' => __('Next Date (date and time)', 'latepoint-plus'),
                '{{event_this_date}}' => __('This Date (reminders: the date being reminded about)', 'latepoint-plus'),
                '{{event_summary}}' => __('Summary', 'latepoint-plus'),
                '{{event_location_address}}' => __('Location Address', 'latepoint-plus'),
                '{{event_online_url}}' => __('Online Meeting URL', 'latepoint-plus'),
                '{{event_organizer_email}}' => __('Organizer Email', 'latepoint-plus'),
            ];
        }

        public static function agent_variable_codes()
        {
            return [
                '{{agent_title}}' => __('Title', 'latepoint-plus'),
                '{{agent_bio}}' => __('Bio', 'latepoint-plus'),
                '{{agent_avatar_url}}' => __('Avatar Image URL', 'latepoint-plus'),
                '{{agent_services}}' => __('Services (comma separated)', 'latepoint-plus'),
                '{{agent_todays_bookings}}' => __("Today's Bookings (list)", 'latepoint-plus'),
                '{{agent_todays_bookings_count}}' => __("Number of Today's Bookings", 'latepoint-plus'),
                '{{agent_upcoming_bookings}}' => __('Next 7 Days of Bookings (list)', 'latepoint-plus'),
                '{{agent_upcoming_bookings_count}}' => __('Number of Bookings in the Next 7 Days', 'latepoint-plus'),
            ];
        }

        public static function course_variable_codes()
        {
            return [
                '{{course_sessions_list}}' => __('All Sessions (list)', 'latepoint-plus'),
                '{{course_session_count}}' => __('Number of Sessions', 'latepoint-plus'),
                '{{course_first_session}}' => __('First Session', 'latepoint-plus'),
                '{{course_last_session}}' => __('Last Session', 'latepoint-plus'),
                '{{course_next_session}}' => __('Next Session', 'latepoint-plus'),
            ];
        }

        // -----------------------------------------------------------------
        // Small formatting helpers (all return plain, unescaped strings)
        // -----------------------------------------------------------------

        public static function site_timezone_name()
        {
            if (class_exists('OsTimeHelper') && method_exists('OsTimeHelper', 'get_wp_timezone_name')) {
                return OsTimeHelper::get_wp_timezone_name();
            }
            return function_exists('wp_timezone_string') ? wp_timezone_string() : 'UTC';
        }

        /** A UTC "Y-m-d H:i:s" value as a readable date in the site timezone. */
        public static function format_date_utc($utc)
        {
            if (empty($utc)) {
                return '';
            }
            $format = class_exists('OsSettingsHelper') ? OsSettingsHelper::get_readable_date_format() : 'M j, Y';
            $out = OsTimeHelper::date_from_db($utc, $format, self::site_timezone_name());
            return class_exists('OsUtilHelper') ? OsUtilHelper::translate_months($out) : $out;
        }

        /** A UTC "Y-m-d H:i:s" value as a time in the site timezone. */
        public static function format_time_utc($utc)
        {
            if (empty($utc)) {
                return '';
            }
            return OsTimeHelper::date_from_db($utc, get_option('time_format', 'g:i a'), self::site_timezone_name());
        }

        /** "Aug 1 - 5, 2026, 9:00 am - 5:00 pm" for one stored date range. */
        public static function describe_event_date($date)
        {
            $day = $date->get_formatted_date_range();
            $time = $date->get_formatted_time_range();
            return trim($day . ($time !== '' ? ', ' . $time : ''), ', ');
        }

        /**
         * The date ranges of an event, earliest first. Events saved before date rows existed
         * fall back to the single start and end stored on the event itself.
         *
         * @return array of OsEventDateModel-like objects (get_formatted_date_range / _time_range)
         */
        public static function event_dates($event)
        {
            $dates = $event->get_dates();
            if (!empty($dates)) {
                return array_values($dates);
            }
            if (!empty($event->start_datetime_utc) && class_exists('OsEventDateModel')) {
                $date = new OsEventDateModel();
                $date->event_id = $event->id;
                $date->start_datetime_utc = $event->start_datetime_utc;
                $date->end_datetime_utc = $event->end_datetime_utc;
                return [$date];
            }
            return [];
        }

        /** The first date range that has not finished yet; the last range once all are over. */
        public static function next_event_date(array $dates, $now_utc = null)
        {
            if (empty($dates)) {
                return null;
            }
            $now_utc = $now_utc ?: gmdate('Y-m-d H:i:s');
            foreach ($dates as $date) {
                $end = !empty($date->end_datetime_utc) ? $date->end_datetime_utc : $date->start_datetime_utc;
                if ($end >= $now_utc) {
                    return $date;
                }
            }
            return end($dates);
        }

        /** The date range that ends last. */
        public static function last_event_date(array $dates)
        {
            $last = null;
            foreach ($dates as $date) {
                $end = !empty($date->end_datetime_utc) ? $date->end_datetime_utc : $date->start_datetime_utc;
                $last_end = $last ? (!empty($last->end_datetime_utc) ? $last->end_datetime_utc : $last->start_datetime_utc) : '';
                if ($last === null || $end >= $last_end) {
                    $last = $date;
                }
            }
            return $last;
        }

        public static function html_list(array $lines)
        {
            if (empty($lines)) {
                return '';
            }
            $html = '<ul style="margin: 0 0 10px; padding-left: 20px;">';
            foreach ($lines as $line) {
                $html .= '<li style="margin-bottom: 4px;">' . esc_html($line) . '</li>';
            }
            return $html . '</ul>';
        }

        // -----------------------------------------------------------------
        // Event variables
        // -----------------------------------------------------------------

        /**
         * The event's address. LatePoint's own get_display_location_address() has a strict string
         * return type and fatals when the location has no address saved, so read it ourselves.
         */
        public static function location_address($event)
        {
            if ((string) $event->get_meta_by_key('location_text', '') !== '') {
                return '';
            }
            $location = !empty($event->location_id) ? $event->get_location() : null;
            return $location ? (string) ($location->full_address ?? '') : '';
        }

        public static function organizer_email($event)
        {
            if (!empty($event->agent_id) && ($agent = $event->get_agent()) && !empty($agent->email)) {
                return $agent->email;
            }
            return (string) $event->get_meta_by_key('organizer_email', '');
        }

        /**
         * needle => replacement for every event variable. $this_date is the date range a
         * reminder is about; without one, "this date" is the next upcoming date.
         */
        public static function event_replacements($event, $this_date = null, $now_utc = null)
        {
            $dates = self::event_dates($event);
            $lines = array_map([__CLASS__, 'describe_event_date'], $dates);
            $next = self::next_event_date($dates, $now_utc);
            $last = self::last_event_date($dates);
            $first = $dates ? $dates[0] : null;
            $this_date = $this_date ?: $next;

            $last_end = $last ? (!empty($last->end_datetime_utc) ? $last->end_datetime_utc : $last->start_datetime_utc) : '';
            $online = !empty($event->online_url) ? esc_url($event->online_url) : '';

            return [
                '{{event_dates_list}}' => self::html_list($lines),
                '{{event_dates_text}}' => esc_html(implode('; ', $lines)),
                '{{event_date_count}}' => (string) count($dates),
                '{{event_first_date}}' => esc_html($first ? self::format_date_utc($first->start_datetime_utc) : ''),
                '{{event_last_date}}' => esc_html($last ? self::format_date_utc($last_end) : ''),
                '{{event_end_date}}' => esc_html(self::format_date_utc($last_end)),
                '{{event_end_time}}' => esc_html(self::format_time_utc($last_end)),
                '{{event_next_date}}' => esc_html($next ? self::describe_event_date($next) : ''),
                '{{event_this_date}}' => esc_html($this_date ? self::describe_event_date($this_date) : ''),
                '{{event_summary}}' => esc_html((string) $event->summary),
                '{{event_location_address}}' => esc_html(self::location_address($event)),
                '{{event_online_url}}' => $online,
                '{{event_organizer_email}}' => esc_html(self::organizer_email($event)),
            ];
        }

        /** Find the event behind whatever event-type object is in the replacement vars. */
        public static function event_from_vars(array $vars)
        {
            if (!empty($vars['event_registration']) && method_exists($vars['event_registration'], 'get_event')) {
                return $vars['event_registration']->get_event();
            }
            if (!empty($vars['event_waiting_list_entry']) && method_exists($vars['event_waiting_list_entry'], 'get_event')) {
                return $vars['event_waiting_list_entry']->get_event();
            }
            if (!empty($vars['event']) && is_object($vars['event'])) {
                return $vars['event'];
            }
            return null;
        }

        /** Log a problem without ever breaking checkout or a workflow run. */
        public static function log_failure($where, $e)
        {
            if (class_exists('OsDebugHelper') && method_exists('OsDebugHelper', 'log')) {
                OsDebugHelper::log('LatePoint+ email templates: ' . $where . ': ' . $e->getMessage(), 'email_templates');
            }
        }

        /** latepoint_replace_all_vars_in_template (after LatePoint's own event variables). */
        public static function replace_event_vars($text, $vars = [], $original_text = '')
        {
            try {
                return self::replace_event_vars_unsafe($text, $vars);
            } catch (\Throwable $e) {
                self::log_failure('event variables', $e);
                return $text;
            }
        }

        private static function replace_event_vars_unsafe($text, $vars)
        {
            if (strpos($text, '{{event_') === false) {
                return $text;
            }
            // Skip the lookups when only LatePoint's own event variables are used.
            $uses_ours = false;
            foreach (array_keys(self::event_variable_codes()) as $code) {
                if (strpos($text, $code) !== false) {
                    $uses_ours = true;
                    break;
                }
            }
            if (!$uses_ours) {
                return $text;
            }
            $event = self::event_from_vars((array) $vars);
            if (!$event || empty($event->id)) {
                return $text;
            }
            $replacements = self::event_replacements($event, isset($vars['event_date']) ? $vars['event_date'] : null);
            return str_replace(array_keys($replacements), self::escape_values(array_values($replacements)), $text);
        }

        // -----------------------------------------------------------------
        // Agent variables
        // -----------------------------------------------------------------

        /** UTC "Y-m-d H:i:s" bounds of the site-timezone day that starts $days_from_today days from today. */
        public static function day_bounds_utc($days_from_today, $now = null)
        {
            $tz = new DateTimeZone(self::site_timezone_name());
            $now = $now ?: new DateTimeImmutable('now', $tz);
            $day = $now->setTimezone($tz)->setTime(0, 0, 0)->modify('+' . (int) $days_from_today . ' day');
            return $day->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s');
        }

        /** Bookings of an agent starting in [from_utc, to_utc), soonest first. */
        public static function agent_bookings($agent_id, $from_utc, $to_utc)
        {
            if (empty($agent_id) || !class_exists('OsBookingModel')) {
                return [];
            }
            $statuses = [LATEPOINT_BOOKING_STATUS_APPROVED, LATEPOINT_BOOKING_STATUS_PENDING];
            $found = (new OsBookingModel())->where([
                'agent_id' => $agent_id,
                'status' => $statuses,
                'start_datetime_utc >=' => $from_utc,
                'start_datetime_utc <' => $to_utc,
            ])->order_by('start_datetime_utc asc')->get_results_as_models();
            return is_array($found) ? $found : [];
        }

        public static function bookings_html(array $bookings)
        {
            if (empty($bookings)) {
                return '<p style="margin: 0 0 10px;">' . esc_html__('No bookings.', 'latepoint-plus') . '</p>';
            }
            $html = '<table style="width: 100%; border-collapse: collapse;">';
            $total = count($bookings);
            foreach ($bookings as $i => $booking) {
                $border = ($i < $total - 1) ? 'border-bottom: 1px solid #eee;' : '';
                $service = !empty($booking->service) ? $booking->service->name : '';
                $customer = !empty($booking->customer) ? $booking->customer->full_name : '';
                $when = $booking->get_nice_start_datetime(false, false);
                $html .= '<tr><td style="' . $border . ' padding: 8px 0;">'
                    . '<div style="font-weight: bold;">' . esc_html($when) . '</div>'
                    . '<div>' . esc_html(trim($service . ($customer !== '' ? ' - ' . $customer : ''), ' -')) . '</div>'
                    . '</td></tr>';
            }
            return $html . '</table>';
        }

        public static function agent_services_text($agent)
        {
            $names = [];
            foreach ((array) $agent->get_services() as $service) {
                if (!empty($service->name)) {
                    $names[] = $service->name;
                }
            }
            return implode(', ', $names);
        }

        /**
         * latepoint_replace_agent_vars. Bookings are only queried when the variable is used.
         */
        public static function replace_agent_vars($text, $agent = null, $original_text = '')
        {
            try {
                return self::replace_agent_vars_unsafe($text, $agent);
            } catch (\Throwable $e) {
                self::log_failure('agent variables', $e);
                return $text;
            }
        }

        private static function replace_agent_vars_unsafe($text, $agent)
        {
            if (strpos($text, '{{agent_') === false || !$agent || !is_object($agent)) {
                return $text;
            }
            $map = [];
            $has = function ($code) use ($text) {
                return strpos($text, $code) !== false;
            };

            if ($has('{{agent_title}}')) {
                $map['{{agent_title}}'] = esc_html((string) $agent->title);
            }
            if ($has('{{agent_bio}}')) {
                $map['{{agent_bio}}'] = nl2br(esc_html((string) $agent->bio));
            }
            if ($has('{{agent_avatar_url}}')) {
                $map['{{agent_avatar_url}}'] = (!empty($agent->id) && method_exists($agent, 'get_avatar_url')) ? esc_url($agent->get_avatar_url()) : '';
            }
            if ($has('{{agent_services}}')) {
                $map['{{agent_services}}'] = (!empty($agent->id)) ? esc_html(self::agent_services_text($agent)) : '';
            }
            if ($has('{{agent_todays_bookings}}') || $has('{{agent_todays_bookings_count}}')) {
                $today = self::agent_bookings($agent->id, self::day_bounds_utc(0), self::day_bounds_utc(1));
                $map['{{agent_todays_bookings}}'] = self::bookings_html($today);
                $map['{{agent_todays_bookings_count}}'] = (string) count($today);
            }
            if ($has('{{agent_upcoming_bookings}}') || $has('{{agent_upcoming_bookings_count}}')) {
                $week = self::agent_bookings($agent->id, self::day_bounds_utc(0), self::day_bounds_utc(7));
                $map['{{agent_upcoming_bookings}}'] = self::bookings_html($week);
                $map['{{agent_upcoming_bookings_count}}'] = (string) count($week);
            }

            if (!$map) {
                return $text;
            }
            return str_replace(array_keys($map), self::escape_values(array_values($map)), $text);
        }

        // -----------------------------------------------------------------
        // Course variables
        // -----------------------------------------------------------------

        public static function format_session_time($minutes)
        {
            if (class_exists('OsTimeHelper') && method_exists('OsTimeHelper', 'minutes_to_hours_and_minutes')) {
                return OsTimeHelper::minutes_to_hours_and_minutes((int) $minutes);
            }
            return sprintf('%02d:%02d', floor($minutes / 60), $minutes % 60);
        }

        public static function describe_course_session($session)
        {
            $date = !empty($session->session_date) ? date_i18n(get_option('date_format'), strtotime($session->session_date)) : '';
            $time = self::format_session_time($session->start_time);
            $end = self::format_session_time((int) $session->start_time + (int) $session->duration);
            return trim($date . ', ' . $time . ' - ' . $end, ', ');
        }

        /** Sessions that are not cancelled, in date order. */
        public static function course_sessions($course)
        {
            $sessions = $course->get_sessions();
            $live = [];
            foreach ((array) $sessions as $session) {
                if (isset($session->status) && $session->status === 'cancelled') {
                    continue;
                }
                $live[] = $session;
            }
            return $live;
        }

        public static function course_replacements($course, $today = null)
        {
            $sessions = self::course_sessions($course);
            $today = $today ?: wp_date('Y-m-d');
            $next = null;
            foreach ($sessions as $session) {
                if ($session->session_date >= $today) {
                    $next = $session;
                    break;
                }
            }
            $lines = array_map([__CLASS__, 'describe_course_session'], $sessions);
            $first = $sessions ? $sessions[0] : null;
            $last = $sessions ? $sessions[count($sessions) - 1] : null;
            return [
                '{{course_sessions_list}}' => self::html_list($lines),
                '{{course_session_count}}' => (string) count($sessions),
                '{{course_first_session}}' => esc_html($first ? self::describe_course_session($first) : ''),
                '{{course_last_session}}' => esc_html($last ? self::describe_course_session($last) : ''),
                '{{course_next_session}}' => esc_html($next ? self::describe_course_session($next) : ''),
            ];
        }

        /** latepoint_replace_all_vars_in_template */
        public static function replace_course_vars($text, $vars = [], $original_text = '')
        {
            try {
                return self::replace_course_vars_unsafe($text, $vars);
            } catch (\Throwable $e) {
                self::log_failure('course variables', $e);
                return $text;
            }
        }

        private static function replace_course_vars_unsafe($text, $vars)
        {
            if (strpos($text, '{{course_') === false || !class_exists('OsCourseModel')) {
                return $text;
            }
            $booking = null;
            if (!empty($vars['booking'])) {
                $booking = $vars['booking'];
            } elseif (!empty($vars['order']) && method_exists($vars['order'], 'get_bookings_from_order_items')) {
                $bookings = $vars['order']->get_bookings_from_order_items();
                $booking = !empty($bookings) ? $bookings[0] : null;
            }
            if (!$booking || empty($booking->service_id)) {
                return $text;
            }
            $found = (new OsCourseModel())->where(['service_id' => $booking->service_id])->set_limit(1)->get_results_as_models();
            $course = ($found instanceof OsCourseModel) ? $found : (is_array($found) && !empty($found[0]) ? $found[0] : null);
            if (!$course) {
                return $text;
            }
            $replacements = self::course_replacements($course);
            return str_replace(array_keys($replacements), self::escape_values(array_values($replacements)), $text);
        }

        // -----------------------------------------------------------------
        // Listing panel (the "available variables" side panel in the workflow editor)
        // -----------------------------------------------------------------

        private static function render_block($title, array $codes)
        {
            echo '<div class="available-vars-block"><h4>' . esc_html($title) . '</h4><ul>';
            foreach ($codes as $code => $label) {
                echo '<li><span class="var-label">' . esc_html(rtrim($label, ':') . ':') . '</span> <span class="var-code os-click-to-copy">' . esc_html($code) . '</span></li>';
            }
            echo '</ul></div>';
        }

        public static function output_available_vars()
        {
            self::render_block(__('Event Dates & Details (LatePoint+)', 'latepoint-plus'), self::event_variable_codes());
            self::render_block(__('Agent Extras (LatePoint+)', 'latepoint-plus'), self::agent_variable_codes());
            if (class_exists('OsCourseModel')) {
                self::render_block(__('Course Sessions (LatePoint+)', 'latepoint-plus'), self::course_variable_codes());
            }
        }

        private static function escape_values(array $values)
        {
            if (class_exists('OsReplacerHelper') && method_exists('OsReplacerHelper', 'escape_replacements')) {
                return OsReplacerHelper::escape_replacements($values);
            }
            return array_map(function ($v) {
                return str_replace(['{{', '}}'], ['&#123;&#123;', '&#125;&#125;'], (string) $v);
            }, $values);
        }
    }

endif;
