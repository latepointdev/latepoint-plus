<?php
/**
 * Gift Card Form View
 *
 * @package LatePointGiftCards
 * @var OsGiftCardModel $gift_card
 * @var string $form_action
 */

if (!defined('ABSPATH')) {
	exit;
}

$is_new = !$gift_card->id;
$form_route = $is_new ? 'create' : 'update';
?>

<div class="os-form-w <?php echo ($is_new) ? 'is-new-gift-card' : 'is-existing-gift-card'; ?>"
	data-refresh-route-name="<?php echo esc_attr(OsRouterHelper::build_route_name('gift_cards', 'new_form')); ?>">
	<form action="" data-os-action="<?php echo esc_attr(OsRouterHelper::build_route_name('gift_cards', $form_route)); ?>"
		class="os-gift-card-form" data-os-success-action="reload" data-os-after-call="latepoint_gift_card_saved">

		<div class="os-form-header">
			<?php if ($is_new) { ?>
				<h2><?php esc_html_e('Create Gift Card', 'latepoint-plus'); ?></h2>
			<?php } else { ?>
				<h2><?php esc_html_e('Edit Gift Card', 'latepoint-plus'); ?></h2>
			<?php } ?>
			<a href="#" class="latepoint-side-panel-close latepoint-side-panel-close-trigger"><i
					class="latepoint-icon latepoint-icon-x"></i></a>
		</div>

		<div class="os-form-content">
			<?php if (!$is_new): ?>
				<input type="hidden" name="gift_card[id]" value="<?php echo esc_attr($gift_card->id); ?>">
				<div class="quick-booking-info">
					<?php echo '<span>' . esc_html__('Gift Card ID:', 'latepoint-plus') . '</span><strong>' . esc_html($gift_card->id) . '</strong>'; ?>
				</div>
				<div class="coupon-statistics-w">
					<div class="coupon-stat-box">
						<div class="stat-label"><?php echo esc_html__('Times Used', 'latepoint-plus'); ?></div>
						<div class="stat-value">
							<?php
							$stats = OsGiftCardsHelper::get_usage_stats($gift_card->id);
							echo esc_html($stats['usage_count']);
							?>
						</div>
					</div>
					<div class="coupon-stat-box">
						<div class="stat-label"><?php echo esc_html__('Total Charged', 'latepoint-plus'); ?></div>
						<div class="stat-value">
							<?php
							echo esc_html(
								class_exists('OsMoneyHelper') ?
								OsMoneyHelper::format_price($stats['total_charges'], true, false) :
								number_format($stats['total_charges'], 2)
							);
							?>
						</div>
					</div>
					<div class="coupon-stat-box">
						<div class="stat-label"><?php echo esc_html__('Total Refunded', 'latepoint-plus'); ?></div>
						<div class="stat-value">
							<?php
							echo esc_html(
								class_exists('OsMoneyHelper') ?
								OsMoneyHelper::format_price($stats['total_refunds'], true, false) :
								number_format($stats['total_refunds'], 2)
							);
							?>
						</div>
					</div>
				</div>
			<?php endif; ?>

			<!-- Basic Details -->
			<div class="os-form-sub-header">
				<h3><?php esc_html_e('General Information', 'latepoint-plus'); ?></h3>
			</div>
			<?php
			$code_args = ['theme' => 'simple'];
			if (!$is_new)
				$code_args['readonly'] = 'readonly';
			echo OsFormHelper::text_field('gift_card[code]', __('Gift Card Code', 'latepoint-plus'), $gift_card->code, $code_args);
			?>
			<div class="latepoint-message latepoint-message-subtle">
				<?php esc_html_e('Unique code that customers will enter at checkout.', 'latepoint-plus'); ?>
			</div>

			<?php echo OsFormHelper::text_field('gift_card[name]', __('Name (Optional)', 'latepoint-plus'), $gift_card->name, ['theme' => 'simple', 'placeholder' => __('e.g., Birthday Gift for John', 'latepoint-plus')]); ?>

			<div class="os-row">
				<div class="os-col-6">
					<?php
					$initial_args = ['theme' => 'simple'];
					if (!$is_new) {
						$initial_args['readonly'] = 'readonly';
					}
					echo OsFormHelper::text_field('gift_card[initial_balance]', __('Initial Balance', 'latepoint-plus'), $is_new ? '' : $gift_card->initial_balance, $initial_args);
					?>
				</div>
				<div class="os-col-6">
					<?php
					if ($is_new) {
						echo '<div class="latepoint-message latepoint-message-subtle">' . esc_html__('A new card starts with its initial balance.', 'latepoint-plus') . '</div>';
					} else {
						// Read-only: balances only change through logged, atomic operations.
						echo OsFormHelper::text_field('gift_card_current_balance_display', __('Current Balance', 'latepoint-plus'), $gift_card->current_balance, ['theme' => 'simple', 'readonly' => 'readonly']);
					}
					?>
				</div>
			</div>

			<?php if (!$is_new): ?>
				<div class="os-row">
					<div class="os-col-6">
						<?php echo OsFormHelper::text_field('balance_adjustment', __('Adjust Balance (optional)', 'latepoint-plus'), '', ['theme' => 'simple', 'placeholder' => __('e.g. 10 or -5', 'latepoint-plus')]); ?>
					</div>
					<div class="os-col-6">
						<?php echo OsFormHelper::text_field('balance_adjustment_note', __('Reason', 'latepoint-plus'), '', ['theme' => 'simple']); ?>
					</div>
				</div>
				<div class="latepoint-message latepoint-message-subtle">
					<?php esc_html_e('Adds (or, with a minus sign, removes) credit and records it in the card history. The balance itself cannot be typed over, so it never overwrites credit spent in the meantime.', 'latepoint-plus'); ?>
				</div>
			<?php endif; ?>

			<div class="os-row">
				<div class="os-col-12">
					<?php echo OsFormHelper::select_field('gift_card[status]', __('Status', 'latepoint-plus'), OsGiftCardModel::get_statuses(), $gift_card->status); ?>
				</div>
			</div>

			<div class="os-form-sub-header">
				<h3><?php esc_html_e('Time Restrictions', 'latepoint-plus'); ?></h3>
			</div>
			<div class="latepoint-message latepoint-message-subtle">
				<?php esc_html_e('You can set an expiration date for when this gift card expires. Leaving it blank will allow it to be used indefinitely.', 'latepoint-plus'); ?>
			</div>
			<div class="os-row">
				<div class="os-col-6">
					<?php
					$expires_value = '';
					if (!empty($gift_card->expires_at) && $gift_card->expires_at !== '0000-00-00' && $gift_card->expires_at !== '0000-00-00 00:00:00') {
						$expires_value = OsWpDateTime::date_from_db_format($gift_card->expires_at);
					}
					echo OsFormHelper::text_field('gift_card[expires_at]', __('Expiration Date', 'latepoint-plus'), $expires_value, ['theme' => 'simple', 'class' => 'os-mask-date']);
					?>
				</div>
			</div>

			<div class="os-form-sub-header">
				<h3><?php esc_html_e('Usage Constraints', 'latepoint-plus'); ?></h3>
			</div>
			<div class="os-row">
				<div class="os-col-12">
					<?php
					if (class_exists('OsFormHelper')) {
						echo OsFormHelper::select_field('gift_card[customer_id]', __('Assign to Customer (Optional)', 'latepoint-plus'), OsCustomerHelper::get_customers_for_select(), $gift_card->customer_id, ['placeholder' => __('Any customer can use', 'latepoint-plus')]);
					} else {
						echo OsFormHelper::text_field('gift_card[customer_id]', __('Customer ID (Optional)', 'latepoint-plus'), $gift_card->customer_id, ['theme' => 'simple']);
					}
					?>
				</div>
				<div class="os-col-12">
					<?php echo OsFormHelper::textarea_field('gift_card[notes]', __('Notes (Optional)', 'latepoint-plus'), $gift_card->notes, ['theme' => 'simple', 'placeholder' => __('Internal notes...', 'latepoint-plus')]); ?>
				</div>
			</div>

			<?php if (!$is_new): ?>
				<div style="margin-top: 20px;">
					<a href="#" class="latepoint-btn latepoint-btn-outline latepoint-btn-block"
						data-os-action="<?php echo esc_attr(OsRouterHelper::build_route_name('gift_cards', 'transactions')); ?>"
						data-os-params="<?php echo esc_attr(http_build_query(array('id' => $gift_card->id))); ?>"
						data-os-output-target="side-panel">
						<i class="latepoint-icon latepoint-icon-list"></i>
						<?php esc_html_e('View All Transactions', 'latepoint-plus'); ?>
					</a>
				</div>
			<?php endif; ?>

		</div>

		<div class="os-form-buttons os-quick-form-buttons">
			<?php
			if ($is_new) {
				echo '<button name="submit" type="submit" class="latepoint-btn latepoint-btn-block latepoint-btn-lg">' . esc_html__('Create Gift Card', 'latepoint-plus') . '</button>';
			} else {
				echo '<div class="os-full">';
				echo '<button name="submit" type="submit" class="latepoint-btn latepoint-btn-block latepoint-btn-lg">' . esc_html__('Save Changes', 'latepoint-plus') . '</button>';
				echo '</div>';

				echo '<div class="os-compact">';
				echo '<a href="#" class="latepoint-btn latepoint-btn-secondary latepoint-btn-lg latepoint-btn-just-icon" 
				data-os-prompt="' . esc_attr__('Are you sure you want to delete this gift card?', 'latepoint-plus') . '" 
				data-os-redirect-to="' . esc_url(OsRouterHelper::build_link(array('gift_cards', 'index'))) . '" 
				data-os-params="' . esc_attr(http_build_query(array('id' => $gift_card->id))) . '" 
				data-os-success-action="redirect" 
				data-os-action="' . esc_attr(OsRouterHelper::build_route_name('gift_cards', 'destroy')) . '"
				title="' . esc_attr__('Delete Gift Card', 'latepoint-plus') . '">
					<i class="latepoint-icon latepoint-icon-trash1"></i>
				</a>';
				echo '</div>';
			}
			?>
		</div>
	</form>
</div>