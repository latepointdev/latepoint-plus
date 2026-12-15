<?php
/**
 * Gift Cards Index View
 *
 * @package LatePointGiftCards
 */

if (!defined('ABSPATH')) {
	exit;
}
?>

<div class="latepoint-gift-cards-wrapper">
	<?php
	/**
	 * Gift Cards Index View
	 *
	 * @package LatePointGiftCards
	 */

	if (!defined('ABSPATH')) {
		exit;
	}
	?>
	<?php if (!empty($gift_cards)) { ?>
		<div class="table-with-pagination-w has-scrollable-table no-overflow">
			<div class="os-pagination-w with-actions">
				<div class="table-heading-w">
					<h2 class="table-heading"><?php esc_html_e('Gift Cards', 'latepoint-plus'); ?></h2>
					<div class="pagination-info">
						<?php echo esc_html__('Showing', 'latepoint-plus') . ' <span class="os-pagination-from">' . esc_html($showing_from ?? 1) . '</span>-<span class="os-pagination-to">' . esc_html($showing_to ?? $total_gift_cards) . '</span> ' . __('of', 'latepoint-plus') . ' <span class="os-pagination-total">' . esc_html($total_gift_cards) . '</span>'; ?>
					</div>
				</div>
				<div class="mobile-table-actions-trigger"><i class="latepoint-icon latepoint-icon-more-horizontal"></i>
				</div>
				<div class="table-actions">
					<?php if (OsSettingsHelper::can_download_records_as_csv()) { ?>
						<a href="<?php echo esc_url(OsRouterHelper::build_link(array('gift_cards', 'export_csv'))); ?>"
							class="latepoint-btn latepoint-btn-outline latepoint-btn-grey download-csv-with-filters"><i
								class="latepoint-icon latepoint-icon-download"></i><span><?php esc_html_e('Export CSV', 'latepoint-plus'); ?></span></a>
					<?php } ?>
					<a href="<?php echo esc_url(OsRouterHelper::build_link(array('gift_cards', 'bulk_generate_form'))); ?>"
						data-os-action="<?php echo esc_attr(OsRouterHelper::build_route_name('gift_cards', 'bulk_generate_form')); ?>"
						data-os-output-target="side-panel" data-os-after-call="latepoint_init_gift_cards"
						class="latepoint-btn latepoint-btn-outline latepoint-btn-grey"><i
							class="latepoint-icon latepoint-icon-layers"></i><span><?php esc_html_e('Bulk Generate', 'latepoint-plus'); ?></span></a>
					<a href="<?php echo esc_url(OsRouterHelper::build_link(array('gift_cards', 'new_form'))); ?>"
						data-os-action="<?php echo esc_attr(OsRouterHelper::build_route_name('gift_cards', 'new_form')); ?>"
						data-os-output-target="side-panel" data-os-after-call="latepoint_init_gift_cards"
						class="latepoint-btn latepoint-btn-outline latepoint-btn-grey"><i
							class="latepoint-icon latepoint-icon-plus"></i><span><?php esc_html_e('Add Gift Card', 'latepoint-plus'); ?></span></a>
				</div>
			</div>
			<div class="os-scrollable-table-w">
				<div class="os-table-w os-table-compact">
					<table class="os-table os-reload-on-gift_card-update os-scrollable-table"
						data-route="<?php echo esc_attr(OsRouterHelper::build_route_name('gift_cards', 'index')); ?>">
						<thead>
							<tr>
								<th><?php esc_html_e('ID', 'latepoint-plus'); ?></th>
								<th><?php esc_html_e('Code', 'latepoint-plus'); ?></th>
								<th class="text-left"><?php esc_html_e('Name', 'latepoint-plus'); ?></th>
								<th><?php esc_html_e('Initial Balance', 'latepoint-plus'); ?></th>
								<th><?php esc_html_e('Current Balance', 'latepoint-plus'); ?></th>
								<th><?php esc_html_e('Status', 'latepoint-plus'); ?></th>
								<th><?php esc_html_e('Expires', 'latepoint-plus'); ?></th>
								<th><?php esc_html_e('Created On', 'latepoint-plus'); ?></th>
								<th><?php esc_html_e('Actions', 'latepoint-plus'); ?></th>
							</tr>
							<tr>
								<th style="width: 40px;">
									<?php echo OsFormHelper::text_field('filter[id]', false, '', ['class' => 'os-table-filter', 'placeholder' => __('ID', 'latepoint-plus')]); ?>
								</th>
								<th><?php echo OsFormHelper::text_field('filter[code]', false, '', ['class' => 'os-table-filter', 'placeholder' => __('Search by Code', 'latepoint-plus')]); ?>
								</th>
								<th></th>
								<th></th>
								<th></th>
								<th><?php echo OsFormHelper::select_field('filter[status]', false, OsGiftCardModel::get_statuses(), '', ['placeholder' => __('Show All', 'latepoint-plus'), 'class' => 'os-table-filter']); ?>
								</th>
								<th></th>
								<th></th>
								<th></th>
							</tr>
						</thead>
						<tbody>
							<?php foreach ($gift_cards as $gift_card): ?>
								<?php include __DIR__ . '/_gift_card_row.php'; ?>
							<?php endforeach; ?>
						</tbody>
						<tfoot>
							<tr>
								<th><?php esc_html_e('ID', 'latepoint-plus'); ?></th>
								<th><?php esc_html_e('Code', 'latepoint-plus'); ?></th>
								<th class="text-left"><?php esc_html_e('Name', 'latepoint-plus'); ?></th>
								<th><?php esc_html_e('Initial Balance', 'latepoint-plus'); ?></th>
								<th><?php esc_html_e('Current Balance', 'latepoint-plus'); ?></th>
								<th><?php esc_html_e('Status', 'latepoint-plus'); ?></th>
								<th><?php esc_html_e('Expires', 'latepoint-plus'); ?></th>
								<th><?php esc_html_e('Created On', 'latepoint-plus'); ?></th>
								<th><?php esc_html_e('Actions', 'latepoint-plus'); ?></th>
							</tr>
						</tfoot>
					</table>
				</div>
			</div>
			<div class="os-pagination-w">
				<div class="pagination-info">
					<?php echo esc_html__('Showing', 'latepoint-plus') . ' <span class="os-pagination-from">' . esc_html($showing_from ?? 1) . '</span>-<span class="os-pagination-to">' . esc_html($showing_to ?? $total_gift_cards) . '</span> ' . __('of', 'latepoint-plus') . ' <span class="os-pagination-total">' . esc_html($total_gift_cards) . '</span>'; ?>
				</div>
				<div class="pagination-page-select-w">
					<label for="tablePaginationPageSelector"><?php esc_html_e('Page:', 'latepoint-plus'); ?></label>
					<select id="tablePaginationPageSelector" name="page" class="pagination-page-select">
						<?php
						for ($i = 1; $i <= $total_pages; $i++) {
							$selected = ($current_page == $i) ? 'selected' : '';
							echo '<option ' . esc_attr($selected) . '>' . esc_html($i) . '</option>';
						} ?>
					</select>
				</div>
			</div>
		</div>

		<!-- Summary Stats -->
		<div class="os-gift-cards-summary" style="margin-top: 30px; display: flex; gap: 20px;">
			<div class="coupon-stat-box"
				style="padding: 20px; border: 1px solid var(--latepoint-color-border); border-radius: 8px; flex: 1;">
				<div class="stat-label"><?php esc_html_e('Total Gift Cards', 'latepoint-plus'); ?></div>
				<div class="stat-value" style="font-size: 24px; font-weight: bold; margin-top: 5px;">
					<?php echo esc_html($total_gift_cards); ?>
				</div>
			</div>
			<div class="coupon-stat-box"
				style="padding: 20px; border: 1px solid var(--latepoint-color-border); border-radius: 8px; flex: 1;">
				<div class="stat-label"><?php esc_html_e('Active', 'latepoint-plus'); ?></div>
				<div class="stat-value" style="font-size: 24px; font-weight: bold; margin-top: 5px;">
					<?php echo esc_html(OsGiftCardsHelper::get_active_gift_cards_count()); ?>
				</div>
			</div>
			<div class="coupon-stat-box"
				style="padding: 20px; border: 1px solid var(--latepoint-color-border); border-radius: 8px; flex: 1;">
				<div class="stat-label"><?php esc_html_e('Total Active Balance', 'latepoint-plus'); ?></div>
				<div class="stat-value" style="font-size: 24px; font-weight: bold; margin-top: 5px;">
					<?php
					$total_balance = OsGiftCardsHelper::get_total_active_balance();
					echo esc_html(
						class_exists('OsMoneyHelper')
						? OsMoneyHelper::format_price($total_balance, true, false)
						: number_format($total_balance, 2)
					);
					?>
				</div>
			</div>
		</div>

	<?php } else { ?>
		<div class="no-results-w">
			<div class="icon-w"><i class="latepoint-icon latepoint-icon-gift"></i></div>
			<h2><?php esc_html_e('No Gift Cards Found', 'latepoint-plus'); ?></h2>
			<a href="<?php echo esc_url(OsRouterHelper::build_link(array('gift_cards', 'new_form'))); ?>"
				data-os-action="<?php echo esc_attr(OsRouterHelper::build_route_name('gift_cards', 'new_form')); ?>"
				data-os-output-target="side-panel" data-os-after-call="latepoint_init_gift_cards" class="latepoint-btn"><i
					class="latepoint-icon latepoint-icon-plus"></i><span><?php esc_html_e('Add Gift Card', 'latepoint-plus'); ?></span></a>
		</div>
	<?php } ?>