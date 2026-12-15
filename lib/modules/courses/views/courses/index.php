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
 * @var int $showing_from
 * @var int $showing_to
 * @var array $filter
 * @var array $stats
 */
$lp_new_attrs = 'data-os-action="' . esc_attr(OsRouterHelper::build_route_name('courses', 'new_form')) . '" data-os-output-target="side-panel" data-os-lightbox-classes="width-xl"';
$lp_info_html = esc_html__('Showing', 'latepoint-plus') . ' <span class="os-pagination-from">' . esc_html($showing_from) . '</span>-<span class="os-pagination-to">' . esc_html($showing_to) . '</span> ' . esc_html__('of', 'latepoint-plus') . ' <span class="os-pagination-total">' . esc_html($total_courses) . '</span>';
$lp_current_filter = !empty($filter['status']) ? sanitize_text_field($filter['status']) : 'all';
?>
<div class="lp-courses-admin">

    <!-- Status filter: every card is a link -->
    <div class="lp-courses-stats">
        <?php foreach ($stats as $key => $count): ?>
            <a class="lp-stat-card <?php echo $lp_current_filter === $key ? 'active' : ''; ?>"
                href="<?php echo esc_url(OsRouterHelper::build_link(['courses', 'index'], 'all' === $key ? [] : ['filter' => ['status' => $key]])); ?>">
                <span class="lp-stat-count"><?php echo intval($count); ?></span>
                <span class="lp-stat-label"><?php echo esc_html(ucfirst($key)); ?></span>
            </a>
        <?php endforeach; ?>
    </div>

    <?php if (empty($courses)): ?>
        <div class="no-results-w highlighted">
            <div class="icon-w"><i class="latepoint-icon latepoint-icon-calendar"></i></div>
            <h2 class="no-results-heading"><?php esc_html_e('No courses yet', 'latepoint-plus'); ?></h2>
            <div class="no-results-sub"><?php esc_html_e('Create your first course to start offering block bookings and structured programmes.', 'latepoint-plus'); ?></div>
            <a href="#" <?php echo $lp_new_attrs; // phpcs:ignore WordPress.Security.EscapeOutput ?> class="latepoint-btn"><span><?php esc_html_e('Create Course', 'latepoint-plus'); ?></span><i class="latepoint-icon latepoint-icon-arrow-right"></i></a>
        </div>
    <?php else: ?>
        <div class="table-with-pagination-w has-scrollable-table">
            <div class="os-pagination-w with-actions">
                <div class="table-heading-w">
                    <h2 class="table-heading"><?php esc_html_e('Courses', 'latepoint-plus'); ?></h2>
                    <div class="pagination-info"><?php echo $lp_info_html; // phpcs:ignore WordPress.Security.EscapeOutput ?></div>
                </div>
                <div class="mobile-table-actions-trigger"><i class="latepoint-icon latepoint-icon-more-horizontal"></i></div>
                <div class="table-actions">
                    <a href="#" <?php echo $lp_new_attrs; // phpcs:ignore WordPress.Security.EscapeOutput ?> class="latepoint-btn latepoint-btn-outline latepoint-btn-grey"><i class="latepoint-icon latepoint-icon-plus"></i><span><?php esc_html_e('New Course', 'latepoint-plus'); ?></span></a>
                </div>
            </div>
            <div class="os-courses-list">
                <div class="os-scrollable-table-w">
                    <div class="os-table-w os-table-compact">
                        <table class="os-table os-scrollable-table lp-courses-table">
                            <thead>
                                <tr>
                                    <th><?php esc_html_e('Title', 'latepoint-plus'); ?></th>
                                    <th><?php esc_html_e('Service', 'latepoint-plus'); ?></th>
                                    <th><?php esc_html_e('Sessions', 'latepoint-plus'); ?></th>
                                    <th><?php esc_html_e('Enrolled', 'latepoint-plus'); ?></th>
                                    <th><?php esc_html_e('Status', 'latepoint-plus'); ?></th>
                                    <th><?php esc_html_e('Price', 'latepoint-plus'); ?></th>
                                    <th><?php esc_html_e('Created', 'latepoint-plus'); ?></th>
                                    <th><span class="screen-reader-text"><?php esc_html_e('Actions', 'latepoint-plus'); ?></span></th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($courses as $course): ?>
                                    <?php
                                    if (empty($course->id)) {
                                        continue;
                                    }
                                    $lp_edit_attrs = 'data-os-action="' . esc_attr(OsRouterHelper::build_route_name('courses', 'edit_form')) . '" data-os-params="' . esc_attr(http_build_query(['id' => $course->id])) . '" data-os-output-target="side-panel" data-os-lightbox-classes="width-xl"';
                                    ?>
                                    <tr class="os-clickable-row" <?php echo $lp_edit_attrs; // phpcs:ignore WordPress.Security.EscapeOutput ?>>
                                        <td class="has-floating-button">
                                            <strong><?php echo esc_html($course->title); ?></strong>
                                            <div class="os-floating-button"><i class="latepoint-icon latepoint-icon-edit-3"></i></div>
                                        </td>
                                        <td><?php echo esc_html($course->get_service_name()); ?></td>
                                        <td><?php echo intval($course->get_session_count()); ?></td>
                                        <td><?php echo intval($course->get_enrolment_count()); ?></td>
                                        <td><span class="os-column-status <?php echo esc_attr($course->get_status_class()); ?>"><?php echo esc_html($course->get_nice_status()); ?></span></td>
                                        <td><?php echo esc_html($course->get_formatted_price()); ?></td>
                                        <td><?php echo esc_html($course->created_at ? date_i18n(get_option('date_format'), strtotime($course->created_at)) : '—'); ?></td>
                                        <td class="lp-row-actions">
                                            <a href="#" class="lp-danger" title="<?php esc_attr_e('Delete', 'latepoint-plus'); ?>" aria-label="<?php esc_attr_e('Delete', 'latepoint-plus'); ?>"
                                                data-os-action="<?php echo esc_attr(OsRouterHelper::build_route_name('courses', 'destroy')); ?>"
                                                data-os-params="<?php echo esc_attr(http_build_query(['id' => $course->id])); ?>"
                                                data-os-prompt="<?php esc_attr_e('Are you sure you want to delete this course?', 'latepoint-plus'); ?>"
                                                data-os-after-call="latepoint_reload_after"><i class="latepoint-icon latepoint-icon-trash-2"></i></a>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
                <div class="os-pagination-w">
                    <div class="pagination-info"><?php echo $lp_info_html; // phpcs:ignore WordPress.Security.EscapeOutput ?></div>
                    <?php if ($total_pages > 1): ?>
                        <div class="lp-page-links">
                            <?php for ($i = 1; $i <= $total_pages; $i++): ?>
                                <a class="<?php echo $i === (int) $current_page ? 'is-current' : ''; ?>" href="<?php echo esc_url(OsRouterHelper::build_link(['courses', 'index'], ['page_number' => $i, 'filter' => $filter])); ?>"><?php echo esc_html($i); ?></a>
                            <?php endfor; ?>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    <?php endif; ?>
</div>
