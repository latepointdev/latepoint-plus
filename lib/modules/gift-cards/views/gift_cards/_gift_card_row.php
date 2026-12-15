<?php
/**
 * Gift Card Row Partial
 *
 * @package LatePointGiftCards
 * @var OsGiftCardModel $gift_card
 */

if (!defined('ABSPATH')) {
	exit;
}
?>
<tr class="os-item-row os-gift-card-row" data-id="<?php echo esc_attr($gift_card->id); ?>">
	<td class="os-column-faded text-center">
		<?php echo esc_html($gift_card->id); ?>
	</td>
	<td class="os-column-code">
		<div class="os-link-wrapper"
			data-os-action="<?php echo esc_attr(OsRouterHelper::build_route_name('gift_cards', 'edit_form')); ?>"
			data-os-params="<?php echo esc_attr(http_build_query(array('id' => $gift_card->id))); ?>"
			data-os-output-target="side-panel" data-os-after-call="latepoint_init_gift_cards">
			<strong><?php echo esc_html($gift_card->code); ?></strong>
		</div>
	</td>
	<td class="os-column-name text-left">
		<div class="os-link-wrapper"
			data-os-action="<?php echo esc_attr(OsRouterHelper::build_route_name('gift_cards', 'edit_form')); ?>"
			data-os-params="<?php echo esc_attr(http_build_query(array('id' => $gift_card->id))); ?>"
			data-os-output-target="side-panel" data-os-after-call="latepoint_init_gift_cards">
			<div class="coupon-name">
				<?php echo esc_html($gift_card->name ? $gift_card->name : '—'); ?>
			</div>
		</div>
	</td>
	<td class="os-column-initial-balance">
		<?php echo esc_html($gift_card->get_formatted_initial_balance()); ?>
	</td>
	<td class="os-column-current-balance">
		<span class="balance-amount <?php echo $gift_card->has_balance() ? 'has-balance' : 'no-balance'; ?>">
			<?php echo esc_html($gift_card->get_formatted_balance()); ?>
		</span>
	</td>
	<td class="os-column-status">
		<span class="os-status-badge <?php echo esc_attr($gift_card->get_status_class()); ?>">
			<?php echo esc_html($gift_card->get_nice_status()); ?>
		</span>
	</td>
	<td class="os-column-expires">
		<?php
		$expires_timestamp = !empty($gift_card->expires_at) ? strtotime($gift_card->expires_at) : false;
		if ($expires_timestamp && $expires_timestamp > 0) {
			$expires = new DateTime($gift_card->expires_at);
			$today = new DateTime('today');
			$is_expired = $expires < $today;
			$class = $is_expired ? 'expired' : '';
			echo '<span class="expires-date ' . esc_attr($class) . '">' . esc_html(date_i18n(get_option('date_format'), $expires_timestamp)) . '</span>';
		} else {
			echo '<span class="no-expiry">—</span>';
		}
		?>
	</td>
	<td class="os-column-created">
		<?php
		if (!empty($gift_card->created_at)) {
			echo esc_html(date_i18n(get_option('date_format'), strtotime($gift_card->created_at)));
		}
		?>
	</td>
	<td class="os-column-actions">
		<div class="os-table-actions">
			<a href="#" class="btn-table-action"
			   title="<?php esc_attr_e( 'Edit', 'latepoint-plus' ); ?>"
			   data-os-action="<?php echo esc_attr( OsRouterHelper::build_route_name( 'gift_cards', 'edit_form' ) ); ?>"
			   data-os-params="<?php echo esc_attr( http_build_query( array( 'id' => $gift_card->id ) ) ); ?>"
			   data-os-output-target="side-panel"
			   data-os-after-call="latepoint_init_gift_cards">
				<i class="latepoint-icon latepoint-icon-edit-3"></i>
			</a>
			<a href="#" class="btn-table-action"
			   title="<?php esc_attr_e( 'Transactions', 'latepoint-plus' ); ?>"
			   data-os-action="<?php echo esc_attr( OsRouterHelper::build_route_name( 'gift_cards', 'transactions' ) ); ?>"
			   data-os-params="<?php echo esc_attr( http_build_query( array( 'id' => $gift_card->id ) ) ); ?>"
			   data-os-output-target="side-panel">
				<i class="latepoint-icon latepoint-icon-file-text"></i>
			</a>
			<a href="#" class="btn-table-action btn-table-action-danger"
			   title="<?php esc_attr_e( 'Delete', 'latepoint-plus' ); ?>"
			   data-os-prompt="<?php esc_attr_e( 'Are you sure you want to delete this gift card?', 'latepoint-plus' ); ?>"
			   data-os-action="<?php echo esc_attr( OsRouterHelper::build_route_name( 'gift_cards', 'destroy' ) ); ?>"
			   data-os-params="<?php echo esc_attr( http_build_query( array( 'id' => $gift_card->id ) ) ); ?>"
			   data-os-success-action="reload">
				<i class="latepoint-icon latepoint-icon-trash-2"></i>
			</a>
		</div>
	</td>
</tr>