<?php
if (!defined('ABSPATH'))
    exit;

if (!class_exists('OsCoursesController')):

    class OsCoursesController extends OsController
    {
        function __construct()
        {
            parent::__construct();
            $this->views_folder = LATEPOINT_PLUS_PLUGIN_PATH . 'lib/modules/courses/views/courses/';
            $this->vars['page_header'] = __('Courses', 'latepoint-plus');
            $this->vars['breadcrumbs'][] = ['label' => __('Courses', 'latepoint-plus'), 'link' => OsRouterHelper::build_link(['courses', 'index'])];
        }

        /**
         * List all courses
         */
        public function index()
        {
            $per_page = 20;
            $page_number = isset($this->params['page_number']) ? max(1, intval($this->params['page_number'])) : 1;

            // Apply filters
            $filter = isset($this->params['filter']) ? $this->params['filter'] : [];

            // Use separate model instances for count and results, because
            // OsModel::count() mutates select_args/limit on the instance.
            $count_model = new OsCourseModel();
            if (!empty($filter['status'])) {
                $count_model->where(['status' => sanitize_text_field($filter['status'])]);
            }
            $total_courses = $count_model->count();
            $total_pages = ceil($total_courses / $per_page);

            $list_model = new OsCourseModel();
            if (!empty($filter['status'])) {
                $list_model->where(['status' => sanitize_text_field($filter['status'])]);
            }
            $courses = $list_model->set_limit($per_page)
                ->set_offset(($page_number - 1) * $per_page)
                ->order_by('created_at DESC')
                ->get_results_as_models();

            $this->vars['courses'] = $courses;
            $this->vars['total_courses'] = $total_courses;
            $this->vars['total_pages'] = $total_pages;
            $this->vars['current_page'] = $page_number;
            $this->vars['per_page'] = $per_page;
            $this->vars['filter'] = $filter;
            $this->vars['showing_from'] = $total_courses > 0 ? (($page_number - 1) * $per_page) + 1 : 0;
            $this->vars['showing_to'] = min($page_number * $per_page, $total_courses);
            $this->vars['stats'] = [
                'all' => (new OsCourseModel())->count(),
                'published' => (new OsCourseModel())->where(['status' => 'published'])->count(),
                'draft' => (new OsCourseModel())->where(['status' => 'draft'])->count(),
                'archived' => (new OsCourseModel())->where(['status' => 'archived'])->count(),
            ];

            $this->format_render(__FUNCTION__);
        }

        /**
         * New course form
         */
        public function new_form()
        {
            $this->vars['course'] = new OsCourseModel();
            $this->vars['page_header'] = __('New Course', 'latepoint-plus');
            $this->format_render(__FUNCTION__);
        }

        /**
         * Edit course form
         */
        public function edit_form()
        {
            $course = new OsCourseModel($this->params['id']);
            if ($course->is_new_record()) {
                $this->send_json(['status' => LATEPOINT_STATUS_ERROR, 'message' => __('Course not found', 'latepoint-plus')]);
                return;
            }

            $this->vars['course'] = $course;
            $this->vars['sessions'] = $course->get_sessions();
            $this->vars['enrolments'] = (new OsCourseEnrolmentModel())
                ->where(['course_id' => $course->id])
                ->get_results_as_models();
            $this->vars['page_header'] = __('Edit Course', 'latepoint-plus');
            $this->format_render(__FUNCTION__);
        }

        /**
         * Un-enroll a customer from a course.
         * Also cancels any bookings in the same order whose session date has not yet passed.
         */
        public function unenroll()
        {
            $enrolment_id = intval($this->params['enrolment_id'] ?? 0);
            $enrolment    = new OsCourseEnrolmentModel($enrolment_id);

            if ($enrolment->is_new_record()) {
                $this->send_json([
                    'status'  => LATEPOINT_STATUS_ERROR,
                    'message' => __('Enrolment not found', 'latepoint-plus')
                ]);
                return;
            }

            // --- Cancel future bookings linked to this enrolment's order ---
            $cancelled_count = 0;
            if (!empty($enrolment->order_id) && class_exists('OsBookingModel')) {
                global $wpdb;
                $today = date('Y-m-d');

                // All bookings for this order that start today or later and aren't already cancelled
                $booking_ids = $wpdb->get_col($wpdb->prepare(
                    "SELECT id FROM {$wpdb->prefix}latepoint_bookings
                     WHERE order_id = %d
                       AND start_date >= %s
                       AND status != %s",
                    $enrolment->order_id,
                    $today,
                    LATEPOINT_BOOKING_STATUS_CANCELLED
                ));

                foreach ($booking_ids as $booking_id) {
                    $booking         = new OsBookingModel($booking_id);
                    $booking->status = LATEPOINT_BOOKING_STATUS_CANCELLED;
                    if ($booking->save()) {
                        $cancelled_count++;
                        // Fire the standard LatePoint hook so notifications/workflows run
                        do_action('latepoint_booking_cancelled', $booking);
                    }
                }
            }

            // --- Mark the enrolment itself as cancelled ---
            $enrolment->status = 'cancelled';
            if ($enrolment->save()) {
                $message = $cancelled_count > 0
                    ? sprintf(
                        _n(
                            'Customer un-enrolled and %d upcoming session cancelled.',
                            'Customer un-enrolled and %d upcoming sessions cancelled.',
                            $cancelled_count,
                            'latepoint-plus'
                        ),
                        $cancelled_count
                      )
                    : __('Customer un-enrolled successfully', 'latepoint-plus');

                $this->send_json([
                    'status'          => LATEPOINT_STATUS_SUCCESS,
                    'message'         => $message,
                    'cancelled_count' => $cancelled_count,
                ]);
            } else {
                $this->send_json([
                    'status'  => LATEPOINT_STATUS_ERROR,
                    'message' => __('Failed to un-enroll customer', 'latepoint-plus')
                ]);
            }
        }

        /**
         * Save course (create or update)
         */
        public function save()
        {
            $course_params = $this->params['course'] ?? [];
            $sessions_data = $this->params['sessions'] ?? [];

            $is_new = empty($course_params['id']);
            $course = $is_new ? new OsCourseModel() : new OsCourseModel($course_params['id']);

            $course->set_data($course_params);

            if ($course->save()) {
                // Save sessions
                $this->save_sessions($course, $sessions_data);

                // Save materials
                $materials_data = $this->params['course_materials'] ?? [];
                if (!empty($materials_data)) {
                    $materials = [];
                    foreach ($materials_data as $mat) {
                        if (!empty($mat['url']) && !empty($mat['name'])) {
                            $materials[] = [
                                'name' => sanitize_text_field($mat['name']),
                                'url' => esc_url_raw($mat['url']),
                                'type' => sanitize_text_field($mat['type'] ?? ''),
                            ];
                        }
                    }
                    $course->materials = wp_json_encode($materials);
                    $course->save();
                } elseif (isset($this->params['course_materials'])) {
                    // Materials explicitly cleared
                    $course->materials = '[]';
                    $course->save();
                }

                $this->send_json([
                    'status' => LATEPOINT_STATUS_SUCCESS,
                    'message' => $is_new
                        ? __('Course created successfully', 'latepoint-plus')
                        : __('Course updated successfully', 'latepoint-plus'),
                    'course_id' => $course->id
                ]);
            } else {
                $this->send_json([
                    'status' => LATEPOINT_STATUS_ERROR,
                    'message' => $course->get_error_messages()
                ]);
            }
        }

        /**
         * Delete a course
         */
        public function destroy()
        {
            $course_id = intval($this->params['id'] ?? 0);
            $course = new OsCourseModel($course_id);
            if (!$course->is_new_record()) {
                // Delete sessions
                $sessions = $course->get_sessions();
                foreach ($sessions as $session) {
                    $session->delete();
                }
                $course->delete();

                $this->send_json([
                    'status' => LATEPOINT_STATUS_SUCCESS,
                    'message' => __('Course deleted', 'latepoint-plus')
                ]);
            } else {
                $this->send_json([
                    'status' => LATEPOINT_STATUS_ERROR,
                    'message' => __('Course not found', 'latepoint-plus')
                ]);
            }
        }

        /**
         * Quick fill — generate session dates from pattern
         */
        public function quick_fill()
        {
            $weekdays = isset($this->params['weekdays']) ? array_map('intval', $this->params['weekdays']) : [];
            $weeks = intval($this->params['weeks'] ?? 6);
            $start_date = sanitize_text_field($this->params['start_date'] ?? date('Y-m-d'));
            $start_time = intval($this->params['start_time'] ?? 540); // 9:00 AM
            $duration = intval($this->params['duration'] ?? 60);
            $service_id = intval($this->params['service_id'] ?? 0);
            $agent_id = intval($this->params['agent_id'] ?? 0);
            $location_id = intval($this->params['location_id'] ?? 0);

            if (empty($weekdays)) {
                $this->send_json(['status' => LATEPOINT_STATUS_ERROR, 'message' => __('Select at least one weekday', 'latepoint-plus')]);
                return;
            }

            // Get days off / holidays from LatePoint work periods
            $holidays = $this->get_holiday_dates($service_id, $agent_id, $location_id, $start_date, $weeks);

            $dates = [];
            $current = new DateTime($start_date);
            $end = clone $current;
            $end->modify("+{$weeks} weeks");

            while ($current < $end) {
                $day_of_week = (int) $current->format('N'); // 1=Mon, 7=Sun
                if (in_array($day_of_week, $weekdays)) {
                    $date_str = $current->format('Y-m-d');
                    if (!in_array($date_str, $holidays)) {
                        $dates[] = [
                            'date' => $date_str,
                            'start_time' => $start_time,
                            'duration' => $duration,
                            'day_name' => $current->format('l'),
                            'formatted_date' => date_i18n(get_option('date_format'), $current->getTimestamp()),
                        ];
                    }
                }
                $current->modify('+1 day');
            }

            $this->send_json([
                'status' => LATEPOINT_STATUS_SUCCESS,
                'dates' => $dates,
                'holidays_skipped' => count($holidays)
            ]);
        }

        /**
         * Get holiday dates from LatePoint work periods
         */
        private function get_holiday_dates($service_id, $agent_id, $location_id, $start_date, $weeks)
        {
            $holidays = [];

            if (!class_exists('OsWorkPeriodModel')) {
                return $holidays;
            }

            $end_date = date('Y-m-d', strtotime($start_date . " +{$weeks} weeks"));

            // Query work periods that are days off (start_time=0, end_time=0)
            global $wpdb;
            $table = $wpdb->prefix . 'latepoint_work_periods';

            $query = $wpdb->prepare(
                "SELECT custom_date FROM {$table} WHERE start_time = 0 AND end_time = 0 AND custom_date BETWEEN %s AND %s",
                $start_date,
                $end_date
            );

            // Filter by agent/service/location if specified
            if ($agent_id) {
                $query .= $wpdb->prepare(" AND (agent_id = %d OR agent_id = 0)", $agent_id);
            }
            if ($service_id) {
                $query .= $wpdb->prepare(" AND (service_id = %d OR service_id = 0)", $service_id);
            }

            $results = $wpdb->get_col($query);
            if ($results) {
                $holidays = $results;
            }

            return array_unique($holidays);
        }

        /**
         * Save sessions for a course
         */
        private function save_sessions($course, $sessions_data)
        {
            // Delete existing sessions
            global $wpdb;
            $wpdb->delete(LATEPOINT_TABLE_COURSE_SESSIONS, ['course_id' => $course->id]);

            // Insert new sessions
            if (!empty($sessions_data) && is_array($sessions_data)) {
                foreach ($sessions_data as $session_data) {
                    $session = new OsCourseSessionModel();
                    $session->course_id = $course->id;
                    $session->session_date = sanitize_text_field($session_data['date']);
                    $session->start_time = intval($session_data['start_time']);
                    $session->duration = intval($session_data['duration'] ?? 60);
                    $session->status = 'active';
                    $session->notes = sanitize_text_field($session_data['notes'] ?? '');
                    $session->save();
                }
            }
        }
    }

endif;
