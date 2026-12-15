<?php
/**
 * Courses Module
 *
 * Create courses and block bookings with specific session dates,
 * holiday awareness, and enrolment management.
 */

if (!defined('ABSPATH')) {
    exit;
}

if (!class_exists('OsPlusCoursesModule')):

    class OsPlusCoursesModule extends OsPlusModuleBase
    {
        protected static $module_name = 'courses';
        protected static $module_version = '1.0.0';

        /**
         * Initialize the module
         */
        public static function init()
        {
            self::define_constants();
            self::load_models();
            self::maybe_create_database_tables();
            self::maybe_create_default_workflows();

            // Register controller for routing
            add_filter('latepoint_addon_routed_controllers', [__CLASS__, 'register_controllers']);

            // Register menu
            add_filter('latepoint_side_menu', [__CLASS__, 'add_menu_item'], 10, 2);

            // Register database tables for LatePoint's dbDelta
            add_filter('latepoint_addons_sqls', [__CLASS__, 'register_database_tables']);

            // Enqueue admin assets
            add_action('latepoint_plus_enqueue_admin_assets', [__CLASS__, 'enqueue_admin_assets']);

            // Un-enroll when order item is deleted
            add_action('latepoint_order_item_will_be_deleted', [__CLASS__, 'handle_order_item_deleted']);

            // Un-enroll when a booking is cancelled
            add_action('latepoint_booking_cancelled', [__CLASS__, 'handle_booking_cancelled'], 10, 1);
            add_action('latepoint_booking_status_changed', [__CLASS__, 'handle_booking_status_changed'], 10, 2);

            // Customer cabinet — courses tab
            add_action('latepoint_customer_dashboard_after_tabs', [__CLASS__, 'render_cabinet_tab']);
            add_action('latepoint_customer_dashboard_after_tab_contents', [__CLASS__, 'render_cabinet_tab_content']);

            // Email template variables for workflows
            add_action('latepoint_available_vars_after', ['OsPlusCoursesHelper', 'register_email_variables']);
            add_filter('latepoint_replace_all_vars_in_template', ['OsPlusCoursesHelper', 'replace_global_email_variables'], 10, 2);

            // Load and init front-end feature helper
            self::load_feature_helper();
        }

        /**
         * Load the feature helper (front-end hooks)
         */
        private static function load_feature_helper()
        {
            $helper_path = self::get_module_path('helpers/class-courses-feature-helper.php');
            if (file_exists($helper_path)) {
                require_once $helper_path;
                if (class_exists('OsPlusCoursesFeatureHelper')) {
                    OsPlusCoursesFeatureHelper::init();
                }
            }
        }

        /**
         * Define constants
         */
        private static function define_constants()
        {
            global $wpdb;
            if (!defined('LATEPOINT_TABLE_COURSES')) {
                define('LATEPOINT_TABLE_COURSES', $wpdb->prefix . 'latepoint_courses');
            }
            if (!defined('LATEPOINT_TABLE_COURSE_SESSIONS')) {
                define('LATEPOINT_TABLE_COURSE_SESSIONS', $wpdb->prefix . 'latepoint_course_sessions');
            }
            if (!defined('LATEPOINT_TABLE_COURSE_ENROLMENTS')) {
                define('LATEPOINT_TABLE_COURSE_ENROLMENTS', $wpdb->prefix . 'latepoint_course_enrolments');
            }
        }

        /**
         * Load model files
         */
        private static function load_models()
        {
            $models_path = self::get_module_path('models/');
            if (file_exists($models_path . 'class-course-model.php')) {
                require_once $models_path . 'class-course-model.php';
            }
            if (file_exists($models_path . 'class-course-session-model.php')) {
                require_once $models_path . 'class-course-session-model.php';
            }
            if (file_exists($models_path . 'class-course-enrolment-model.php')) {
                require_once $models_path . 'class-course-enrolment-model.php';
            }
        }

        /**
         * Register database tables for LatePoint's dbDelta
         */
        public static function register_database_tables($sqls)
        {
            return array_merge($sqls, self::get_table_sqls());
        }

        /**
         * Self-healing database check — creates tables directly via dbDelta
         */
        private static function maybe_create_database_tables()
        {
            global $wpdb;
            $table_name = LATEPOINT_TABLE_COURSES;
            $table_exists = $wpdb->get_var($wpdb->prepare("SHOW TABLES LIKE %s", $table_name)) === $table_name;

            if (!$table_exists) {
                require_once(ABSPATH . 'wp-admin/includes/upgrade.php');

                foreach (self::get_table_sqls() as $sql) {
                    dbDelta($sql);
                }
            } else {
                // Table exists — ensure all columns are present (safe migration)
                $columns = $wpdb->get_col("DESCRIBE $table_name", 0);
                if (!in_array('pricing_type', $columns)) {
                    $wpdb->query("ALTER TABLE $table_name ADD COLUMN pricing_type varchar(20) NOT NULL DEFAULT 'fixed' AFTER max_attendees");
                }
                if (!in_array('price', $columns)) {
                    $wpdb->query("ALTER TABLE $table_name ADD COLUMN price decimal(10,2) DEFAULT 0.00 AFTER pricing_type");
                }
                if (!in_array('location_type', $columns)) {
                    $wpdb->query("ALTER TABLE $table_name ADD COLUMN location_type varchar(20) NOT NULL DEFAULT 'online' AFTER price");
                }
                if (!in_array('location_address', $columns)) {
                    $wpdb->query("ALTER TABLE $table_name ADD COLUMN location_address varchar(512) DEFAULT NULL AFTER location_type");
                }
                if (!in_array('meeting_url', $columns)) {
                    $wpdb->query("ALTER TABLE $table_name ADD COLUMN meeting_url varchar(512) DEFAULT NULL AFTER location_address");
                }
                if (!in_array('materials', $columns)) {
                    $wpdb->query("ALTER TABLE $table_name ADD COLUMN materials text DEFAULT NULL AFTER meeting_url");
                }
            }
        }

        /**
         * Single source of truth for CREATE TABLE SQL definitions.
         * Used by both maybe_create_database_tables() and register_database_tables().
         */
        private static function get_table_sqls()
        {
            global $wpdb;
            $charset_collate = $wpdb->get_charset_collate();

            return [
                "CREATE TABLE " . LATEPOINT_TABLE_COURSES . " (
                    id mediumint(9) NOT NULL AUTO_INCREMENT,
                    title varchar(255) NOT NULL,
                    description text,
                    service_id mediumint(9) NOT NULL,
                    agent_id mediumint(9) DEFAULT NULL,
                    location_id mediumint(9) DEFAULT NULL,
                    max_attendees int DEFAULT 0,
                    pricing_type varchar(20) NOT NULL DEFAULT 'fixed',
                    price decimal(10,2) DEFAULT 0.00,
                    location_type varchar(20) NOT NULL DEFAULT 'online',
                    location_address varchar(512) DEFAULT NULL,
                    meeting_url varchar(512) DEFAULT NULL,
                    materials text DEFAULT NULL,
                    status varchar(20) NOT NULL DEFAULT 'draft',
                    created_at datetime,
                    updated_at datetime,
                    PRIMARY KEY  (id),
                    KEY service_id_index (service_id),
                    KEY status_index (status)
                ) $charset_collate;",

                "CREATE TABLE " . LATEPOINT_TABLE_COURSE_SESSIONS . " (
                    id mediumint(9) NOT NULL AUTO_INCREMENT,
                    course_id mediumint(9) NOT NULL,
                    session_date date NOT NULL,
                    start_time int NOT NULL,
                    duration int NOT NULL DEFAULT 60,
                    status varchar(20) NOT NULL DEFAULT 'active',
                    notes text,
                    PRIMARY KEY  (id),
                    KEY course_id_index (course_id),
                    KEY session_date_index (session_date)
                ) $charset_collate;",

                "CREATE TABLE " . LATEPOINT_TABLE_COURSE_ENROLMENTS . " (
                    id mediumint(9) NOT NULL AUTO_INCREMENT,
                    course_id mediumint(9) NOT NULL,
                    customer_id mediumint(9) NOT NULL,
                    order_id mediumint(9) DEFAULT NULL,
                    status varchar(20) NOT NULL DEFAULT 'enrolled',
                    enrolled_at datetime,
                    PRIMARY KEY  (id),
                    KEY course_id_index (course_id),
                    KEY customer_id_index (customer_id)
                ) $charset_collate;",
            ];
        }

        /**
         * Insert default Course Workflows if they do not exist
         */
        private static function maybe_create_default_workflows()
        {
            // Guard: only run once (avoids DB queries on every page load)
            if (get_option('latepoint_courses_default_workflows_created')) {
                return;
            }

            if (!class_exists('OsProcessModel'))
                return;

            $process_model = new OsProcessModel();

            // Default Customer Enrollment Email
            $customer_process = $process_model->where(['event_type' => 'course_enrollment_created', 'name' => 'Course Enrollment Customer Notification'])->set_limit(1)->get_results();
            if (empty($customer_process)) {
                $new_process = new OsProcessModel();
                $new_process->name = 'Course Enrollment Customer Notification';
                $new_process->event_type = 'course_enrollment_created';
                $new_process->status = LATEPOINT_STATUS_ACTIVE;

                $actions = [
                    [
                        'type' => 'action',
                        'id' => uniqid(),
                        'settings' => [
                            'type' => 'send_email',
                            'status' => 'active',
                            'settings' => [
                                'to' => '{{customer_email}}',
                                'subject' => 'You are enrolled in {{service_name}}!',
                                'content' => '<p>Hi {{customer_first_name}},</p><p>You have successfully been enrolled in our course: <strong>{{service_name}}</strong>.</p><p>{{service_description}}</p><p><strong>Course Materials:</strong></p>{{course_materials}}<p><strong>Meeting Links:</strong></p>{{course_meeting_links}}<p>Please log in to your dashboard to view the full schedule and manage your enrollment.</p>'
                            ]
                        ]
                    ]
                ];
                $new_process->actions_json = json_encode($actions);
                $new_process->save();
            }

            // Default Agent Enrollment Email
            $agent_process = $process_model->where(['event_type' => 'course_enrollment_created', 'name' => 'Course Enrollment Agent Notification'])->set_limit(1)->get_results();
            if (empty($agent_process)) {
                $new_process = new OsProcessModel();
                $new_process->name = 'Course Enrollment Agent Notification';
                $new_process->event_type = 'course_enrollment_created';
                $new_process->status = LATEPOINT_STATUS_ACTIVE;

                $actions = [
                    [
                        'type' => 'action',
                        'id' => uniqid(),
                        'settings' => [
                            'type' => 'send_email',
                            'status' => 'active',
                            'settings' => [
                                'to' => '{{agent_email}}',
                                'subject' => 'New Enrollment: {{customer_full_name}} in {{service_name}}',
                                'content' => '<p>Hi {{agent_first_name}},</p><p>A new customer has enrolled in your course: <strong>{{service_name}}</strong>.</p><p><strong>Customer:</strong> {{customer_full_name}} ({{customer_email}})</p><p>Check your LatePoint dashboard for full details.</p>'
                            ]
                        ]
                    ]
                ];
                $new_process->actions_json = json_encode($actions);
                $new_process->save();
            }

            // Mark as created so we don't run again
            update_option('latepoint_courses_default_workflows_created', true);
        }

        /**
         * Un-enroll customer when their booking is cancelled.
         */
        public static function handle_booking_cancelled($booking)
        {
            self::unenrol_customer_for_booking($booking);
        }

        /**
         * Un-enroll customer when booking status changes to cancelled/rejected.
         */
        public static function handle_booking_status_changed($booking, $old_status)
        {
            $cancel_statuses = ['cancelled', 'rejected', 'no_show'];
            if (in_array($booking->status, $cancel_statuses)) {
                self::unenrol_customer_for_booking($booking);
            }
        }

        /**
         * Find and cancel the course enrolment linked to a given booking's service.
         */
        private static function unenrol_customer_for_booking($booking)
        {
            if (!class_exists('OsCourseEnrolmentModel') || !$booking->customer_id || !$booking->service_id) {
                return;
            }

            global $wpdb;

            // Find active enrolment for this customer in any course linked to this service
            $enrolment = $wpdb->get_row($wpdb->prepare(
                "SELECT e.* FROM " . LATEPOINT_TABLE_COURSE_ENROLMENTS . " e
                 INNER JOIN " . LATEPOINT_TABLE_COURSES . " c ON c.id = e.course_id
                 WHERE e.customer_id = %d AND c.service_id = %d AND e.status = 'enrolled'
                 LIMIT 1",
                $booking->customer_id,
                $booking->service_id
            ));

            if ($enrolment) {
                $wpdb->update(
                    LATEPOINT_TABLE_COURSE_ENROLMENTS,
                    ['status' => 'unenrolled'],
                    ['id' => $enrolment->id]
                );
            }
        }

        /**
         * Un-enroll customer when their order item is deleted
         */
        public static function handle_order_item_deleted($order_item_id)
        {
            if (!class_exists('OsOrderItemModel') || !class_exists('OsCourseEnrolmentModel'))
                return;

            $order_item = new OsOrderItemModel($order_item_id);
            if (!$order_item || !$order_item->order_id)
                return;

            // Find enrolments linked to this order
            $enrolment = new OsCourseEnrolmentModel();
            $enrolments = $enrolment->where(['order_id' => $order_item->order_id])->get_results_as_models();

            if (!empty($enrolments)) {
                foreach ($enrolments as $e) {
                    $e->status = 'cancelled';
                    $e->save();
                }
            }
        }

        /**
         * Render "My Courses" tab trigger in customer cabinet
         */
        public static function render_cabinet_tab($customer)
        {
            echo '<a href="#" data-tab-target=".tab-content-customer-courses" class="latepoint-tab-trigger">';
            echo esc_html__('My Courses', 'latepoint-plus');
            echo '</a>';
        }

        /**
         * Render courses tab content in customer cabinet
         */
        public static function render_cabinet_tab_content($customer)
        {
            if (!$customer || !$customer->id)
                return;

            $enrolment_model = new OsCourseEnrolmentModel();
            $enrolments = $enrolment_model->where([
                'customer_id' => $customer->id,
                'status' => 'enrolled'
            ])->get_results_as_models();

            echo '<div class="latepoint-tab-content tab-content-customer-courses">';

            if (empty($enrolments)) {
                echo '<div class="latepoint-message-info latepoint-message">';
                echo esc_html__('You are not enrolled in any courses yet.', 'latepoint-plus');
                echo '</div>';
            } else {
                echo '<div class="latepoint-section-heading-w">';
                echo '<h5 class="latepoint-section-heading">' . esc_html__('My Enrolled Courses', 'latepoint-plus') . '</h5>';
                echo '<div class="heading-extra">' . sprintf(esc_html(_n('%d Course', '%d Courses', count($enrolments), 'latepoint-plus')), count($enrolments)) . '</div>';
                echo '</div>';

                echo '<div class="lp-customer-courses-dashboard">';
                foreach ($enrolments as $enrolment) {
                    $course = new OsCourseModel($enrolment->course_id);
                    if ($course->is_new_record())
                        continue;

                    $sessions = $course->get_sessions();
                    $materials = $course->get_materials_array();
                    $now = date('Y-m-d H:i:s');

                    $upcoming_count = 0;
                    $completed_count = 0;
                    foreach ($sessions as $s) {
                        if (($s->session_date . ' ' . $s->start_time) < $now) {
                            $completed_count++;
                        } else {
                            $upcoming_count++;
                        }
                    }

                    echo '<div class="lp-dashboard-course-block">';

                    // ── Card Header
                    echo '<div class="lp-dashboard-course-header">';
                    echo '<div class="lp-dashboard-course-header-main">';
                    echo '<div class="lp-dashboard-header-badges">';
                    echo '<span class="lp-dashboard-enrolled-badge">' . esc_html__('Enrolled', 'latepoint-plus') . '</span>';
                    if (!empty($course->get_service_name())) {
                        echo '<span class="lp-dashboard-service-chip"><i class="latepoint-icon latepoint-icon-box"></i> ' . esc_html($course->get_service_name()) . '</span>';
                    }
                    echo '<span class="lp-dashboard-sessions-chip"><i class="latepoint-icon latepoint-icon-calendar"></i> ' . sprintf(esc_html(_n('%d Session', '%d Sessions', count($sessions), 'latepoint-plus')), count($sessions)) . '</span>';
                    echo '</div>'; // .lp-dashboard-header-badges

                    echo '<h3 class="lp-dashboard-course-title">' . esc_html($course->title) . '</h3>';
                    echo '</div>'; // .lp-dashboard-course-header-main';

                    // Right side header action: Join meeting or Location tag
                    echo '<div class="lp-dashboard-header-actions">';
                    if ($course->location_type === 'online') {
                        if (!empty($course->meeting_url)) {
                            echo '<a href="' . esc_url($course->meeting_url) . '" target="_blank" rel="noopener" class="latepoint-btn latepoint-btn-primary lp-dashboard-join-btn">';
                            echo '<i class="latepoint-icon latepoint-icon-video"></i> <span>' . esc_html__('Join Online Meeting', 'latepoint-plus') . '</span>';
                            echo '</a>';
                        }
                    } else {
                        if (!empty($course->location_id)) {
                            $location = class_exists('OsLocationModel') ? new OsLocationModel($course->location_id) : null;
                            if ($location && !$location->is_new_record()) {
                                echo '<div class="lp-dashboard-location-chip">';
                                echo '<i class="latepoint-icon latepoint-icon-map-pin"></i> <span>' . esc_html($location->name) . '</span>';
                                echo '</div>';
                            }
                        }
                    }
                    echo '</div>'; // .lp-dashboard-header-actions
                    echo '</div>'; // .lp-dashboard-course-header

                    // ── Card Body
                    echo '<div class="lp-dashboard-course-body">';

                    // Left Main Column: Description & Sessions
                    echo '<div class="lp-dashboard-course-main">';
                    if (!empty($course->description)) {
                        echo '<div class="lp-dashboard-section">';
                        echo '<h6 class="lp-dashboard-section-label">' . esc_html__('Course Description', 'latepoint-plus') . '</h6>';
                        echo '<p class="lp-dashboard-course-desc">' . nl2br(esc_html($course->description)) . '</p>';
                        echo '</div>';
                    }

                    if (!empty($sessions)) {
                        echo '<div class="lp-dashboard-section">';
                        echo '<div class="lp-dashboard-section-header">';
                        echo '<h6 class="lp-dashboard-section-label">' . esc_html__('Session Schedule', 'latepoint-plus') . '</h6>';
                        echo '<div class="lp-dashboard-section-extra">' . sprintf(esc_html__('%d Upcoming, %d Completed', 'latepoint-plus'), $upcoming_count, $completed_count) . '</div>';
                        echo '</div>';

                        echo '<div class="lp-dashboard-session-list">';
                        foreach ($sessions as $session) {
                            $is_past = ($session->session_date . ' ' . $session->start_time) < $now;
                            $row_class = 'lp-dashboard-session-row' . ($is_past ? ' is-past' : '');
                            echo '<div class="' . $row_class . '">';
                            echo '<div class="lp-dashboard-session-row-left">';
                            echo '<div class="lp-dashboard-session-icon-w"><i class="latepoint-icon latepoint-icon-calendar"></i></div>';
                            echo '<div class="lp-dashboard-session-text">';
                            echo '<span class="lp-dashboard-session-date">' . esc_html($session->get_day_name()) . ', ' . esc_html($session->get_formatted_date()) . '</span>';
                            echo '<span class="lp-dashboard-session-time"><i class="latepoint-icon latepoint-icon-clock"></i> ' . esc_html($session->get_formatted_time()) . ' <em>(' . intval($session->duration) . ' ' . esc_html__('min', 'latepoint-plus') . ')</em></span>';
                            echo '</div></div>'; // row-left

                            if ($is_past) {
                                echo '<span class="lp-dashboard-session-badge is-completed">' . esc_html__('Completed', 'latepoint-plus') . '</span>';
                            } else {
                                echo '<span class="lp-dashboard-session-badge is-upcoming">' . esc_html__('Upcoming', 'latepoint-plus') . '</span>';
                            }
                            echo '</div>'; // .lp-dashboard-session-row
                        }
                        echo '</div>'; // .lp-dashboard-session-list
                        echo '</div>'; // .lp-dashboard-section
                    }
                    echo '</div>'; // .lp-dashboard-course-main

                    // Right Sidebar Column: Downloads & Resources
                    echo '<div class="lp-dashboard-course-sidebar">';
                    echo '<h6 class="lp-dashboard-section-label">' . esc_html__('Resources & Materials', 'latepoint-plus') . '</h6>';

                    if (!empty($materials)) {
                        echo '<div class="lp-dashboard-materials-list">';
                        foreach ($materials as $mat) {
                            echo '<div class="lp-dashboard-material-item">';
                            echo '<div class="lp-dashboard-material-icon"><i class="latepoint-icon latepoint-icon-file-text"></i></div>';
                            echo '<div class="lp-dashboard-material-info">';
                            echo '<span class="lp-dashboard-material-name">' . esc_html($mat['name']) . '</span>';
                            echo '<a href="' . esc_url($mat['url']) . '" target="_blank" rel="noopener" download class="lp-dashboard-material-link">';
                            echo '<span>' . esc_html__('Download', 'latepoint-plus') . '</span> <i class="latepoint-icon latepoint-icon-download"></i>';
                            echo '</a>';
                            echo '</div>';
                            echo '</div>';
                        }
                        echo '</div>';
                    } else {
                        echo '<div class="lp-dashboard-materials-empty">';
                        echo '<div class="lp-dashboard-empty-icon"><i class="latepoint-icon latepoint-icon-box1"></i></div>';
                        echo '<p>' . esc_html__('No downloadable materials posted for this course yet.', 'latepoint-plus') . '</p>';
                        echo '</div>';
                    }

                    echo '</div>'; // .lp-dashboard-course-sidebar
                    echo '</div>'; // .lp-dashboard-course-body
                    echo '</div>'; // .lp-dashboard-course-block
                }
                echo '</div>'; // .lp-customer-courses-dashboard
            }

            echo '</div>'; // .tab-content-customer-courses
        }

        /**
         * Register controllers
         */
        public static function register_controllers($controllers)
        {
            $controllers[] = 'courses';
            return $controllers;
        }

        /**
         * Add menu item to LatePoint sidebar
         */
        public static function add_menu_item($menus, $user_role)
        {
            $course_menu = array(
                'id' => 'courses',
                'label' => __('Courses', 'latepoint-plus'),
                'icon' => 'latepoint-icon latepoint-icon-calendar',
                'link' => OsRouterHelper::build_link(['courses', 'index'])
            );

            $position = count($menus);
            foreach ($menus as $index => $menu) {
                // Find the Settings section label and place it right before
                if (isset($menu['small_label']) && $menu['small_label'] === __('Settings', 'latepoint')) {
                    $position = $index;
                    break;
                } elseif (isset($menu['id']) && $menu['id'] === 'settings') {
                    $position = $index;
                }
            }

            array_splice($menus, $position, 0, array($course_menu));

            return $menus;
        }

        /**
         * Enqueue admin scripts and styles
         */
        public static function enqueue_admin_assets()
        {
            wp_enqueue_media();

            wp_enqueue_style(
                'latepoint-plus-courses-admin',
                LATEPOINT_PLUS_PLUGIN_URL . 'assets/courses/css/courses-admin.css',
                [],
                self::$module_version
            );

            wp_enqueue_script(
                'latepoint-plus-courses-admin',
                LATEPOINT_PLUS_PLUGIN_URL . 'assets/courses/js/courses-admin.js',
                ['jquery'],
                self::$module_version,
                true
            );
        }

        /**
         * Get views path
         */
        public static function get_views_path()
        {
            return self::get_module_path('views/courses/');
        }
    }

endif;
