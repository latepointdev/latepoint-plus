<?php
if (!defined('ABSPATH'))
    exit;
/**
 * Courses Index View
 *
 * @var OsCourseModel[] $courses
 * @var int $total_courses
 * @var int $total_pages
 * @var int $current_page
 * @var array $filter
 */
?>
<div class="latepoint-settings-w os-form-w">

    <div class="os-section-header" style="display:flex; align-items:center; justify-content:space-between;">
        <h3>
            <?php esc_html_e('Courses', 'latepoint-plus'); ?>
        </h3>
        <a href="#" class="latepoint-btn latepoint-btn-primary latepoint-btn-sm"
            data-os-action="<?php echo esc_attr(OsRouterHelper::build_route_name('courses', 'new_form')); ?>"
            data-os-output-target="side-panel" data-os-lightbox-classes="width-xl">
            <i class="latepoint-icon latepoint-icon-plus"></i>
            <?php esc_html_e('New Course', 'latepoint-plus'); ?>
        </a>
    </div>

    <!-- Stats -->
    <div class="lp-courses-stats" style="display:flex; gap:15px; margin-bottom:20px;">
        <?php
        // $stats is pre-computed in the controller
        foreach ($stats as $key => $count): ?>
            <div
                class="lp-stat-card <?php echo (!empty($filter['status']) && $filter['status'] === $key) || (empty($filter['status']) && $key === 'all') ? 'active' : ''; ?>">
                <span class="lp-stat-count">
                    <?php echo intval($count); ?>
                </span>
                <span class="lp-stat-label">
                    <?php echo esc_html(ucfirst($key)); ?>
                </span>
            </div>
        <?php endforeach; ?>
    </div>

    <!-- Filters -->
    <div class="lp-courses-filters" style="margin-bottom:15px;">
        <form method="get">
            <?php echo OsFormHelper::select_field(
                'filter[status]',
                false,
                ['' => __('All Statuses', 'latepoint-plus')] + OsCourseModel::get_statuses(),
                $filter['status'] ?? '',
                ['class' => 'lp-filter-select']
            ); ?>
        </form>
    </div>

    <?php if (empty($courses)): ?>
        <div class="latepoint-message latepoint-message-subtle" style="text-align:center; padding:40px;">
            <i class="latepoint-icon latepoint-icon-calendar" style="font-size:40px; color:#ccc;"></i>
            <h3>
                <?php esc_html_e('No courses yet', 'latepoint-plus'); ?>
            </h3>
            <p>
                <?php esc_html_e('Create your first course to start offering block bookings and structured programmes.', 'latepoint-plus'); ?>
            </p>
            <a href="#" class="latepoint-btn latepoint-btn-primary"
                data-os-action="<?php echo esc_attr(OsRouterHelper::build_route_name('courses', 'new_form')); ?>"
                data-os-output-target="side-panel" data-os-lightbox-classes="width-xl">
                <i class="latepoint-icon latepoint-icon-plus"></i>
                <?php esc_html_e('Create Course', 'latepoint-plus'); ?>
            </a>
        </div>
    <?php else: ?>
        <div class="os-scrollable-table-w">
            <table class="os-table os-table-compact lp-courses-table">
                <thead>
                    <tr>
                        <th>
                            <?php esc_html_e('Title', 'latepoint-plus'); ?>
                        </th>
                        <th>
                            <?php esc_html_e('Service', 'latepoint-plus'); ?>
                        </th>
                        <th>
                            <?php esc_html_e('Sessions', 'latepoint-plus'); ?>
                        </th>
                        <th>
                            <?php esc_html_e('Enrolled', 'latepoint-plus'); ?>
                        </th>
                        <th>
                            <?php esc_html_e('Status', 'latepoint-plus'); ?>
                        </th>
                        <th>
                            <?php esc_html_e('Price', 'latepoint-plus'); ?>
                        </th>
                        <th>
                            <?php esc_html_e('Created', 'latepoint-plus'); ?>
                        </th>
                        <th class="text-right">
                            <?php esc_html_e('Actions', 'latepoint-plus'); ?>
                        </th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (!empty($courses) && is_array($courses)): ?>
                        <?php foreach ($courses as $course): ?>
                            <?php if (empty($course->id))
                                continue; ?>
                            <tr>
                                <td>
                                    <a href="#" class="lp-course-title-link"
                                        data-os-action="<?php echo esc_attr(OsRouterHelper::build_route_name('courses', 'edit_form')); ?>"
                                        data-os-params="<?php echo esc_attr(http_build_query(['id' => $course->id])); ?>"
                                        data-os-output-target="side-panel" data-os-lightbox-classes="width-xl">
                                        <strong>
                                            <?php echo esc_html($course->title); ?>
                                        </strong>
                                    </a>
                                </td>
                                <td>
                                    <?php echo esc_html($course->get_service_name()); ?>
                                </td>
                                <td>
                                    <span class="lp-badge lp-badge-grey">
                                        <?php echo intval($course->get_session_count()); ?>
                                    </span>
                                </td>
                                <td>
                                    <span class="lp-badge lp-badge-grey">
                                        <?php echo intval($course->get_enrolment_count()); ?>
                                    </span>
                                </td>
                                <td>
                                    <span class="lp-course-status <?php echo esc_attr($course->get_status_class()); ?>">
                                        <?php echo esc_html($course->get_nice_status()); ?>
                                    </span>
                                </td>
                                <td>
                                    <?php echo esc_html($course->get_formatted_price()); ?>
                                </td>
                                <td>
                                    <?php echo esc_html($course->created_at ? date_i18n(get_option('date_format'), strtotime($course->created_at)) : '—'); ?>
                                </td>
                                <td class="text-right">
                                    <a href="#"
                                        data-os-action="<?php echo esc_attr(OsRouterHelper::build_route_name('courses', 'edit_form')); ?>"
                                        data-os-params="<?php echo esc_attr(http_build_query(['id' => $course->id])); ?>"
                                        data-os-output-target="side-panel" data-os-lightbox-classes="width-xl"
                                        class="latepoint-btn latepoint-btn-sm latepoint-btn-outline">
                                        <?php esc_html_e('Edit', 'latepoint-plus'); ?>
                                    </a>
                                    <a href="#"
                                        data-os-action="<?php echo esc_attr(OsRouterHelper::build_route_name('courses', 'destroy')); ?>"
                                        data-os-params="<?php echo esc_attr(http_build_query(['id' => $course->id])); ?>"
                                        data-os-prompt="<?php esc_attr_e('Are you sure you want to delete this course?', 'latepoint-plus'); ?>"
                                        data-os-after-call="latepoint_reload_after"
                                        class="latepoint-btn latepoint-btn-sm latepoint-btn-danger">
                                        <?php esc_html_e('Delete', 'latepoint-plus'); ?>
                                    </a>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <tr>
                            <td colspan="8" style="text-align:center; padding:30px; color:#999;">
                                <?php esc_html_e('No courses found. Click "+ New Course" to create one.', 'latepoint-plus'); ?>
                            </td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>