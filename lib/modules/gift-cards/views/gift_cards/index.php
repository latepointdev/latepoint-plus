<?php
/**
 * Gift Cards list.
 *
 * @var OsGiftCardModel[] $gift_cards
 * @var int               $total_gift_cards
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
			<span><?php esc_html_e( 'Unspent balance', 'latepoint-plus' ); ?></span>
			<strong><?php echo esc_html( OsMoneyHelper::format_price( OsGiftCardsHelper::get_total_active_balance(), true, false ) ); ?></strong>
		</div>
	</div>

	<div class="lpgc-toolbar">
		<form class="lpgc-filters" method="get" action="<?php echo esc_url( admin_url( 'admin.php' ) ); ?>">
			<input type="hidden" name="page" value="latepoint">
			<input type="hidden" name="route_name" value="<?php echo esc_attr( OsRouterHelper::build_route_name( 'gift_cards', 'index' ) ); ?>">
			<input type="search" name="filter[code]" value="<?php echo esc_attr( $filter['code'] ); ?>" placeholder="<?php esc_attr_e( 'Search by code', 'latepoint-plus' ); ?>" aria-label="<?php esc_attr_e( 'Search by code', 'latepoint-plus' ); ?>">
			<select name="filter[status]" aria-label="<?php esc_attr_e( 'Status', 'latepoint-plus' ); ?>">
				<option value=""><?php esc_html_e( 'All statuses', 'latepoint-plus' ); ?></option>
				<?php foreach ( OsGiftCardModel::get_statuses() as $key => $label ) : ?>
					<option value="<?php echo esc_attr( $key ); ?>" <?php selected( $filter['status'], $key ); ?>><?php echo esc_html( $label ); ?></option>
				<?php endforeach; ?>
			</select>
			<button type="submit" class="latepoint-btn latepoint-btn-outline latepoint-btn-sm"><?php esc_html_e( 'Filter', 'latepoint-plus' ); ?></button>
			<?php if ( $is_filtered ) : ?>
				<a class="lpgc-reset" href="<?php echo esc_url( OsRouterHelper::build_link( array( 'gift_cards', 'index' ) ) ); ?>"><?php esc_html_e( 'Reset', 'latepoint-plus' ); ?></a>
			<?php endif; ?>
		</form>
		<div class="lpgc-actions">
			<a href="#" class="latepoint-btn latepoint-btn-sm" data-os-action="<?php echo esc_attr( OsRouterHelper::build_route_name( 'gift_cards', 'new_form' ) ); ?>" data-os-output-target="side-panel">
				<i class="latepoint-icon latepoint-icon-plus"></i><span><?php esc_html_e( 'Add gift card', 'latepoint-plus' ); ?></span>
			</a>
			<a href="#" class="latepoint-btn latepoint-btn-outline latepoint-btn-sm" data-os-action="<?php echo esc_attr( OsRouterHelper::build_route_name( 'gift_cards', 'bulk_generate_form' ) ); ?>" data-os-output-target="side-panel">
				<i class="latepoint-icon latepoint-icon-layers"></i><span><?php esc_html_e( 'Bulk generate', 'latepoint-plus' ); ?></span>
			</a>
			<a class="latepoint-btn latepoint-btn-outline latepoint-btn-sm" href="<?php echo esc_url( OsRouterHelper::build_admin_post_link( array( 'gift_cards', 'export_csv' ), array( '_wpnonce' => wp_create_nonce( 'lpgc_export' ) ) ) ); ?>">
				<i class="latepoint-icon latepoint-icon-download"></i><span><?php esc_html_e( 'Export CSV', 'latepoint-plus' ); ?></span>
			</a>
		</div>
	</div>

	<?php if ( $gift_cards ) : ?>
		<div class="lpgc-table-wrap">
			<table class="lpgc-table">
				<thead>
					<tr>
						<th><?php esc_html_e( 'Code', 'latepoint-plus' ); ?></th>
						<th><?php esc_html_e( 'Name', 'latepoint-plus' ); ?></th>
						<th class="lpgc-num"><?php esc_html_e( 'Value', 'latepoint-plus' ); ?></th>
						<th class="lpgc-num"><?php esc_html_e( 'Balance', 'latepoint-plus' ); ?></th>
						<th><?php esc_html_e( 'Status', 'latepoint-plus' ); ?></th>
						<th><?php esc_html_e( 'Expires', 'latepoint-plus' ); ?></th>
						<th><span class="screen-reader-text"><?php esc_html_e( 'Actions', 'latepoint-plus' ); ?></span></th>
					</tr>
				</thead>
				<tbody>
					<?php foreach ( $gift_cards as $gift_card ) : ?>
						<?php
						$expired = $gift_card->expires_at && '0000-00-00' !== $gift_card->expires_at && $gift_card->expires_at < gmdate( 'Y-m-d' );
						$status  = $expired && LATEPOINT_GIFT_CARD_STATUS_ACTIVE === $gift_card->status ? LATEPOINT_GIFT_CARD_STATUS_EXPIRED : $gift_card->status;
						$labels  = OsGiftCardModel::get_statuses();
						$params  = http_build_query( array( 'id' => $gift_card->id ) );
						?>
						<tr>
							<td class="lpgc-code-cell">
								<a href="#" data-os-action="<?php echo esc_attr( OsRouterHelper::build_route_name( 'gift_cards', 'edit_form' ) ); ?>" data-os-params="<?php echo esc_attr( $params ); ?>" data-os-output-target="side-panel"><?php echo esc_html( $gift_card->code ); ?></a>
							</td>
							<td data-label="<?php esc_attr_e( 'Name', 'latepoint-plus' ); ?>"><?php echo esc_html( $gift_card->name ? $gift_card->name : '—' ); ?></td>
							<td class="lpgc-num" data-label="<?php esc_attr_e( 'Value', 'latepoint-plus' ); ?>"><?php echo esc_html( $gift_card->get_formatted_initial_balance() ); ?></td>
							<td class="lpgc-num" data-label="<?php esc_attr_e( 'Balance', 'latepoint-plus' ); ?>"><strong><?php echo esc_html( $gift_card->get_formatted_balance() ); ?></strong></td>
							<td data-label="<?php esc_attr_e( 'Status', 'latepoint-plus' ); ?>"><span class="lpgc-pill lpgc-pill-<?php echo esc_attr( $status ); ?>"><?php echo esc_html( isset( $labels[ $status ] ) ? $labels[ $status ] : $status ); ?></span></td>
							<td data-label="<?php esc_attr_e( 'Expires', 'latepoint-plus' ); ?>"><?php echo esc_html( $gift_card->expires_at && '0000-00-00' !== $gift_card->expires_at ? date_i18n( get_option( 'date_format' ), strtotime( $gift_card->expires_at ) ) : '—' ); ?></td>
							<td class="lpgc-row-actions">
								<a href="#" title="<?php esc_attr_e( 'Edit', 'latepoint-plus' ); ?>" aria-label="<?php esc_attr_e( 'Edit', 'latepoint-plus' ); ?>" data-os-action="<?php echo esc_attr( OsRouterHelper::build_route_name( 'gift_cards', 'edit_form' ) ); ?>" data-os-params="<?php echo esc_attr( $params ); ?>" data-os-output-target="side-panel"><i class="latepoint-icon latepoint-icon-edit-3"></i></a>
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

		<div class="lpgc-pages">
			<span>
				<?php
				/* translators: %d: number of gift cards */
				echo esc_html( sprintf( _n( '%d gift card', '%d gift cards', $total_gift_cards, 'latepoint-plus' ), $total_gift_cards ) );
				?>
			</span>
			<?php if ( $total_pages > 1 ) : ?>
				<span class="lpgc-page-links">
					<?php for ( $i = 1; $i <= $total_pages; $i++ ) : ?>
						<a class="<?php echo $i === $current_page ? 'is-current' : ''; ?>" href="<?php echo esc_url( OsRouterHelper::build_link( array( 'gift_cards', 'index' ), array( 'page_number' => $i, 'filter' => $filter ) ) ); ?>"><?php echo esc_html( $i ); ?></a>
					<?php endfor; ?>
				</span>
			<?php endif; ?>
		</div>
	<?php else : ?>
		<div class="lpgc-empty">
			<i class="latepoint-icon latepoint-icon-tag"></i>
			<h3><?php $is_filtered ? esc_html_e( 'No gift cards match your search', 'latepoint-plus' ) : esc_html_e( 'No gift cards yet', 'latepoint-plus' ); ?></h3>
			<p><?php $is_filtered ? esc_html_e( 'Try a different code or status.', 'latepoint-plus' ) : esc_html_e( 'Add one by hand, or create a sales link so customers can buy them.', 'latepoint-plus' ); ?></p>
		</div>
	<?php endif; ?>
</div>
