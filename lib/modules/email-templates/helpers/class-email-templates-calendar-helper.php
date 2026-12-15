<?php
/**
 * Customer calendar events: your own title and description for the event a customer adds to
 * Apple Calendar, Google Calendar, Outlook.com or Microsoft 365.
 *
 * Both are templates that use LatePoint's usual variables ({{service_name}}, {{agent_full_name}},
 * {{start_date}} ...). Leave the title empty to keep LatePoint's own title.
 *
 *  - Google and Outlook links: LatePoint has a filter for the link parameters.
 *  - The .ics file (Apple and others): LatePoint has no filter for it, so on the two download routes
 *    we rewrite the SUMMARY and DESCRIPTION lines of the finished file. If anything is unexpected,
 *    the file is passed through exactly as LatePoint made it.
 */

if (!defined('ABSPATH')) {
    exit;
}

if (!class_exists('OsPlusEmailTemplatesCalendarHelper')):

    class OsPlusEmailTemplatesCalendarHelper
    {
        const SETTING_TITLE = 'lpplus_calendar_title';
        const SETTING_DESCRIPTION = 'lpplus_calendar_description';
        const ICS_ROUTES = array('customer_cabinet__ical_download', 'manage_booking_by_key__ical_download');

        public static function init_hooks()
        {
            add_action('latepoint_settings_general_customer_after', array(__CLASS__, 'output_settings'));
            add_filter('latepoint_build_add_to_calendar_link_params', array(__CLASS__, 'filter_link_params'), 20, 3);
            add_action('admin_post_latepoint_route_call', array(__CLASS__, 'maybe_start_buffer'), 1);
            add_action('admin_post_nopriv_latepoint_route_call', array(__CLASS__, 'maybe_start_buffer'), 1);
        }

        // ----------------------------------------------------------------- settings

        public static function get_title_template()
        {
            return self::clean(OsSettingsHelper::get_settings_value(self::SETTING_TITLE, ''), 200, false);
        }

        public static function get_description_template()
        {
            return self::clean(OsSettingsHelper::get_settings_value(self::SETTING_DESCRIPTION, ''), 2000, true);
        }

        private static function clean($value, $max, $multiline)
        {
            $value = is_scalar($value) ? (string) $value : '';
            $value = $multiline ? sanitize_textarea_field($value) : sanitize_text_field($value);
            return function_exists('mb_substr') ? mb_substr($value, 0, $max) : substr($value, 0, $max);
        }

        public static function output_settings()
        {
            ?>
            <div class="sub-section-row">
                <div class="sub-section-label">
                    <h3><?php esc_html_e('Calendar events', 'latepoint-plus'); ?></h3>
                </div>
                <div class="sub-section-content">
                    <?php
                    echo OsFormHelper::text_field(
                        'settings[' . self::SETTING_TITLE . ']',
                        __('Title of the event customers add to their calendar', 'latepoint-plus'),
                        self::get_title_template(),
                        array('placeholder' => '{{service_name}} with {{agent_full_name}}', 'maxlength' => 200, 'theme' => 'simple')
                    );
                    echo OsFormHelper::textarea_field(
                        'settings[' . self::SETTING_DESCRIPTION . ']',
                        __('Description of the event', 'latepoint-plus'),
                        self::get_description_template(),
                        array('rows' => 4, 'maxlength' => 2000, 'placeholder' => "Booking {{booking_code}}\n{{customer_full_name}}", 'theme' => 'simple')
                    );
                    ?>
                    <p class="description"><?php esc_html_e('Used for Apple Calendar, Google Calendar, Outlook.com and Microsoft 365. You can use the same variables as in your emails. Leave the title empty to keep LatePoint\'s own.', 'latepoint-plus'); ?></p>
                </div>
            </div>
            <?php
        }

        // ----------------------------------------------------------------- rendering

        /**
         * Fill the templates for one booking. Returns ['title' => string, 'description' => string];
         * a part is '' when no template is set (or it turned out empty).
         */
        public static function render_for_booking($booking)
        {
            $out = array('title' => '', 'description' => '');
            if (!is_object($booking) || empty($booking->id)) {
                return $out;
            }
            $title = self::get_title_template();
            $description = self::get_description_template();
            if ($title === '' && $description === '') {
                return $out;
            }
            try {
                $vars = array('booking' => $booking);
                if (!empty($booking->customer)) {
                    $vars['customer'] = $booking->customer;
                }
                if (!empty($booking->agent)) {
                    $vars['agent'] = $booking->agent;
                }
                if (method_exists($booking, 'get_order')) {
                    $order = $booking->get_order();
                    if ($order && !empty($order->id)) {
                        $vars['order'] = $order;
                    }
                }
                if ($title !== '') {
                    $out['title'] = trim(wp_strip_all_tags(OsReplacerHelper::replace_all_vars($title, $vars)));
                }
                if ($description !== '') {
                    $out['description'] = trim(wp_strip_all_tags(OsReplacerHelper::replace_all_vars($description, $vars)));
                }
            } catch (\Throwable $e) {
                error_log('LatePoint+ calendar event text failed: ' . $e->getMessage());
                return array('title' => '', 'description' => '');
            }
            return $out;
        }

        /** Google and Outlook add-to-calendar link parameters. */
        public static function filter_link_params($params, $calendar_type = '', $booking = null)
        {
            if (!is_array($params) || !in_array($calendar_type, array('google', 'outlook'), true)) {
                return $params;
            }
            $text = self::render_for_booking($booking);
            if ($text['title'] !== '') {
                $params[$calendar_type === 'google' ? 'text' : 'subject'] = $text['title'];
            }
            if ($text['description'] !== '') {
                $params[$calendar_type === 'google' ? 'details' : 'body'] = $text['description'];
            }
            return $params;
        }

        // ----------------------------------------------------------------- .ics download

        public static function maybe_start_buffer()
        {
            $route = (string) OsRouterHelper::get_request_param('route_name', '');
            if (!in_array($route, self::ICS_ROUTES, true)) {
                return;
            }
            if (self::get_title_template() === '' && self::get_description_template() === '') {
                return;
            }
            ob_start(array(__CLASS__, 'rewrite_ics_buffer'));
        }

        /** Output-buffer callback: always returns the original text if anything is off. */
        public static function rewrite_ics_buffer($buffer)
        {
            try {
                if (strpos($buffer, 'BEGIN:VCALENDAR') === false) {
                    return $buffer;
                }
                $booking = self::booking_from_request();
                if (!$booking) {
                    return $buffer;
                }
                $rewritten = self::rewrite_ics($buffer, self::render_for_booking($booking));
                return $rewritten !== '' ? $rewritten : $buffer;
            } catch (\Throwable $e) {
                return $buffer;
            }
        }

        private static function booking_from_request()
        {
            $key = (string) OsRouterHelper::get_request_param('key', '');
            if ($key !== '') {
                $data = OsBookingHelper::get_booking_id_and_manage_ability_by_key($key);
                $id = is_array($data) && !empty($data['booking_id']) ? (int) $data['booking_id'] : 0;
            } else {
                $id = (int) OsRouterHelper::get_request_param('latepoint_booking_id', 0);
            }
            if ($id < 1) {
                return null;
            }
            $booking = new OsBookingModel($id);
            return !empty($booking->id) ? $booking : null;
        }

        /**
         * Replace the SUMMARY and DESCRIPTION lines of a finished .ics string.
         *
         * @param string $ics  File LatePoint produced.
         * @param array  $text ['title' => ..., 'description' => ...] ('' = leave the line alone).
         * @return string
         */
        public static function rewrite_ics($ics, $text)
        {
            if ($text['title'] === '' && $text['description'] === '') {
                return $ics;
            }
            $lines = explode("\r\n", $ics);
            $seen = array('SUMMARY' => false, 'DESCRIPTION' => false);
            foreach ($lines as $i => $line) {
                if ($text['title'] !== '' && strpos($line, 'SUMMARY:') === 0) {
                    $lines[$i] = self::fold('SUMMARY:' . self::ics_escape($text['title']));
                    $seen['SUMMARY'] = true;
                } elseif ($text['description'] !== '' && strpos($line, 'DESCRIPTION:') === 0) {
                    $lines[$i] = self::fold('DESCRIPTION:' . self::ics_escape($text['description']));
                    $seen['DESCRIPTION'] = true;
                }
            }
            // A line LatePoint did not write is added inside the event, before END:VEVENT.
            foreach (array('SUMMARY' => 'title', 'DESCRIPTION' => 'description') as $name => $part) {
                if ($text[$part] !== '' && !$seen[$name]) {
                    $at = array_search('END:VEVENT', $lines, true);
                    if ($at === false) {
                        return '';
                    }
                    array_splice($lines, $at, 0, array(self::fold($name . ':' . self::ics_escape($text[$part]))));
                }
            }
            return implode("\r\n", $lines);
        }

        /** Escape text for an .ics value (RFC 5545). */
        public static function ics_escape($value)
        {
            $value = str_replace(array("\r\n", "\r"), "\n", (string) $value);
            $value = str_replace(array('\\', ';', ',', "\n"), array('\\\\', '\;', '\\,', '\\n'), $value);
            return $value;
        }

        /** Fold a content line at 75 bytes without splitting a UTF-8 character. */
        public static function fold($line)
        {
            if (strlen($line) <= 75) {
                return $line;
            }
            $out = '';
            $rest = $line;
            $limit = 75;
            while (strlen($rest) > $limit) {
                $cut = $limit;
                while ($cut > 0 && (ord($rest[$cut]) & 0xC0) === 0x80) {
                    $cut--;
                }
                $out .= substr($rest, 0, $cut) . "\r\n ";
                $rest = substr($rest, $cut);
                $limit = 74;
            }
            return $out . $rest;
        }
    }

endif;
