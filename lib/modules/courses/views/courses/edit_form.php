<?php
if (!defined('ABSPATH'))
    exit;
/**
 * Course Builder Edit Form (Side Panel)
 *
 * @var OsCourseModel $course
 * @var OsCourseSessionModel[] $sessions (may be empty for new)
 */
$is_new = $course->is_new_record();
$sessions = isset($sessions) ? $sessions : [];
?>
<div class="os-form-w">
    <form action="" data-os-action="<?php echo esc_attr(OsRouterHelper::build_route_name('courses', 'save')); ?>"
        data-os-after-call="latepoint_course_saved" data-os-pass-response="yes" method="post" id="lp-course-form">

        <div class="os-form-header">
            <h3><?php echo $is_new ? esc_html__('New Course', 'latepoint-plus') : esc_html__('Edit Course', 'latepoint-plus'); ?>
            </h3>
            <a href="#" class="latepoint-side-panel-close latepoint-side-panel-close-trigger">
                <i class="latepoint-icon latepoint-icon-x"></i>
            </a>
        </div>

        <div class="os-form-content">

            <?php if (!$is_new): ?>
                <input type="hidden" name="course[id]" value="<?php echo esc_attr($course->id); ?>">
            <?php endif; ?>

            <!-- ===== DETAILS ===== -->
            <div class="os-form-sub-header">
                <h3><?php esc_html_e('Course Details', 'latepoint-plus'); ?></h3>
            </div>

            <div class="os-row">
                <div class="os-col-12">
                    <?php echo OsFormHelper::text_field('course[title]', __('Title', 'latepoint-plus'), $course->title, ['placeholder' => __('e.g. Beginner Yoga — Spring 2026', 'latepoint-plus')]); ?>
                </div>
            </div>
            <div class="os-row">
                <div class="os-col-12">
                    <?php echo OsFormHelper::textarea_field('course[description]', __('Description', 'latepoint-plus'), $course->description, ['placeholder' => __('Course description visible to customers...', 'latepoint-plus'), 'rows' => 3]); ?>
                </div>
            </div>
            <div class="os-row">
                <div class="os-col-12">
                    <?php echo OsFormHelper::select_field('course[location_type]', __('Location Type', 'latepoint-plus'), ['online' => __('Online (Meeting Link)', 'latepoint-plus'), 'onsite' => __('Onsite (Physical Address)', 'latepoint-plus')], $course->location_type, ['id' => 'lp-course-location-type']); ?>
                </div>
            </div>

            <div id="lp-course-online-fields"
                style="<?php echo ($course->location_type !== 'onsite') ? '' : 'display: none;'; ?>">
                <div class="os-row">
                    <div class="os-col-12">
                        <?php echo OsFormHelper::text_field('course[meeting_url]', __('Meeting Link (Zoom, Teams, etc.)', 'latepoint-plus'), $course->meeting_url ?? '', ['placeholder' => __('https://zoom.us/j/...', 'latepoint-plus')]); ?>
                    </div>
                </div>
            </div>

            <div id="lp-course-onsite-fields"
                style="<?php echo ($course->location_type === 'onsite') ? '' : 'display: none;'; ?>">
                <div class="os-row">
                    <div class="os-col-12">
                        <?php echo OsFormHelper::select_field('course[location_id]', __('Location', 'latepoint-plus'), OsPlusCoursesHelper::get_location_options(), $course->location_id, ['id' => 'lp-course-location']); ?>
                    </div>
                </div>
            </div>
            <div class="os-row">
                <div class="os-col-6">
                    <?php echo OsFormHelper::select_field('course[service_id]', __('Service', 'latepoint-plus'), OsPlusCoursesHelper::get_service_options(), $course->service_id, ['id' => 'lp-course-service']); ?>
                </div>
                <div class="os-col-6">
                    <?php echo OsFormHelper::select_field('course[agent_id]', __('Agent', 'latepoint-plus'), OsPlusCoursesHelper::get_agent_options(), $course->agent_id, ['id' => 'lp-course-agent']); ?>
                </div>
            </div>
            <div class="os-row">
                <div class="os-col-6">
                    <?php echo OsFormHelper::select_field('course[status]', __('Status', 'latepoint-plus'), OsCourseModel::get_statuses(), $course->status ?: 'draft'); ?>
                </div>
                <div class="os-col-6">
                    <?php echo OsFormHelper::text_field('course[max_attendees]', __('Max Attendees', 'latepoint-plus'), $course->max_attendees ?: '0', ['placeholder' => '0 = unlimited']); ?>
                </div>
            </div>
            <div class="os-row">
                <div class="os-col-12">
                    <?php echo OsFormHelper::select_field('course[pricing_type]', __('Pricing', 'latepoint-plus'), OsCourseModel::get_pricing_types(), $course->pricing_type ?: 'fixed', ['id' => 'lp-course-pricing-type']); ?>
                </div>
            </div>
            <div class="os-row" id="lp-fixed-price-row"
                style="<?php echo ($course->pricing_type === 'per_session') ? 'display:none;' : ''; ?>">
                <div class="os-col-6">
                    <?php echo OsFormHelper::text_field('course[price]', __('Course Price', 'latepoint-plus'), $course->price ?: '0.00', ['placeholder' => '0.00', 'id' => 'lp-course-price']); ?>
                </div>
                <div class="os-col-6">
                    <div class="os-form-group">
                        <label>&nbsp;</label>
                        <p class="lp-hint">
                            <?php esc_html_e('Set a fixed price for the entire course', 'latepoint-plus'); ?>
                        </p>
                    </div>
                </div>
            </div>
            <div class="os-row" id="lp-per-session-price-row"
                style="<?php echo ($course->pricing_type !== 'per_session') ? 'display:none;' : ''; ?>">
                <div class="os-col-12">
                    <div class="os-form-group">
                        <p class="lp-hint">
                            <i class="latepoint-icon latepoint-icon-info"></i>
                            <?php esc_html_e('Price will be calculated as: number of sessions × service price', 'latepoint-plus'); ?>
                        </p>
                    </div>
                </div>
            </div>

            <!-- ===== SESSIONS ===== -->
            <div class="os-form-sub-header lp-section-gap">
                <h3><?php esc_html_e('Sessions', 'latepoint-plus'); ?></h3>
            </div>

            <?php if ($is_new): ?>
                <!-- Quick Fill (New courses only) -->
                <div class="lp-quick-fill-w lp-panel">
                    <h4 class="lp-panel-title"><?php esc_html_e('Quick Fill', 'latepoint-plus'); ?></h4>
                    <p class="lp-hint lp-hint-block">
                        <?php esc_html_e('Generate sessions by selecting weekdays. Holidays are skipped.', 'latepoint-plus'); ?>
                    </p>

                    <div class="os-row">
                        <div class="os-col-6">
                            <div class="os-form-group">
                                <label><?php esc_html_e('Start From', 'latepoint-plus'); ?></label>
                                <input type="date" id="lp-qf-start-date" class="os-form-control"
                                    value="<?php echo esc_attr(date('Y-m-d')); ?>">
                            </div>
                        </div>
                        <div class="os-col-6">
                            <div class="os-form-group">
                                <label><?php esc_html_e('Weeks', 'latepoint-plus'); ?></label>
                                <input type="number" id="lp-qf-weeks" class="os-form-control" value="6" min="1" max="52">
                            </div>
                        </div>
                    </div>
                    <div class="os-row">
                        <div class="os-col-6">
                            <?php echo OsFormHelper::select_field('lp_qf_time', __('Time', 'latepoint-plus'), OsPlusCoursesHelper::get_time_options(), 540, ['id' => 'lp-qf-time']); ?>
                        </div>
                        <div class="os-col-6">
                            <?php echo OsFormHelper::select_field('lp_qf_duration', __('Duration', 'latepoint-plus'), OsPlusCoursesHelper::get_duration_options(), 60, ['id' => 'lp-qf-duration']); ?>
                        </div>
                    </div>
                    <div class="os-row">
                        <div class="os-col-12">
                            <div class="os-form-group">
                                <label><?php esc_html_e('Weekdays', 'latepoint-plus'); ?></label>
                                <div class="lp-weekday-picker">
                                    <?php foreach (OsPlusCoursesHelper::get_weekday_options() as $opt): ?>
                                        <label class="lp-weekday-chip">
                                            <input type="checkbox" class="lp-qf-weekday" value="<?php echo $opt['value']; ?>">
                                            <span><?php echo esc_html(mb_substr($opt['label'], 0, 3)); ?></span>
                                        </label>
                                    <?php endforeach; ?>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="os-row">
                        <div class="os-col-12">
                            <a href="#" class="latepoint-btn latepoint-btn-outline latepoint-btn-sm" id="lp-quick-fill-btn"
                                data-route="<?php echo esc_attr(OsRouterHelper::build_route_name('courses', 'quick_fill')); ?>">
                                <i class="latepoint-icon latepoint-icon-zap"></i>
                                <?php esc_html_e('Generate Sessions', 'latepoint-plus'); ?>
                            </a>
                        </div>
                    </div>
                </div>
            <?php endif; /* $is_new Quick Fill */ ?>

            <!-- Manual Add -->
            <div class="lp-manual-add-w lp-panel">
                <h4 class="lp-panel-title">
                    <?php esc_html_e('Add Session Manually', 'latepoint-plus'); ?></h4>
                <div class="os-row">
                    <div class="os-col-4">
                        <div class="os-form-group">
                            <label><?php esc_html_e('Date', 'latepoint-plus'); ?></label>
                            <input type="date" id="lp-manual-date" class="os-form-control">
                        </div>
                    </div>
                    <div class="os-col-4">
                        <?php echo OsFormHelper::select_field('lp_manual_time', __('Time', 'latepoint-plus'), OsPlusCoursesHelper::get_time_options(), 540, ['id' => 'lp-manual-time']); ?>
                    </div>
                    <div class="os-col-4">
                        <?php echo OsFormHelper::select_field('lp_manual_duration', __('Duration', 'latepoint-plus'), OsPlusCoursesHelper::get_duration_options(), 60, ['id' => 'lp-manual-duration']); ?>
                    </div>
                </div>
                <a href="#" class="latepoint-btn latepoint-btn-outline latepoint-btn-sm" id="lp-add-session-btn">
                    <i class="latepoint-icon latepoint-icon-plus"></i>
                    <?php esc_html_e('Add Session', 'latepoint-plus'); ?>
                </a>
            </div>

            <!-- Sessions List -->
            <div class="lp-sessions-list-w">
                <div class="lp-sessions-head">
                    <h4 class="lp-panel-title lp-panel-title-flat"><?php esc_html_e('Session Schedule', 'latepoint-plus'); ?>
                        (<span id="lp-session-count"><?php echo count($sessions); ?></span>)</h4>
                    <a href="#" class="latepoint-btn latepoint-btn-danger latepoint-btn-sm" id="lp-clear-sessions-btn"
                        style="<?php echo empty($sessions) ? 'display:none;' : ''; ?>">
                        <?php esc_html_e('Clear All', 'latepoint-plus'); ?>
                    </a>
                </div>
                <div id="lp-sessions-container">
                    <?php if (empty($sessions)): ?>
                        <div class="lp-empty-sessions" id="lp-empty-sessions">
                            <p class="lp-empty-note">
                                <?php esc_html_e('No sessions added yet. Use Quick Fill or add manually.', 'latepoint-plus'); ?>
                            </p>
                        </div>
                    <?php else: ?>
                        <?php foreach ($sessions as $i => $session): ?>
                            <div class="lp-session-row" data-date="<?php echo esc_attr($session->session_date); ?>">
                                <input type="hidden" name="sessions[<?php echo $i; ?>][date]"
                                    value="<?php echo esc_attr($session->session_date); ?>">
                                <input type="hidden" name="sessions[<?php echo $i; ?>][start_time]"
                                    value="<?php echo esc_attr($session->start_time); ?>">
                                <input type="hidden" name="sessions[<?php echo $i; ?>][duration]"
                                    value="<?php echo esc_attr($session->duration); ?>">
                                <div class="lp-session-info">
                                    <span class="lp-session-day"><?php echo esc_html($session->get_day_name()); ?></span>
                                    <span class="lp-session-date"><?php echo esc_html($session->get_formatted_date()); ?></span>
                                    <span class="lp-session-time"><?php echo esc_html($session->get_formatted_time()); ?></span>
                                    <span class="lp-session-duration"><?php echo esc_html($session->duration); ?> min</span>
                                </div>
                                <a href="#" class="lp-remove-session-btn"
                                    title="<?php esc_attr_e('Remove', 'latepoint-plus'); ?>">
                                    <i class="latepoint-icon latepoint-icon-x"></i>
                                </a>
                            </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
            </div>

            <!-- ===== MATERIALS ===== -->
            <div class="os-form-sub-header lp-section-gap">
                <h3><?php esc_html_e('Course Materials', 'latepoint-plus'); ?></h3>
            </div>

            <div class="lp-materials-w lp-panel">
                <p class="lp-hint lp-hint-block">
                    <?php esc_html_e('Upload files for enrolled students (PDF, docs, slides, etc.)', 'latepoint-plus'); ?>
                </p>

                <div id="lp-materials-list">
                    <?php
                    $materials = method_exists($course, 'get_materials_array') ? $course->get_materials_array() : [];
                    foreach ($materials as $i => $mat): ?>
                        <div class="lp-material-row lp-row-item">
                            <i class="latepoint-icon latepoint-icon-file-text"></i>
                            <span class="lp-row-item-name"><?php echo esc_html($mat['name']); ?></span>
                            <input type="hidden" name="course_materials[<?php echo $i; ?>][name]"
                                value="<?php echo esc_attr($mat['name']); ?>">
                            <input type="hidden" name="course_materials[<?php echo $i; ?>][url]"
                                value="<?php echo esc_attr($mat['url']); ?>">
                            <input type="hidden" name="course_materials[<?php echo $i; ?>][type]"
                                value="<?php echo esc_attr($mat['type'] ?? ''); ?>">
                            <a href="#" class="lp-remove-material-btn"
                                title="<?php esc_attr_e('Remove', 'latepoint-plus'); ?>">
                                <i class="latepoint-icon latepoint-icon-x"></i>
                            </a>
                        </div>
                    <?php endforeach; ?>
                </div>

                <a href="#" class="latepoint-btn latepoint-btn-outline latepoint-btn-sm" id="lp-add-material-btn">
                    <i class="latepoint-icon latepoint-icon-upload"></i>
                    <?php esc_html_e('Upload Material', 'latepoint-plus'); ?>
                </a>
            </div>

            <?php if (!$is_new && !empty($enrolments)): ?>
                <!-- ===== ATTENDEES ===== -->
                <div class="os-form-sub-header lp-section-gap">
                    <h3><?php esc_html_e('Attendees', 'latepoint-plus'); ?>
                        <span class="lp-count-chip">
                            <?php echo count(array_filter($enrolments, function ($e) {
                                return $e->status === 'enrolled';
                            })); ?>
                        </span>
                    </h3>
                </div>

                <div id="lp-attendees-list">
                    <?php foreach ($enrolments as $enrolment):
                        $customer = new OsCustomerModel($enrolment->customer_id);
                        if ($customer->is_new_record())
                            continue;
                        $is_active = ($enrolment->status === 'enrolled');
                        ?>
                        <div class="lp-attendee-row lp-row-item<?php echo $is_active ? '' : ' is-inactive'; ?>" data-enrolment-id="<?php echo esc_attr($enrolment->id); ?>">

                            <div class="lp-attendee-main">
                                <div class="lp-attendee-name">
                                    <?php echo esc_html($customer->full_name ?? ($customer->first_name . ' ' . $customer->last_name)); ?>
                                </div>
                                <div class="lp-attendee-meta">
                                    <?php echo esc_html($customer->email ?? ''); ?>
                                    <?php if (!empty($enrolment->enrolled_at)): ?>
                                        &bull;
                                        <?php echo esc_html(date_i18n(get_option('date_format'), strtotime($enrolment->enrolled_at))); ?>
                                    <?php endif; ?>
                                </div>
                            </div>

                            <?php if ($is_active): ?>
                                <span class="lp-status-chip lp-status-chip-success">
                                    <?php esc_html_e('Enrolled', 'latepoint-plus'); ?>
                                </span>
                                <a href="#" class="lp-unenroll-btn latepoint-btn latepoint-btn-outline latepoint-btn-sm"
                                    data-enrolment-id="<?php echo esc_attr($enrolment->id); ?>">
                                    <?php esc_html_e('Un-enroll', 'latepoint-plus'); ?>
                                </a>
                            <?php else: ?>
                                <span class="lp-status-chip lp-status-chip-danger">
                                    <?php echo esc_html(ucfirst($enrolment->status)); ?>
                                </span>
                            <?php endif; ?>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>

        </div><!-- .os-form-content -->

        <div class="os-form-buttons os-flex lp-form-footer">
            <button type="submit" class="latepoint-btn latepoint-btn-primary latepoint-btn-block">
                <?php echo $is_new ? esc_html__('Create Course', 'latepoint-plus') : esc_html__('Save Course', 'latepoint-plus'); ?>
            </button>
        </div>

    </form>
</div>