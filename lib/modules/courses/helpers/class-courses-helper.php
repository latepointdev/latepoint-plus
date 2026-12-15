<?php
if (!defined('ABSPATH'))
    exit;

if (!class_exists('OsPlusCoursesHelper')):

    class OsPlusCoursesHelper
    {
        /**
         * Get time options for select field (every 15 min from 00:00 to 23:45)
         * Uses value/label format so OsFormHelper::select_field sends the numeric
         * minutes value instead of the display text.
         */
        public static function get_time_options()
        {
            $options = [];
            for ($i = 0; $i < 1440; $i += 15) {
                $hours = floor($i / 60);
                $minutes = $i % 60;
                $options[] = ['value' => $i, 'label' => sprintf('%02d:%02d', $hours, $minutes)];
            }
            return $options;
        }

        /**
         * Get duration options
         */
        public static function get_duration_options()
        {
            return [
                ['value' => 15, 'label' => '15 min'],
                ['value' => 30, 'label' => '30 min'],
                ['value' => 45, 'label' => '45 min'],
                ['value' => 60, 'label' => '1 hour'],
                ['value' => 90, 'label' => '1h 30m'],
                ['value' => 120, 'label' => '2 hours'],
                ['value' => 150, 'label' => '2h 30m'],
                ['value' => 180, 'label' => '3 hours'],
            ];
        }

        /**
         * Get weekday options
         */
        public static function get_weekday_options()
        {
            return [
                ['value' => 1, 'label' => __('Monday', 'latepoint-plus')],
                ['value' => 2, 'label' => __('Tuesday', 'latepoint-plus')],
                ['value' => 3, 'label' => __('Wednesday', 'latepoint-plus')],
                ['value' => 4, 'label' => __('Thursday', 'latepoint-plus')],
                ['value' => 5, 'label' => __('Friday', 'latepoint-plus')],
                ['value' => 6, 'label' => __('Saturday', 'latepoint-plus')],
                ['value' => 7, 'label' => __('Sunday', 'latepoint-plus')],
            ];
        }

        /**
         * Get services for select
         */
        public static function get_service_options()
        {
            $options = [['value' => '', 'label' => __('— Select Service —', 'latepoint-plus')]];
            if (class_exists('OsServiceModel')) {
                $service = new OsServiceModel();
                $services = $service->get_results_as_models();
                if ($services) {
                    foreach ($services as $s) {
                        $options[] = ['value' => $s->id, 'label' => $s->name];
                    }
                }
            }
            return $options;
        }

        /**
         * Get agents for select
         */
        public static function get_agent_options()
        {
            $options = [['value' => '', 'label' => __('— Any Agent —', 'latepoint-plus')]];
            if (class_exists('OsAgentModel')) {
                $agent = new OsAgentModel();
                $agents = $agent->get_results_as_models();
                if ($agents) {
                    foreach ($agents as $a) {
                        $options[] = ['value' => $a->id, 'label' => $a->first_name . ' ' . $a->last_name];
                    }
                }
            }
            return $options;
        }

        /**
         * Get locations for select
         */
        public static function get_location_options()
        {
            $options = [['value' => '', 'label' => __('— Any Location —', 'latepoint-plus')]];
            if (class_exists('OsLocationModel')) {
                $location = new OsLocationModel();
                $locations = $location->get_results_as_models();
                if ($locations) {
                    foreach ($locations as $l) {
                        $options[] = ['value' => $l->id, 'label' => $l->name];
                    }
                }
            }
            return $options;
        }

        /**
         * Format minutes from midnight to readable time
         */
        public static function format_time($minutes)
        {
            $h = floor($minutes / 60);
            $m = $minutes % 60;
            return sprintf('%02d:%02d', $h, $m);
        }

        /**
         * Register email template variables for the UI
         */
        public static function register_email_variables()
        {
            ?>
            <div class="available-vars-block" style="border-top: 2px dashed #e2e8f0; margin-top: 20px; padding-top: 20px;">
                <h4><?php esc_html_e('Course Info', 'latepoint-plus'); ?></h4>
                <ul>
                    <li><span class="var-label"><?php esc_html_e('Service Description:', 'latepoint-plus'); ?></span> <span
                            class="var-code os-click-to-copy">{{service_description}}</span></li>
                    <li><span class="var-label"><?php esc_html_e('Course Location:', 'latepoint-plus'); ?></span> <span
                            class="var-code os-click-to-copy">{{course_location}}</span></li>
                    <li><span class="var-label"><?php esc_html_e('Course Materials:', 'latepoint-plus'); ?></span> <span
                            class="var-code os-click-to-copy">{{course_materials}}</span></li>
                    <li><span class="var-label"><?php esc_html_e('Course Meeting Links:', 'latepoint-plus'); ?></span> <span
                            class="var-code os-click-to-copy">{{course_meeting_links}}</span></li>
                </ul>
            </div>
            <?php
        }

        /**
         * Replace email template variables
         */
        public static function replace_email_variables($text, $booking)
        {
            if (!$booking)
                return $text;

            $service_description = '';
            $course_location = '';
            $course_materials = '';
            $course_meeting_links = '';

            if (!empty($booking->service)) {
                $service_description = $booking->service->description ?? '';
            }

            if (class_exists('OsCourseModel')) {
                $course_query = new OsCourseModel();
                $course_result = $course_query->where(['service_id' => $booking->service_id])->set_limit(1)->get_results_as_models();
                // Normalize: ORM may return a single object or an array.
                if ($course_result instanceof OsCourseModel) {
                    $course = $course_result;
                } elseif (is_array($course_result) && !empty($course_result[0])) {
                    $course = $course_result[0];
                } else {
                    $course = null;
                }
                if ($course) {

                    // Location
                    if ($course->location_type === 'online') {
                        if (!empty($course->meeting_url)) {
                            $course_location = '<a href="' . esc_url($course->meeting_url) . '">' . esc_html__('Join Online Meeting', 'latepoint-plus') . '</a>';
                        }
                    } else {
                        if (!empty($course->location_id)) {
                            $location = class_exists('OsLocationModel') ? new OsLocationModel($course->location_id) : null;
                            if ($location && !$location->is_new_record()) {
                                $course_location = esc_html($location->name) . ($location->full_address ? ', ' . esc_html($location->full_address) : '');
                            }
                        }
                    }

                    // Materials
                    if (!empty($course->materials)) {
                        $materials = json_decode($course->materials, true);
                        if (is_array($materials) && !empty($materials)) {
                            $materials_html = '<ul style="padding-left: 20px;">';
                            foreach ($materials as $material_id) {
                                $url = wp_get_attachment_url($material_id);
                                $title = get_the_title($material_id);
                                if ($url) {
                                    $materials_html .= '<li><a href="' . esc_url($url) . '" target="_blank">' . esc_html($title) . '</a></li>';
                                }
                            }
                            $materials_html .= '</ul>';
                            $course_materials = $materials_html;
                        }
                    }

                    // Meeting Links (Legacy array fallback if used)
                    if (!empty($course->meeting_links)) {
                        $links = json_decode($course->meeting_links, true);
                        if (is_array($links) && !empty($links)) {
                            $links_html = '<ul style="padding-left: 20px;">';
                            foreach ($links as $link) {
                                $url = $link['url'] ?? '';
                                $title = $link['title'] ?? $url;
                                if ($url) {
                                    $links_html .= '<li><a href="' . esc_url($url) . '" target="_blank">' . esc_html($title) . '</a></li>';
                                }
                            }
                            $links_html .= '</ul>';
                            $course_meeting_links = $links_html;
                        }
                    }
                }
            }

            $needles = [
                '{{service_description}}',
                '{{course_location}}',
                '{{course_materials}}',
                '{{course_meeting_links}}'
            ];
            $replacements = [
                $service_description,
                $course_location,
                $course_materials,
                $course_meeting_links
            ];

            return str_replace($needles, $replacements, $text);
        }

        /**
         * Global trap for email variables to ensure Course vars work in Order emails
         */
        public static function replace_global_email_variables($text, $vars)
        {
            $booking = null;
            if (isset($vars['booking'])) {
                $booking = $vars['booking'];
            } elseif (isset($vars['order'])) {
                $bookings = $vars['order']->get_bookings_from_order_items();
                if (!empty($bookings)) {
                    $booking = $bookings[0];
                }
            }

            if ($booking) {
                return self::replace_email_variables($text, $booking);
            }
            return $text;
        }
    }

endif;
