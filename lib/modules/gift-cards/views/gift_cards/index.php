<?php
/**
 * Gift Cards list.
 *
 * @var OsGiftCardModel[] $gift_cards
 * @var int               $total_gift_cards
 * @var int               $per_page
 * @var int               $current_page
 * @var int               $total_pages
 * @var array             $filter
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$is_filtered = '' !== $filter['code'] || '' !== $filter['status'];
?>
<div class="lpgc-admin">
	<div class="lpgc-stats">
		<div class="lpgc-stat">
			<span><?php esc_html_e( 'Active cards', 'latepoint-plus' ); ?></span>
			<strong><?php echo esc_html( OsGiftCardsHelper::get_active_gift_cards_count() ); ?></strong>
		</div>
		<div class="lpgc-stat">
			<span><?php esc_html_e( 'Gift card balance outstanding', 'latepoint-plus' ); ?></span>
			<strong><?php echo esc_html( OsMoneyHelper::format_price( OsGiftCardsHelper::get_total_active_balance(), true, false ) ); ?></strong>
		</div>
		<div class="lpgc-stat">
			<span><?php esc_html_e( 'Store credit outstanding', 'latepoint-plus' ); ?></span>
			<strong><?php echo esc_html( OsMoneyHelper::format_price( OsStoreCreditHelper::get_total_credit(), true, false ) ); ?></strong>
		</div>
	</div>

	<form class="lpgc-filters" method="get" action="<?php echo esc_url( admin_url( 'admin.php' ) ); ?>">
		<input type="hidden" name="page" value="latepoint">
		<input type="hidden" name="route_name" value="<?php echo esc_attr( OsRouterHelper::build_route_name( 'gift_cards', 'index' ) ); ?>">
		<?php
		echo OsFormHelper::text_field( 'filter[code]', false, $filter['code'], array( 'placeholder' => __( 'Search by code', 'latepoint-plus' ), 'theme' => 'bordered', 'skip_id' => true ) );
		echo OsFormHelper::select_field( 'filter[status]', false, array_merge( array( '' => __( 'All statuses', 'latepoint-plus' ) ), OsGiftCardModel::get_statuses() ), $filter['status'], array( 'theme' => 'bordered', 'skip_id' => true ) );
		?>
		<button type="submit" class="latepoint-btn latepoint-btn-outline latepoint-btn-grey latepoint-btn-sm"><span><?php esc_html_e( 'Filter', 'latepoint-plus' ); ?></span></button>
		<?php if ( $is_filtered ) : ?>
			<a class="lpgc-reset" href="<?php echo esc_url( OsRouterHelper::build_link( array( 'gift_cards', 'index' ) ) ); ?>"><?php esc_html_e( 'Reset', 'latepoint-plus' ); ?></a>
		<?php endif; ?>
	</form>

	<?php
	$from         = $gift_cards ? ( ( $current_page - 1 ) * (int) $per_page ) + 1 : 0;
	$to           = $gift_cards ? $from + count( $gift_cards ) - 1 : 0;
	$info_html    = esc_html__( 'Showing', 'latepoint-plus' ) . ' <span class="os-pagination-from">' . esc_html( $from ) . '</span>-<span class="os-pagination-to">' . esc_html( $to ) . '</span> ' . esc_html__( 'of', 'latepoint-plus' ) . ' <span class="os-pagination-total">' . esc_html( $total_gift_cards ) . '</span>';
	$new_btn_attr = 'data-os-action="' . esc_attr( OsRouterHelper::build_route_name( 'gift_cards', 'new_form' ) ) . '" data-os-output-target="side-panel"';
	?>

	<?php if ( $gift_cards ) : ?>
		<div class="table-with-pagination-w has-scrollable-table">
			<div class="os-pagination-w with-actions">
				<div class="table-heading-w">
					<h2 class="table-heading"><?php esc_html_e( 'Gift cards', 'latepoint-plus' ); ?></h2>
					<div class="pagination-info"><?php echo $info_html; // phpcs:ignore WordPress.Security.EscapeOutput ?></div>
				</div>
				<div class="mobile-table-actions-trigger"><i class="latepoint-icon latepoint-icon-more-horizontal"></i></div>
				<div class="table-actions">
					<a href="#" <?php echo $new_btn_attr; // phpcs:ignore WordPress.Security.EscapeOutput ?> class="latepoint-btn latepoint-btn-outline latepoint-btn-grey"><i class="latepoint-icon latepoint-icon-plus"></i><span><?php esc_html_e( 'Add gift card', 'latepoint-plus' ); ?></span></a>
					<a href="#" data-os-action="<?php echo esc_attr( OsRouterHelper::build_route_name( 'gift_cards', 'bulk_generate_form' ) ); ?>" data-os-output-target="side-panel" class="latepoint-btn latepoint-btn-outline latepoint-btn-grey"><i class="latepoint-icon latepoint-icon-layers"></i><span><?php esc_html_e( 'Bulk generate', 'latepoint-plus' ); ?></span></a>
					<a href="#" data-os-action="<?php echo esc_attr( OsRouterHelper::build_route_name( 'gift_cards', 'add_credit_form' ) ); ?>" data-os-output-target="side-panel" class="latepoint-btn latepoint-btn-outline latepoint-btn-grey"><i class="latepoint-icon latepoint-icon-credit-card"></i><span><?php esc_html_e( 'Add store credit', 'latepoint-plus' ); ?></span></a>
					<a href="<?php echo esc_url( OsRouterHelper::build_admin_post_link( array( 'gift_cards', 'export_csv' ), array( '_wpnonce' => wp_create_nonce( 'lpgc_export' ) ) ) ); ?>" target="_blank" class="latepoint-btn latepoint-btn-outline latepoint-btn-grey"><i class="latepoint-icon latepoint-icon-download"></i><span><?php esc_html_e( 'Download .csv', 'latepoint-plus' ); ?></span></a>
				</div>
			</div>
			<div class="os-gift-cards-list">
				<div class="os-scrollable-table-w">
					<div class="os-table-w os-table-compact">
						<table class="os-table os-scrollable-table">
							<thead>
								<tr>
									<th><?php esc_html_e( 'Code', 'latepoint-plus' ); ?></th>
									<th><?php esc_html_e( 'Name', 'latepoint-plus' ); ?></th>
									<th><?php esc_html_e( 'Value', 'latepoint-plus' ); ?></th>
									<th><?php esc_html_e( 'Balance', 'latepoint-plus' ); ?></th>
									<th><?php esc_html_e( 'Status', 'latepoint-plus' ); ?></th>
									<th><?php esc_html_e( 'Expires', 'latepoint-plus' ); ?></th>
									<th><span class="screen-reader-text"><?php esc_html_e( 'Actions', 'latepoint-plus' ); ?></span></th>
								</tr>
							</thead>
							<tbody>
								<?php foreach ( $gift_cards as $gift_card ) : ?>
									<?php
									$is_credit = $gift_card->is_credit();
									$expired   = ! $is_credit && $gift_card->expires_at && '0000-00-00' !== $gift_card->expires_at && $gift_card->expires_at < wp_date( 'Y-m-d' );
									$status    = $expired && LATEPOINT_GIFT_CARD_STATUS_ACTIVE === $gift_card->status ? LATEPOINT_GIFT_CARD_STATUS_EXPIRED : $gift_card->status;
									$labels    = OsGiftCardModel::get_statuses();
									$params    = http_build_query( array( 'id' => $gift_card->id ) );
									$edit_attr = 'data-os-action="' . esc_attr( OsRouterHelper::build_route_name( 'gift_cards', 'edit_form' ) ) . '" data-os-params="' . esc_attr( $params ) . '" data-os-output-target="side-panel"';
									$status_class = in_array( $status, array( LATEPOINT_GIFT_CARD_STATUS_ACTIVE ), true ) ? 'os-column-status-active' : ( LATEPOINT_GIFT_CARD_STATUS_EXPIRED === $status ? 'os-column-status-disabled' : '' );
									?>
									<tr class="os-clickable-row" <?php echo $edit_attr; // phpcs:ignore WordPress.Security.EscapeOutput ?>>
										<td class="has-floating-button">
											<strong><?php echo esc_html( $gift_card->code ); ?></strong>
											<div class="os-floating-button"><i class="latepoint-icon latepoint-icon-edit-3"></i></div>
										</td>
										<td><?php echo esc_html( $is_credit ? __( 'Store credit', 'latepoint-plus' ) . ( $gift_card->customer_id ? ' · ' . ( new OsCustomerModel( $gift_card->customer_id ) )->full_name : '' ) : ( $gift_card->name ? $gift_card->name : '—' ) ); ?><?php if ( ! $is_credit && $gift_card->is_restricted() ) : ?><br><small><?php echo esc_html( sprintf( /* translators: %s: names of services */ __( 'Only for: %s', 'latepoint-plus' ), OsGiftCardsHelper::service_names_text( $gift_card->get_service_ids() ) ) ); ?></small><?php endif; ?></td>
										<td><?php echo esc_html( $gift_card->get_formatted_initial_balance() ); ?></td>
										<td><strong><?php echo esc_html( $gift_card->get_formatted_balance() ); ?></strong></td>
										<td><span class="os-column-status <?php echo esc_attr( $status_class ); ?>"><?php echo esc_html( isset( $labels[ $status ] ) ? $labels[ $status ] : $status ); ?></span></td>
										<td><?php echo esc_html( $gift_card->expires_at && '0000-00-00' !== $gift_card->expires_at ? date_i18n( get_option( 'date_format' ), strtotime( $gift_card->expires_at ) ) : '—' ); ?></td>
										<td class="lpgc-row-actions">
											<a href="#" title="<?php esc_attr_e( 'History', 'latepoint-plus' ); ?>" aria-label="<?php esc_attr_e( 'History', 'latepoint-plus' ); ?>" data-os-action="<?php echo esc_attr( OsRouterHelper::build_route_name( 'gift_cards', 'transactions' ) ); ?>" data-os-params="<?php echo esc_attr( $params ); ?>" data-os-output-target="side-panel"><i class="latepoint-icon latepoint-icon-clock"></i></a>
											<a href="#" class="lpgc-danger" title="<?php esc_attr_e( 'Delete', 'latepoint-plus' ); ?>" aria-label="<?php esc_attr_e( 'Delete', 'latepoint-plus' ); ?>"
												data-os-action="<?php echo esc_attr( OsRouterHelper::build_route_name( 'gift_cards', 'destroy' ) ); ?>"
												data-os-params="<?php echo esc_attr( http_build_query( array( 'id' => $gift_card->id, '_wpnonce' => wp_create_nonce( 'lpgc_delete_card_' . $gift_card->id ) ) ) ); ?>"
												data-os-prompt="<?php esc_attr_e( 'Delete this gift card and its history?', 'latepoint-plus' ); ?>"
												data-os-success-action="reload"><i class="latepoint-icon latepoint-icon-trash-2"></i></a>
										</td>
									</tr>
								<?php endforeach; ?>
							</tbody>
						</table>
					</div>
				</div>
				<div class="os-pagination-w">
					<div class="pagination-info"><?php echo $info_html; // phpcs:ignore WordPress.Security.EscapeOutput ?></div>
					<?php if ( $total_pages > 1 ) : ?>
						<div class="lpgc-page-links">
							<?php for ( $i = 1; $i <= $total_pages; $i++ ) : ?>
								<a class="<?php echo $i === $current_page ? 'is-current' : ''; ?>" href="<?php echo esc_url( OsRouterHelper::build_link( array( 'gift_cards', 'index' ), array( 'page_number' => $i, 'filter' => $filter ) ) ); ?>"><?php echo esc_html( $i ); ?></a>
							<?php endfor; ?>
						</div>
					<?php endif; ?>
				</div>
			</div>
		</div>
	<?php else : ?>
		<div class="no-results-w highlighted">
			<div class="icon-w"><i class="latepoint-icon latepoint-icon-tag"></i></div>
			<h2 class="no-results-heading"><?php $is_filtered ? esc_html_e( 'No gift cards match your search', 'latepoint-plus' ) : esc_html_e( 'No gift cards yet', 'latepoint-plus' ); ?></h2>
			<div class="no-results-sub"><?php $is_filtered ? esc_html_e( 'Try a different code or status.', 'latepoint-plus' ) : esc_html_e( 'Add one by hand, or create a sales link so customers can buy them.', 'latepoint-plus' ); ?></div>
			<a href="#" <?php echo $new_btn_attr; // phpcs:ignore WordPress.Security.EscapeOutput ?> class="latepoint-btn"><span><?php esc_html_e( 'Add gift card', 'latepoint-plus' ); ?></span><i class="latepoint-icon latepoint-icon-arrow-right"></i></a>
		</div>
	<?php endif; ?>

	<form class="lpgc-form lpgc-settings white-box" data-lpgc-route="<?php echo esc_attr( OsRouterHelper::build_route_name( 'gift_cards', 'save_settings' ) ); ?>">
		<?php wp_nonce_field( 'lpgc_save_card', '_wpnonce', false ); ?>
		<div class="white-box-content">
			<div class="os-form-sub-header"><h3><?php esc_html_e( 'Reminders and cashback', 'latepoint-plus' ); ?></h3></div>
			<div class="os-row">
				<?php
				echo OsFormHelper::text_field( 'reminder_days', __( 'Remind about unused balance (days before expiry, 0 = off)', 'latepoint-plus' ), OsGiftCardSalesHelper::get_reminder_days(), array( 'type' => 'number', 'min' => '0', 'max' => '365', 'step' => '1', 'theme' => 'simple' ), array( 'class' => 'os-col-6' ) );
				echo OsFormHelper::text_field( 'cashback_percent', __( 'Cashback on bookings, paid as store credit (%, 0 = off)', 'latepoint-plus' ), OsStoreCreditHelper::get_cashback_percent(), array( 'type' => 'number', 'min' => '0', 'max' => '100', 'step' => '0.01', 'theme' => 'simple' ), array( 'class' => 'os-col-6' ) );
				?>
			</div>
			<p class="lpgc-hint"><?php esc_html_e( 'Cashback is a percentage of the money a customer actually paid (not gift cards or store credit), added once the order is paid in full. Buying a gift card earns none.', 'latepoint-plus' ); ?></p>
			<button type="submit" class="latepoint-btn latepoint-btn-outline latepoint-btn-sm"><span><?php esc_html_e( 'Save settings', 'latepoint-plus' ); ?></span></button>
		</div>
	</form>
</div>
