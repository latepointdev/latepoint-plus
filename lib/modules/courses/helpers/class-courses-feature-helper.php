<?php
/**
 * Courses Feature Helper
 *
 * Handles customer-facing functionality:
 * - [latepoint_courses] shortcode
 * - Course checkout (summary → payment → enrolment)
 * - Front-end assets
 */

if (!defined('ABSPATH'))
    exit;

if (!class_exists('OsPlusCoursesFeatureHelper')):

    class OsPlusCoursesFeatureHelper
    {
        /**
         * Initialize front-end hooks
         */
        public static function init()
        {
            // Register shortcode
            add_shortcode('latepoint_courses', [__CLASS__, 'render_courses_shortcode']);

            // Enqueue front-end assets on pages with shortcode
            add_action('wp_enqueue_scripts', [__CLASS__, 'maybe_enqueue_front_assets']);

            // AJAX — checkout panel (summary + coupon + payment options)
            add_action('wp_ajax_lp_course_checkout', [__CLASS__, 'ajax_course_checkout']);
            add_action('wp_ajax_nopriv_lp_course_checkout', [__CLASS__, 'ajax_course_checkout']);

            // AJAX — confirm enrollment (process payment, create order)
            add_action('wp_ajax_lp_course_confirm', [__CLASS__, 'ajax_course_confirm']);
            add_action('wp_ajax_nopriv_lp_course_confirm', [__CLASS__, 'ajax_course_confirm']);

            // AJAX — apply coupon
            add_action('wp_ajax_lp_course_apply_coupon', [__CLASS__, 'ajax_apply_coupon']);
            add_action('wp_ajax_nopriv_lp_course_apply_coupon', [__CLASS__, 'ajax_apply_coupon']);

            // Handle course detail view via AJAX
            add_action('wp_ajax_lp_view_course', [__CLASS__, 'ajax_view_course']);
            add_action('wp_ajax_nopriv_lp_view_course', [__CLASS__, 'ajax_view_course']);
        }

        /**
         * Conditionally enqueue front-end CSS/JS
         */
        public static function maybe_enqueue_front_assets()
        {
            if (is_admin()) {
                return;
            }

            $deps = [];
            if (wp_style_is('latepoint-front', 'registered')) {
                $deps[] = 'latepoint-front';
            }

            wp_enqueue_style(
                'latepoint-plus-courses-front',
                LATEPOINT_PLUS_PLUGIN_URL . 'assets/courses/css/courses-front.css',
                $deps,
                '1.2.0'
            );

            wp_enqueue_script(
                'latepoint-plus-courses-front',
                LATEPOINT_PLUS_PLUGIN_URL . 'assets/courses/js/courses-front.js',
                ['jquery'],
                '1.2.0',
                true
            );

            wp_localize_script('latepoint-plus-courses-front', 'lp_courses', [
                'ajax_url' => admin_url('admin-ajax.php'),
                'nonce'    => wp_create_nonce('lp_courses_nonce'),
                'i18n'     => [
                    'enrolled'        => __('Enrolled!', 'latepoint-plus'),
                    'confirming'      => __('Confirming enrolment...', 'latepoint-plus'),
                    'error'           => __('Something went wrong. Please try again.', 'latepoint-plus'),
                    'loading'         => __('Loading...', 'latepoint-plus'),
                    'applying_coupon' => __('Applying...', 'latepoint-plus')
                ]
            ]);

            // On cabinet page: auto-activate the My Courses tab when ?lp_tab=courses
            add_action('wp_footer', function () {
                echo "<script>
(function(){
    var params = new URLSearchParams(window.location.search);
    if (params.get('lp_tab') === 'courses') {
        jQuery(function($){
            var \$trigger = $('[data-tab-target=\".tab-content-customer-courses\"]');
            if (\$trigger.length) { \$trigger.trigger('click'); }
        });
    }
})();
</script>";
            });
        }


        /**
         * Render the [latepoint_courses] shortcode
         */
        public static function render_courses_shortcode($atts = [])
        {
            $atts = shortcode_atts([
                'status' => 'published',
                'service' => '',
                'limit' => 12,
                'columns' => 3,
            ], $atts, 'latepoint_courses');

            $course_model = new OsCourseModel();
            $course_model->where(['status' => sanitize_text_field($atts['status'])]);

            if (!empty($atts['service'])) {
                $course_model->where(['service_id' => intval($atts['service'])]);
            }

            $courses = $course_model->set_limit(intval($atts['limit']))
                ->order_by('created_at DESC')
                ->get_results_as_models();

            if (empty($courses)) {
                return '<div class="lp-courses-empty"><p>' . __('No courses available at the moment.', 'latepoint-plus') . '</p></div>';
            }

            ob_start();
            $columns = max(1, min(4, intval($atts['columns'])));
            ?>
            <div class="lp-courses-catalogue lp-courses-cols-<?php echo $columns; ?>">
                <?php
                $logged_customer_id = class_exists('OsAuthHelper') && method_exists('OsAuthHelper', 'get_logged_in_customer_id')
                    ? OsAuthHelper::get_logged_in_customer_id()
                    : false;

                foreach ($courses as $course):
                    $session_count = $course->get_session_count();
                    $enrolment_count = $course->get_enrolment_count();
                    $spots_left = ($course->max_attendees > 0) ? max(0, $course->max_attendees - $enrolment_count) : -1;
                    $sessions = $course->get_sessions();
                    $first_session = !empty($sessions) ? $sessions[0] : null;
                    $last_session = !empty($sessions) ? end($sessions) : null;

                    $service = class_exists('OsServiceModel') ? new OsServiceModel($course->service_id) : null;
                    $image_url = ($service && !$service->is_new_record() && method_exists($service, 'get_selection_image_url'))
                        ? $service->get_selection_image_url()
                        : '';

                    $is_enrolled = false;
                    if ($logged_customer_id) {
                        $enrolment_check = new OsCourseEnrolmentModel();
                        $is_enrolled = $enrolment_check->where(['course_id' => $course->id, 'customer_id' => $logged_customer_id, 'status' => 'enrolled'])->count() > 0;
                    }
                    ?>
                    <div class="lp-course-card" data-course-id="<?php echo esc_attr($course->id); ?>">
                        <div class="lp-course-card-image" style="background-image: url('<?php echo esc_url($image_url); ?>');">
                            <?php if ($is_enrolled): ?>
                                <span class="lp-course-badge-enrolled"><i class="latepoint-icon latepoint-icon-check"></i>
                                    <?php _e('Enrolled', 'latepoint-plus'); ?></span>
                            <?php elseif ($spots_left === 0): ?>
                                <span class="lp-course-badge-full"><?php _e('Full', 'latepoint-plus'); ?></span>
                            <?php endif; ?>
                        </div>
                        <div class="lp-course-card-content">
                            <h3 class="lp-course-card-title"><?php echo esc_html($course->title); ?></h3>
                            <?php if ($course->description): ?>
                                <p class="lp-course-card-desc"><?php echo esc_html(wp_trim_words($course->description, 15)); ?></p>
                            <?php endif; ?>
                        </div>
                        <div class="lp-course-card-meta">
                            <div class="lp-course-meta-item">
                                <i class="latepoint-icon latepoint-icon-calendar"></i>
                                <span><?php echo intval($session_count); ?>                 <?php _e('sessions', 'latepoint-plus'); ?></span>
                            </div>
                            <?php if ($first_session && $last_session): ?>
                                <div class="lp-course-meta-item">
                                    <i class="latepoint-icon latepoint-icon-clock"></i>
                                    <span><?php echo esc_html($first_session->get_formatted_date()); ?></span>
                                </div>
                            <?php endif; ?>
                            <div class="lp-course-meta-item">
                                <i class="latepoint-icon latepoint-icon-users"></i>
                                <span>
                                    <?php if ($spots_left >= 0): ?>
                                        <?php echo intval($spots_left); ?>                     <?php _e('spots left', 'latepoint-plus'); ?>
                                    <?php else: ?>
                                        <?php _e('Open enrollment', 'latepoint-plus'); ?>
                                    <?php endif; ?>
                                </span>
                            </div>
                            <div class="lp-course-meta-item lp-course-meta-price">
                                <strong><?php echo esc_html($course->get_formatted_price()); ?></strong>
                            </div>
                        </div>
                        <div class="lp-course-card-actions">
                            <button type="button" class="latepoint-btn latepoint-btn-outline lp-course-details-btn" data-course-id="<?php echo esc_attr($course->id); ?>">
                                <?php _e('Details', 'latepoint-plus'); ?>
                            </button>
                            <?php if ($is_enrolled): ?>
                                <a href="<?php echo esc_url(add_query_arg('lp_tab', 'courses', OsSettingsHelper::get_customer_dashboard_url())); ?>"
                                    class="latepoint-btn latepoint-btn-primary lp-course-cabinet-btn">
                                    <?php _e('View Course', 'latepoint-plus'); ?>
                                </a>
                            <?php elseif ($spots_left !== 0): ?>
                                <button type="button" class="latepoint-btn latepoint-btn-primary lp-course-enrol-btn" data-course-id="<?php echo esc_attr($course->id); ?>">
                                    <?php _e('Enrol', 'latepoint-plus'); ?>
                                </button>
                            <?php endif; ?>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>



            <?php
            return ob_get_clean();
        }

        /**
         * AJAX: View course details
         */
        public static function ajax_view_course()
        {
            check_ajax_referer('lp_courses_nonce', 'nonce');

            $course_id = intval($_POST['course_id'] ?? 0);
            $course = new OsCourseModel($course_id);

            if ($course->is_new_record()) {
                wp_send_json_error(['message' => __('Course not found', 'latepoint-plus')]);
            }

            $sessions = $course->get_sessions();
            $enrolment_count = $course->get_enrolment_count();
            $spots_left = ($course->max_attendees > 0) ? max(0, $course->max_attendees - $enrolment_count) : -1;

            ob_start();
            ?>
            <div class="latepoint-w latepoint-lightbox-form lp-course-detail-wrap">
                <div
                    class="latepoint-booking-form-element latepoint-color-<?php echo esc_attr(OsSettingsHelper::get_booking_form_color_scheme()); ?> latepoint-border-radius-<?php echo esc_attr(OsSettingsHelper::get_booking_form_border_radius()); ?>">
                    <div class="latepoint-form-w">
                        <div class="latepoint-form">
                            <div class="latepoint-heading-w">
                                <div class="lp-detail-heading-inner">
                                    <div class="lp-detail-course-icon"><i class="latepoint-icon-common-03"></i></div>
                                    <h3 class="os-heading-text"><?php echo esc_html($course->title); ?></h3>
                                </div>
                            </div>
                            <div class="latepoint-body lp-detail-modal-body">
                                <?php if ($course->description): ?>
                                    <p class="lp-modal-desc">
                                        <?php echo nl2br(esc_html($course->description)); ?>
                                    </p>
                                <?php endif; ?>

                                <div class="lp-modal-info-grid">
                                    <div class="lp-info-pill lp-info-pill-service">
                                        <i class="latepoint-icon-box"></i>
                                        <div class="lp-info-pill-content">
                                            <span class="lp-info-pill-label"><?php _e('Service', 'latepoint-plus'); ?></span>
                                            <span class="lp-info-pill-val"><?php echo esc_html($course->get_service_name()); ?></span>
                                        </div>
                                    </div>
                                    <div class="lp-info-pill lp-info-pill-price">
                                        <i class="latepoint-icon-tag"></i>
                                        <div class="lp-info-pill-content">
                                            <span class="lp-info-pill-label"><?php _e('Price', 'latepoint-plus'); ?></span>
                                            <span class="lp-info-pill-val"><?php echo esc_html($course->get_formatted_price()); ?></span>
                                        </div>
                                    </div>
                                    <?php if ($spots_left >= 0): ?>
                                        <div class="lp-info-pill lp-info-pill-spots <?php echo ($spots_left === 0) ? 'is-full' : ''; ?>">
                                            <i class="latepoint-icon-users"></i>
                                            <div class="lp-info-pill-content">
                                                <span class="lp-info-pill-label"><?php _e('Spots Left', 'latepoint-plus'); ?></span>
                                                <span class="lp-info-pill-val"><?php echo intval($spots_left); ?></span>
                                            </div>
                                        </div>
                                    <?php endif; ?>
                                </div>

                                <h4 class="os-step-subheading lp-modal-sessions-heading">
                                    <i class="latepoint-icon-calendar"></i>
                                    <?php _e('Session Schedule', 'latepoint-plus'); ?>
                                </h4>

                                <?php if (empty($sessions)): ?>
                                    <p class="lp-modal-no-sessions"><?php _e('No sessions scheduled yet.', 'latepoint-plus'); ?></p>
                                <?php else: ?>
                                    <div class="lp-modal-sessions">
                                        <?php foreach ($sessions as $session): ?>
                                            <div class="lp-modal-session-row">
                                                <div class="lp-session-left">
                                                    <span class="lp-modal-session-day"><?php echo esc_html($session->get_day_name()); ?></span>
                                                    <span class="lp-modal-session-date"><?php echo esc_html($session->get_formatted_date()); ?></span>
                                                </div>
                                                <div class="lp-session-right">
                                                    <span class="lp-modal-session-time"><i class="latepoint-icon-clock"></i> <?php echo esc_html($session->get_formatted_time()); ?></span>
                                                    <span class="lp-modal-session-dur"><?php echo intval($session->duration); ?> min</span>
                                                </div>
                                            </div>
                                        <?php endforeach; ?>
                                    </div>
                                <?php endif; ?>
                            </div>
                            <?php if ($spots_left !== 0): ?>
                                <div class="latepoint-footer lp-detail-footer">
                                    <button type="button" class="latepoint-btn latepoint-btn-primary lp-course-enrol-btn"
                                        data-course-id="<?php echo esc_attr($course->id); ?>">
                                        <span><?php _e('Enrol Now', 'latepoint-plus'); ?></span>
                                        <i class="latepoint-icon-arrow-2-right"></i>
                                    </button>
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            </div>
            <?php
            $html = ob_get_clean();

            wp_send_json_success(['html' => $html]);
        }

        /**
         * AJAX: Show checkout panel
         * Returns HTML with order summary, coupon input, and payment options
         */
        public static function ajax_course_checkout()
        {
            check_ajax_referer('lp_courses_nonce', 'nonce');

            // Customer must be logged in
            $customer = OsAuthHelper::get_logged_in_customer();
            if (!$customer || !$customer->id) {
                wp_send_json_error([
                    'message' => __('Please log in to enrol in a course.', 'latepoint-plus'),
                    'login_required' => true
                ]);
            }

            $course_id = intval($_POST['course_id'] ?? 0);
            $course = new OsCourseModel($course_id);

            if ($course->is_new_record() || $course->status !== 'published') {
                wp_send_json_error(['message' => __('Course not found or unavailable.', 'latepoint-plus')]);
            }

            // Check capacity
            $enrolment_count = $course->get_enrolment_count();
            if ($course->max_attendees > 0 && $enrolment_count >= $course->max_attendees) {
                wp_send_json_error(['message' => __('This course is full.', 'latepoint-plus')]);
            }

            // Check if already enrolled
            $existing = new OsCourseEnrolmentModel();
            $existing = $existing->where(['course_id' => $course->id, 'customer_id' => $customer->id, 'status' => 'enrolled'])->get_results_as_models();
            if (!empty($existing)) {
                wp_send_json_error(['message' => __('You are already enrolled in this course.', 'latepoint-plus')]);
            }

            // Get sessions
            $sessions = $course->get_sessions();
            if (empty($sessions)) {
                wp_send_json_error(['message' => __('This course has no sessions scheduled.', 'latepoint-plus')]);
            }

            $course_price = $course->get_calculated_price();
            $formatted_price = $course->get_formatted_price();

            // Check payment settings
            $pay_now_enabled = false;
            $pay_later_enabled = false;
            if (class_exists('OsPaymentsHelper')) {
                $now_methods = OsPaymentsHelper::get_enabled_payment_methods_for_payment_time(LATEPOINT_PAYMENT_TIME_NOW);
                $later_methods = OsPaymentsHelper::get_enabled_payment_methods_for_payment_time(LATEPOINT_PAYMENT_TIME_LATER);
                $pay_now_enabled = !empty($now_methods);
                $pay_later_enabled = !empty($later_methods);
            }

            ob_start();
            ?>
            <div class="latepoint-w latepoint-lightbox-form latepoint-with-summary latepoint-show-side-panel latepoint-summary-is-open lp-checkout"
                data-course-id="<?php echo esc_attr($course->id); ?>">
                <div
                    class="latepoint-booking-form-element latepoint-color-<?php echo esc_attr(OsSettingsHelper::get_booking_form_color_scheme()); ?> latepoint-border-radius-<?php echo esc_attr(OsSettingsHelper::get_booking_form_border_radius()); ?>">

                    <!-- LEFT PANEL: Order summary -->
                    <div class="latepoint-side-panel">
                        <div class="os-summary-contents">
                            <!-- Course name shown once as header -->
                            <div class="lp-summary-course-header">
                                <div class="lp-summary-course-icon"><i class="latepoint-icon-common-03"></i></div>
                                <div class="lp-summary-course-title"><?php echo esc_html($course->title); ?></div>
                            </div>

                            <div class="os-summary-items lp-session-list">
                                <?php foreach ($sessions as $i => $session): ?>
                                    <div class="lp-session-row">
                                        <span class="lp-session-num"><?php echo ($i + 1); ?></span>
                                        <div class="lp-session-info">
                                            <span class="lp-session-date">
                                                <?php echo esc_html($session->get_day_name()); ?>,
                                                <?php echo esc_html($session->get_formatted_date()); ?>
                                            </span>
                                            <span class="lp-session-time">
                                                <i class="latepoint-icon-clock"></i>
                                                <?php echo esc_html($session->get_formatted_time()); ?>
                                                <em>(<?php echo intval($session->duration); ?> min)</em>
                                            </span>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            </div>

                            <div class="os-cart-amounts">
                                <div class="os-cart-amount-row os-cart-subtotal-row">
                                    <div class="os-cart-amount-label"><?php _e('Course price', 'latepoint-plus'); ?></div>
                                    <div class="os-cart-amount-value lp-checkout-amount"><?php echo esc_html($formatted_price); ?>
                                    </div>
                                </div>
                                <div class="os-cart-amount-row os-cart-discount-row lp-checkout-discount-row" style="display:none;">
                                    <div class="os-cart-amount-label"><?php _e('Discount', 'latepoint-plus'); ?></div>
                                    <div class="os-cart-amount-value lp-checkout-discount-amount"></div>
                                </div>
                                <div class="os-cart-amount-row os-cart-discount-row lp-checkout-gift-card-row"
                                    style="display:none;">
                                    <div class="os-cart-amount-label"><?php _e('Gift Card', 'latepoint-plus'); ?></div>
                                    <div class="os-cart-amount-value lp-checkout-gift-card-amount"></div>
                                </div>
                            </div>

                            <div class="os-cart-summary-separator"></div>

                            <div class="os-cart-amounts os-cart-total">
                                <div class="os-cart-amount-row os-cart-total-row">
                                    <div class="os-cart-amount-label"><?php _e('Total', 'latepoint-plus'); ?></div>
                                    <div class="os-cart-amount-value lp-checkout-total"><?php echo esc_html($formatted_price); ?>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- RIGHT PANEL: Payment form -->
                    <div class="latepoint-form-w">
                        <form class="latepoint-form">
                            <div class="latepoint-heading-w">
                                <h3 class="os-heading-text"><?php echo esc_html($course->title); ?></h3>
                            </div>
                            <div class="latepoint-body">
                                <div class="latepoint-step-content-w">

                                    <!-- Section 1: Payment Method Card -->
                                    <div class="lp-checkout-section-card">
                                        <div class="latepoint-step-content-header">
                                            <h4 class="os-step-subheading"><i class="latepoint-icon-credit-card"></i> <?php _e('Payment Options', 'latepoint-plus'); ?></h4>
                                        </div>
                                        <div class="lp-checkout-payment-methods lp-payment-options-wrap">
                                            <?php if ($course_price > 0): ?>
                                                <?php if ($pay_later_enabled): ?>
                                                    <div class="os-payment-method-w lp-checkout-payment-option selected">
                                                        <input type="radio" name="payment_method" value="pay_later" checked
                                                            id="pay_method_pay_later" class="latepoint-payment-method-radio" />
                                                        <label for="pay_method_pay_later" class="os-payment-method-label">
                                                            <div class="os-payment-method-icon"><i class="latepoint-icon-credit-card"></i></div>
                                                            <div class="os-payment-method-info">
                                                                <div class="os-payment-method-name"><?php _e('Pay Later', 'latepoint-plus'); ?></div>
                                                                <div class="os-payment-method-desc"><?php _e('Pay at the time of service', 'latepoint-plus'); ?></div>
                                                            </div>
                                                        </label>
                                                    </div>
                                                <?php endif; ?>
                                                <?php if ($pay_now_enabled): ?>
                                                    <?php
                                                    $now_methods = OsPaymentsHelper::get_enabled_payment_methods_for_payment_time(LATEPOINT_PAYMENT_TIME_NOW);
                                                    $flat_processors = [];
                                                    foreach ($now_methods as $method_type => $procs) {
                                                        foreach ($procs as $proc_code => $proc_info) {
                                                            $flat_processors[$proc_code] = $proc_info;
                                                        }
                                                    }
                                                    foreach ($flat_processors as $processor_code => $method_info):
                                                        $method_name = $method_info['label'] ?? ucfirst($processor_code);
                                                        $checked = (!$pay_later_enabled) ? 'checked' : '';
                                                        $selected_class = (!$pay_later_enabled) ? 'selected' : '';
                                                        ?>
                                                        <div class="os-payment-method-w lp-checkout-payment-option <?php echo $selected_class; ?>">
                                                            <input type="radio" name="payment_method"
                                                                value="<?php echo esc_attr($processor_code); ?>" <?php echo $checked; ?>
                                                                id="pay_method_<?php echo esc_attr($processor_code); ?>"
                                                                class="latepoint-payment-method-radio" />
                                                            <label for="pay_method_<?php echo esc_attr($processor_code); ?>"
                                                                class="os-payment-method-label">
                                                                <div class="os-payment-method-icon">
                                                                    <?php if (!empty($method_info['image_url'])): ?>
                                                                        <img class="lp-payment-method-icon" src="<?php echo esc_url($method_info['image_url']); ?>" alt="">
                                                                    <?php else: ?>
                                                                        <i class="latepoint-icon-credit-card"></i>
                                                                    <?php endif; ?>
                                                                </div>
                                                                <div class="os-payment-method-info">
                                                                    <div class="os-payment-method-name"><?php echo esc_html($method_name); ?></div>
                                                                </div>
                                                            </label>
                                                        </div>
                                                    <?php endforeach; ?>
                                                    <!-- Payment processor dropin container -->
                                                    <div class="lp-course-processor-wrappers">
                                                        <?php
                                                            $fake_cart = new OsCartModel();
                                                            $fake_cart->payment_time = LATEPOINT_PAYMENT_TIME_NOW;
                                                            $fake_cart->payment_method = LATEPOINT_PAYMENT_METHOD_CARD;
                                                            $fake_cart->payment_processor = array_key_first($flat_processors) ?: 'stripe';
                                                            do_action('latepoint_step_payment__pay_content', $fake_cart);
                                                        ?>
                                                    </div>
                                                    <input type="hidden" name="cart[payment_processor]" id="course_payment_processor" value="<?php echo esc_attr(array_key_first($flat_processors) ?: 'stripe'); ?>" />
                                                    <input type="hidden" name="cart[charge_amount]" id="course_charge_amount" value="<?php echo floatval($course_price); ?>" />
                                                    <input type="hidden" name="cart[payment_time]" value="now" />
                                                    <input type="hidden" name="cart[payment_method]" value="card" />
                                                    <script>
                                                        jQuery(function($){
                                                            var $form = $('.lp-payment-options-wrap');
                                                            var checkedVal = $form.find('input[name="payment_method"]:checked').val();
                                                            if (checkedVal && checkedVal !== 'pay_later') {
                                                                $form.find('[name="cart[payment_processor]"]').val(checkedVal);
                                                                $form.trigger('latepoint:initPaymentMethod');
                                                            }
                                                        });
                                                    </script>
                                                <?php endif; ?>
                                            <?php else: ?>
                                                <input type="hidden" name="payment_method" value="free" />
                                                <p class="latepoint-checkout-note">
                                                    <?php _e('This course is free! Click confirm to enrol.', 'latepoint-plus'); ?>
                                                </p>
                                            <?php endif; ?>
                                        </div>
                                    </div>

                                    <!-- Section 2: Coupon / Promo Code Card -->
                                    <?php if ($course_price > 0): ?>
                                        <div class="lp-checkout-section-card">
                                            <div class="latepoint-step-content-header">
                                                <h4 class="os-step-subheading"><i class="latepoint-icon-tag"></i> <?php _e('Have a coupon or gift card?', 'latepoint-plus'); ?></h4>
                                            </div>
                                            <div class="lp-checkout-coupon-input-wrap">
                                                <input type="text" name="coupon_code" class="latepoint-input lp-checkout-coupon-input"
                                                    placeholder="<?php esc_attr_e('Enter promo code', 'latepoint-plus'); ?>" />
                                                <button type="button"
                                                    class="latepoint-btn latepoint-btn-secondary lp-checkout-coupon-apply"><?php _e('Apply', 'latepoint-plus'); ?></button>
                                            </div>
                                            <div class="lp-checkout-coupon-msg"></div>
                                        </div>
                                    <?php endif; ?>

                                </div>
                            </div>
                            <div class="latepoint-footer">
                                <button type="button" class="latepoint-btn latepoint-btn-white lp-checkout-back-btn">
                                    <i class="latepoint-icon-arrow-2-left"></i>
                                    <span><?php _e('Back', 'latepoint-plus'); ?></span>
                                </button>
                                <button type="button" class="latepoint-btn latepoint-btn-primary lp-checkout-confirm-btn"
                                    data-course-id="<?php echo esc_attr($course->id); ?>">
                                    <span><?php echo ($course_price > 0) ? __('Confirm &amp; Enrol', 'latepoint-plus') : __('Confirm Enrolment', 'latepoint-plus'); ?></span>
                                    <i class="latepoint-icon-check"></i>
                                </button>
                            </div>
                        </form>
                    </div>

                </div>
            </div>
            <?php
            $html = ob_get_clean();

            wp_send_json_success([
                'html' => $html,
                'price' => $course_price,
            ]);

        }

        /**
         * AJAX: Apply coupon or gift card code to course
         */
        public static function ajax_apply_coupon()
        {
            check_ajax_referer('lp_courses_nonce', 'nonce');

            $course_id = intval($_POST['course_id'] ?? 0);
            $code = sanitize_text_field($_POST['coupon_code'] ?? '');

            if (empty($code)) {
                wp_send_json_error(['message' => __('Please enter a code.', 'latepoint-plus')]);
            }

            $course = new OsCourseModel($course_id);
            if ($course->is_new_record()) {
                wp_send_json_error(['message' => __('Course not found.', 'latepoint-plus')]);
            }

            $course_price = $course->get_calculated_price();
            $code_upper = strtoupper(trim($code));

            // ── Gift Card check ──────────────────────────────────────
            if (class_exists('OsGiftCardsHelper') && method_exists('OsGiftCardsHelper', 'is_gift_card_code')) {
                if (OsGiftCardsHelper::looks_like_gift_card_code($code_upper) && OsGiftCardsHelper::throttle_blocked('apply')) {
                    wp_send_json_error(['message' => OsGiftCardsHelper::throttle_message()]);
                }
                $gc_result = OsGiftCardsHelper::is_gift_card_code($code_upper);
                if ($gc_result['is_gift_card']) {
                    $customer = OsAuthHelper::get_logged_in_customer();
                    $gc_validation = OsGiftCardsHelper::validate_gift_card_for_use($code_upper, null, $customer ? $customer->id : null);
                    if (!$gc_validation['is_valid']) {
                        OsGiftCardsHelper::throttle_hit('apply');
                        wp_send_json_error(['message' => $gc_validation['message']]);
                    }
                    $gift_card = $gc_validation['gift_card'];
                    $credit = OsGiftCardsHelper::calculate_credit_to_apply($gift_card, $course_price);
                    $new_total = max(0, $course_price - $credit);
                    wp_send_json_success([
                        'type' => 'gift_card',
                        'gift_card_code' => $gift_card->code,
                        'credit' => $credit,
                        'credit_formatted' => (class_exists('OsMoneyHelper') ? OsMoneyHelper::format_price($credit) : '$' . number_format($credit, 2)),
                        'new_total' => $new_total,
                        'new_total_formatted' => (class_exists('OsMoneyHelper') ? OsMoneyHelper::format_price($new_total) : '$' . number_format($new_total, 2)),
                        'message' => sprintf(
                            __('Gift card applied! Credit: %s (balance: %s)', 'latepoint-plus'),
                            (class_exists('OsMoneyHelper') ? OsMoneyHelper::format_price($credit) : '$' . number_format($credit, 2)),
                            (class_exists('OsMoneyHelper') ? OsMoneyHelper::format_price($gift_card->current_balance) : '$' . number_format($gift_card->current_balance, 2))
                        ),
                    ]);
                } elseif (OsGiftCardsHelper::looks_like_gift_card_code($code_upper)) {
                    // Looks like one of ours but is not: count it as a guess (unless it is a real coupon).
                    if (!self::find_coupon($code_upper)) {
                        OsGiftCardsHelper::throttle_hit('apply');
                    }
                }
            }

            // ── Coupon check ─────────────────────────────────────────
            $check = self::check_coupon($code_upper, $course_price);
            if (is_wp_error($check)) {
                wp_send_json_error(['message' => $check->get_error_message()]);
            }
            $coupon = $check['coupon'];
            $discount = $check['discount'];

            $new_total = max(0, $course_price - $discount);
            wp_send_json_success([
                'type' => 'coupon',
                'discount' => $discount,
                'discount_formatted' => (class_exists('OsMoneyHelper') ? OsMoneyHelper::format_price($discount) : '$' . number_format($discount, 2)),
                'new_total' => $new_total,
                'new_total_formatted' => (class_exists('OsMoneyHelper') ? OsMoneyHelper::format_price($new_total) : '$' . number_format($new_total, 2)),
                'message' => sprintf(__('Coupon "%s" applied! %s off', 'latepoint-plus'), $coupon->code, $coupon->readable_discount()),
            ]);
        }

        /**
         * Find an ordinary coupon by code (or null).
         */
        private static function find_coupon($code_upper)
        {
            if (!class_exists('OsCouponsHelper') || !class_exists('OsCouponModel')) {
                return null;
            }
            $coupons = OsCouponsHelper::get_coupon_by_code($code_upper);
            if (empty($coupons)) {
                return null;
            }
            return is_array($coupons) ? $coupons[0] : $coupons;
        }

        /**
         * Validate a coupon for a price: it exists, its dates are current and it gives a
         * discount. Used both when the code is applied and again when the enrolment is
         * confirmed, so an expired coupon cannot be posted straight to the confirm step.
         *
         * @return array|WP_Error {coupon, discount}
         */
        private static function check_coupon($code_upper, $price)
        {
            $coupon = self::find_coupon($code_upper);
            if (!$coupon) {
                return new WP_Error('invalid', __('Invalid or expired code.', 'latepoint-plus'));
            }

            if (!empty($coupon->active_from) && strtotime($coupon->active_from) > time()) {
                return new WP_Error('not_active', __('This coupon is not yet active.', 'latepoint-plus'));
            }
            if (!empty($coupon->active_to) && strtotime($coupon->active_to) < time()) {
                return new WP_Error('expired', __('This coupon has expired.', 'latepoint-plus'));
            }

            $discount = 0;
            if ($coupon->discount_type === 'percent') {
                $discount = ($price * floatval($coupon->discount_value)) / 100;
            } elseif ($coupon->discount_type === 'fixed') {
                $discount = floatval($coupon->discount_value);
            }
            $discount = round(min($discount, $price), 4);

            if ($discount <= 0) {
                return new WP_Error('no_discount', __('This coupon does not apply to this course.', 'latepoint-plus'));
            }

            return array('coupon' => $coupon, 'discount' => $discount);
        }

        /**
         * Reference stored on a card payment made for a course, so that payment cannot be
         * reused for another course or another customer.
         */
        public static function payment_reference($course_id, $customer_id)
        {
            return 'course:' . (int) $course_id . ':' . (int) $customer_id;
        }

        /**
         * Work out what a customer owes for a course: coupon (dates checked), then gift card
         * credit (customer checked). Read-only. Used by the confirm step and by the card
         * payment step, so both always agree on the amount.
         *
         * @return array|WP_Error
         */
        public static function quote($course, $customer, $coupon_code, $gift_card_code)
        {
            $course_price = round((float) $course->get_calculated_price(), 4);
            $discount = 0;
            $gift_card = null;
            $gift_card_credit = 0;

            if (!empty($coupon_code)) {
                $check = self::check_coupon(strtoupper(trim($coupon_code)), $course_price);
                if (is_wp_error($check)) {
                    return $check;
                }
                $discount = $check['discount'];
            }
            $price_after_coupon = max(0, $course_price - $discount);

            if (!empty($gift_card_code)) {
                if (!class_exists('OsGiftCardsHelper') || !method_exists('OsGiftCardsHelper', 'is_gift_card_code')) {
                    return new WP_Error('no_gift_cards', __('Gift cards are not available.', 'latepoint-plus'));
                }
                $validation = OsGiftCardsHelper::validate_gift_card_for_use(strtoupper(trim($gift_card_code)), null, $customer ? $customer->id : null);
                if (!$validation['is_valid']) {
                    return new WP_Error('gift_card', $validation['message']);
                }
                $gift_card = $validation['gift_card'];
                $gift_card_credit = OsGiftCardsHelper::calculate_credit_to_apply($gift_card, $price_after_coupon);
            }

            return array(
                'course_price' => $course_price,
                'discount' => $discount,
                'gift_card' => $gift_card,
                'gift_card_credit' => $gift_card_credit,
                'final_price' => max(0, round($price_after_coupon - $gift_card_credit, 4)),
            );
        }

        /**
         * Used by the Airwallex module when a card payment is started from a course checkout:
         * returns the amount to charge (calculated here) and the reference to put on the
         * payment, or a WP_Error.
         */
        public static function card_payment_details($course_id, $coupon_code, $gift_card_code)
        {
            $customer = class_exists('OsAuthHelper') ? OsAuthHelper::get_logged_in_customer() : null;
            if (!$customer || empty($customer->id)) {
                return new WP_Error('login', __('Please sign in to enrol.', 'latepoint-plus'));
            }
            $course = new OsCourseModel(intval($course_id));
            if ($course->is_new_record() || $course->status !== 'published') {
                return new WP_Error('course', __('Course not found or unavailable.', 'latepoint-plus'));
            }
            $quote = self::quote($course, $customer, sanitize_text_field($coupon_code), sanitize_text_field($gift_card_code));
            if (is_wp_error($quote)) {
                return $quote;
            }
            return array(
                'amount' => $quote['final_price'],
                'reference' => self::payment_reference($course->id, $customer->id),
            );
        }

        /**
         * Hold a database lock while enrolling, so two people taking the last place (or one
         * person double-clicking) cannot both pass the capacity and "already enrolled"
         * checks. Released automatically when the request ends.
         */
        private static function lock_course($course_id)
        {
            global $wpdb;
            $name = 'lp_course_enrol_' . $wpdb->prefix . (int) $course_id;
            $got = $wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s, 10)', $name));
            if ((int) $got !== 1) {
                return false;
            }
            register_shutdown_function(function () use ($name) {
                global $wpdb;
                if ($wpdb) {
                    $wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)', $name));
                }
            });
            return true;
        }

        /**
         * AJAX: Confirm enrollment — creates order, bookings, and enrolment
         */
        public static function ajax_course_confirm()
        {
            check_ajax_referer('lp_courses_nonce', 'nonce');

            // Customer must be logged in
            $customer = OsAuthHelper::get_logged_in_customer();
            if (!$customer || !$customer->id) {
                wp_send_json_error([
                    'message' => __('Please log in to enrol in a course.', 'latepoint-plus'),
                    'login_required' => true
                ]);
            }

            $course_id = intval($_POST['course_id'] ?? 0);
            $coupon_code = sanitize_text_field($_POST['coupon_code'] ?? '');
            $gift_card_code = sanitize_text_field($_POST['gift_card_code'] ?? '');
            $payment_method = sanitize_text_field($_POST['payment_method'] ?? 'pay_later');
            $intent_id = sanitize_text_field($_POST['airwallex_payment_intent_id'] ?? '');

            $course = new OsCourseModel($course_id);

            if ($course->is_new_record() || $course->status !== 'published') {
                wp_send_json_error(['message' => __('Course not found or unavailable.', 'latepoint-plus')]);
            }

            // One enrolment at a time per course: the checks below and the enrolment record
            // that makes them true must not interleave with another request.
            if (!self::lock_course($course->id)) {
                wp_send_json_error(['message' => __('The course is busy right now. Please try again in a moment.', 'latepoint-plus')]);
            }

            // Check capacity
            $enrolment_count = $course->get_enrolment_count();
            if ($course->max_attendees > 0 && $enrolment_count >= $course->max_attendees) {
                wp_send_json_error(['message' => __('This course is full.', 'latepoint-plus')]);
            }

            // Check if already enrolled
            $existing = new OsCourseEnrolmentModel();
            $existing = $existing->where(['course_id' => $course->id, 'customer_id' => $customer->id, 'status' => 'enrolled'])->get_results_as_models();
            if (!empty($existing)) {
                wp_send_json_error(['message' => __('You are already enrolled in this course.', 'latepoint-plus')]);
            }

            // Get sessions
            $sessions = $course->get_sessions();
            if (empty($sessions)) {
                wp_send_json_error(['message' => __('This course has no sessions scheduled.', 'latepoint-plus')]);
            }

            // Price, worked out on the server from the course and the codes (never from the browser).
            $quote = self::quote($course, $customer, $coupon_code, $gift_card_code);
            if (is_wp_error($quote)) {
                wp_send_json_error(['message' => $quote->get_error_message()]);
            }
            $course_price = $quote['course_price'];
            $discount = $quote['discount'];
            $gift_card = $quote['gift_card'];
            $gift_card_credit = $quote['gift_card_credit'];
            $final_price = $quote['final_price'];

            // Payment. Nothing is taken at this step except what can be verified: a price of
            // zero needs no payment, "pay later" creates an unpaid order on purpose, and an
            // Airwallex payment is checked with Airwallex before the customer is enrolled.
            $payment_status = LATEPOINT_ORDER_PAYMENT_STATUS_NOT_PAID;
            $verified_intent_id = '';
            if ($final_price <= 0) {
                $payment_status = LATEPOINT_ORDER_PAYMENT_STATUS_FULLY_PAID;
            } elseif ($payment_method === 'airwallex') {
                $verified = class_exists('OsAirwallexPaymentHelper')
                    ? OsAirwallexPaymentHelper::verify_standalone_payment($intent_id, $final_price, self::payment_reference($course->id, $customer->id))
                    : new WP_Error('unavailable', __('Card payments are not available.', 'latepoint-plus'));
                if (is_wp_error($verified)) {
                    wp_send_json_error(['message' => $verified->get_error_message()]);
                }
                $payment_status = LATEPOINT_ORDER_PAYMENT_STATUS_FULLY_PAID;
                $verified_intent_id = $intent_id;
            } elseif ($payment_method !== 'pay_later') {
                wp_send_json_error(['message' => __('This payment method is not available for courses. Please pay by card or choose pay later.', 'latepoint-plus')]);
            }

            // Create order
            $order = new OsOrderModel();
            $order->customer_id = $customer->id;
            $order->status = LATEPOINT_ORDER_STATUS_OPEN;
            $order->fulfillment_status = LATEPOINT_ORDER_FULFILLMENT_STATUS_NOT_FULFILLED;
            $order->payment_status = $payment_status;
            $order->source_id = 'course_enrolment';
            $order->subtotal = $course_price;
            $order->total = $final_price;

            if (!empty($coupon_code) && $discount > 0) {
                $order->coupon_code = $coupon_code;
                $order->coupon_discount = $discount;
            }

            if (!$order->save()) {
                $errors = $order->get_error_messages();
                wp_send_json_error([
                    'message' => __('Failed to create order.', 'latepoint-plus')
                        . ($errors ? ' ' . $errors : '')
                ]);
            }

            // Invoice, created the same way LatePoint does when it converts a cart into an order.
            if (class_exists('OsInvoicesHelper')) {
                OsInvoicesHelper::create_invoices_for_new_order($order);
            }

            if ($verified_intent_id && class_exists('OsMetaHelper')) {
                OsMetaHelper::save_order_meta_by_key('airwallex_payment_intent_id', $verified_intent_id, $order->id);
            }

            // Record the verified card payment as a LatePoint transaction so the order, its
            // invoice and the reports all show it as paid.
            if ($verified_intent_id && $final_price > 0) {
                $transaction = new OsTransactionModel();
                $transaction->order_id = $order->id;
                $transaction->customer_id = $customer->id;
                $transaction->processor = 'airwallex';
                $transaction->payment_method = 'payment_card';
                $transaction->payment_portion = LATEPOINT_PAYMENT_PORTION_FULL;
                $transaction->kind = LATEPOINT_TRANSACTION_KIND_CAPTURE;
                $transaction->amount = OsMoneyHelper::pad_to_db_format($final_price);
                $transaction->status = LATEPOINT_TRANSACTION_STATUS_SUCCEEDED;
                $transaction->token = $verified_intent_id;
                if (class_exists('OsInvoicesHelper')) {
                    $invoice = OsInvoicesHelper::get_matching_invoice_for_transaction($transaction);
                    if (!$invoice->is_new_record()) {
                        $transaction->invoice_id = $invoice->id;
                    }
                }
                if ($transaction->save()) {
                    do_action('latepoint_transaction_created', $transaction);
                }
            }

            // Take the gift card credit through the shared, atomic path (checks balance,
            // expiry and customer inside one SQL statement and writes a complete ledger row).
            // If it cannot be taken the order is removed again: nobody gets a free enrolment.
            if ($gift_card && $gift_card_credit > 0) {
                $paid = OsGiftCardsHelper::process_gift_card_payment($gift_card, $order, $gift_card_credit, $customer->id);
                if (empty($paid['success'])) {
                    $order->delete();
                    wp_send_json_error(['message' => __('Your gift card could not be charged. It may have been used by another order. Please check the balance and try again.', 'latepoint-plus')]);
                }
            }

            // Create one booking per session — defer booking_created hooks until AFTER order_created
            // so the order is registered before the booking notifications go out.
            $bookings_created = 0;
            $created_bookings = [];
            $agent_id = $course->agent_id ?: 0;
            $location_id = $course->location_id ?: 0;

            // Get default location if none specified
            if (!$location_id && class_exists('OsLocationHelper') && method_exists('OsLocationHelper', 'get_default_location_id')) {
                $location_id = OsLocationHelper::get_default_location_id();
            }

            // If no agent specified, pick the first active agent connected to this service and location
            if (!$agent_id && $course->service_id) {
                if (class_exists('OsAgentHelper')) {
                    $agent_ids = OsAgentHelper::get_agent_ids_for_service_and_location($course->service_id, $location_id ?: false);
                    if (!empty($agent_ids)) {
                        $agent_id = (int) reset($agent_ids);
                    } elseif (method_exists('OsAgentHelper', 'get_default_agent_id')) {
                        $agent_id = (int) OsAgentHelper::get_default_agent_id();
                    }
                }
            }

            $service = new OsServiceModel($course->service_id);

            foreach ($sessions as $session) {
                // Create order item
                $order_item = new OsOrderItemModel();
                $order_item->order_id = $order->id;
                $order_item->variant = LATEPOINT_ITEM_VARIANT_BOOKING;

                // Build booking
                $booking = new OsBookingModel();
                $booking->service_id = $course->service_id;
                $booking->agent_id = $agent_id;
                $booking->location_id = $location_id;
                $booking->customer_id = $customer->id;
                $booking->start_date = $session->session_date;
                $booking->start_time = intval($session->start_time);
                $booking->duration = intval($session->duration);
                $booking->status = LATEPOINT_BOOKING_STATUS_APPROVED;
                $booking->buffer_before = intval($service->buffer_before ?? 0);
                $booking->buffer_after = intval($service->buffer_after ?? 0);

                // Calculate end time/date
                $total_minutes = intval($session->start_time) + intval($session->duration);
                $booking->end_time = $total_minutes % 1440;
                $extra_days = intdiv($total_minutes, 1440);
                if ($extra_days > 0 && !empty($session->session_date)) {
                    $booking->end_date = date('Y-m-d', strtotime($session->session_date . ' +' . $extra_days . ' days'));
                } else {
                    $booking->end_date = $session->session_date;
                }

                // Save the order item first, then the booking, then point the item at the saved
                // booking (LatePoint reads an order item's booking through item_data['id']).
                $order_item->item_data = wp_json_encode($booking->generate_params_for_booking_form());

                if ($order_item->save()) {
                    $booking->order_item_id = $order_item->id;
                    if ($booking->save()) {
                        $bookings_created++;
                        $item_data = json_decode($order_item->item_data, true);
                        if (!is_array($item_data)) {
                            $item_data = [];
                        }
                        $item_data['id'] = $booking->id;
                        $order_item->update_attributes(['item_data' => wp_json_encode($item_data)]);
                        // Store for deferred notification, do NOT fire booking_created yet
                        $created_bookings[] = $booking;
                    }
                }
            }

            if ($bookings_created === 0) {
                // Give any gift card credit back before the order goes away.
                if ($gift_card && $gift_card_credit > 0 && class_exists('OsGiftCardsHelper')) {
                    OsGiftCardsHelper::refund_order_credit($order->id, null, __('Course enrolment failed', 'latepoint-plus'));
                }
                $order->delete();
                wp_send_json_error(['message' => __('Could not create any bookings for this course.', 'latepoint-plus')]);
            }

            // Create enrolment record
            $enrolment = new OsCourseEnrolmentModel();
            $enrolment->course_id = $course->id;
            $enrolment->customer_id = $customer->id;
            $enrolment->order_id = $order->id;
            $enrolment->status = 'enrolled';
            $enrolment->save();

            // Fire course enrollment hook (for any custom workflows)
            do_action('latepoint_course_customer_enrolled', $enrolment, $course, $customer);

            /**
             * Fire order_created FIRST — this registers
             * the order as multi-booking (it counts bookings inside this hook at priority 5).
             * After this point, maybe_suppress_booking_email() will correctly suppress
             * individual booking_created emails for all sessions.
             */
            // The gift card was already settled above: stop the checkout gift card hook from
            // taking credit again because of a cart cookie in this browser.
            if (class_exists('OsGiftCardsFeatureHelper')) {
                OsGiftCardsFeatureHelper::$suppress_order_created = true;
            }
            do_action('latepoint_order_created', $order);
            if (class_exists('OsGiftCardsFeatureHelper')) {
                OsGiftCardsFeatureHelper::$suppress_order_created = false;
            }

            /**
             * Now fire booking_created for each booking.
             * For a course with 2+ sessions LatePoint sends these
             * individual emails; for a single-session course LatePoint sends the normal
             * booking confirmation as expected.
             */
            foreach ($created_bookings as $created_booking) {
                do_action('latepoint_booking_created', $created_booking);
            }

            // Run the "Course Enrolment" workflows. They use the first session's booking as their
            // data object, so every booking, customer, agent and service variable works in them.
            if (class_exists('OsProcessJobsHelper') && !empty($created_bookings)) {
                OsProcessJobsHelper::create_jobs_for_event('course_enrollment_created', [[
                    'model' => 'booking',
                    'id' => $created_bookings[0]->id,
                    'model_ready' => $created_bookings[0],
                ]]);
            }

            wp_send_json_success([
                'message' => sprintf(
                    __('Successfully enrolled! %d sessions booked.', 'latepoint-plus'),
                    $bookings_created
                ),
                'order_id' => $order->id,
                'bookings_created' => $bookings_created,
            ]);
        }
    }

endif;

