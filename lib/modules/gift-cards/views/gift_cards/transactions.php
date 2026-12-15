<?php
/**
 * Gift Card Transactions View
 *
 * @package LatePointGiftCards
 * @var OsGiftCardModel $gift_card
 * @var array $transactions
 */

if (!defined('ABSPATH')) {
	exit;
}
?>

<div class="os-form-w">
	<div class="os-form-header">
		<h2>
			<?php
			printf(
				/* translators: %s: gift card code */
				esc_html__('Transactions for %s', 'latepoint-plus'),
				esc_html($gift_card->code)
			);
			?>
		</h2>
		<a href="#" class="latepoint-side-panel-close latepoint-side-panel-close-trigger">
			<i class="latepoint-icon latepoint-icon-x"></i>
		</a>
	</div>

	<div class="os-form-content" style="padding: 20px;">
		<!-- Gift Card Summary -->
		<div class="os-gift-card-summary"
			style="margin-bottom: 20px; padding: 15px; background-color: var(--latepoint-color-bg-light); border-radius: 8px;">
			<div class="summary-row" style="display: flex; justify-content: space-between; margin-bottom: 5px;">
				<span class="summary-label"><?php esc_html_e('Initial Balance:', 'latepoint-plus'); ?></span>
				<span
					class="summary-value"><strong><?php echo esc_html($gift_card->get_formatted_initial_balance()); ?></strong></span>
			</div>
			<div class="summary-row" style="display: flex; justify-content: space-between; margin-bottom: 5px;">
				<span class="summary-label"><?php esc_html_e('Current Balance:', 'latepoint-plus'); ?></span>
				<span class="summary-value balance-current"><strong
						style="color: var(--latepoint-color-primary)"><?php echo esc_html($gift_card->get_formatted_balance()); ?></strong></span>
			</div>
			<div class="summary-row" style="display: flex; justify-content: space-between;">
				<span class="summary-label"><?php esc_html_e('Status:', 'latepoint-plus'); ?></span>
				<span class="summary-value">
					<span class="os-status-badge <?php echo esc_attr($gift_card->get_status_class()); ?>">
						<?php echo esc_html($gift_card->get_nice_status()); ?>
					</span>
				</span>
			</div>
		</div>

		<!-- Transactions List -->
		<div class="os-form-sub-header">
			<h3><?php esc_html_e('Transaction History', 'latepoint-plus'); ?></h3>
		</div>

		<div class="os-transactions-list" style="margin-top: 20px;">
			<?php if (!empty($transactions)): ?>
				<table class="os-table os-transactions-table"
					style="width: 100%; text-align: left; border-collapse: collapse;">
					<thead>
						<tr>
							<th style="padding-bottom: 10px; border-bottom: 1px solid var(--latepoint-color-border);">
								<?php esc_html_e('Date', 'latepoint-plus'); ?></th>
							<th style="padding-bottom: 10px; border-bottom: 1px solid var(--latepoint-color-border);">
								<?php esc_html_e('Type', 'latepoint-plus'); ?></th>
							<th
								style="padding-bottom: 10px; border-bottom: 1px solid var(--latepoint-color-border); text-align: right;">
								<?php esc_html_e('Amount', 'latepoint-plus'); ?></th>
							<th
								style="padding-bottom: 10px; border-bottom: 1px solid var(--latepoint-color-border); text-align: center;">
								<?php esc_html_e('Order', 'latepoint-plus'); ?></th>
						</tr>
					</thead>
					<tbody>
						<?php foreach ($transactions as $transaction): ?>
							<tr class="transaction-row <?php echo esc_attr($transaction->get_transaction_type_class()); ?>">
								<td class="column-date" style="padding: 15px 0 5px;">
									<?php echo esc_html($transaction->get_formatted_date()); ?>
								</td>
								<td class="column-type" style="padding: 15px 0 5px;">
									<span
										class="transaction-type-badge <?php echo esc_attr($transaction->get_transaction_type_class()); ?>">
										<?php echo esc_html($transaction->get_nice_transaction_type()); ?>
									</span>
								</td>
								<td class="column-amount" style="padding: 15px 0 5px; text-align: right;">
									<span class="amount <?php echo esc_attr($transaction->get_transaction_type_class()); ?>"
										style="font-weight: 500;">
										<?php echo esc_html($transaction->get_formatted_amount()); ?>
									</span>
								</td>
								<td class="column-order" style="padding: 15px 0 5px; text-align: center;">
									<?php if (isset($transaction->order_id) && $transaction->order_id): ?>
										<a href="#" class="latepoint-btn latepoint-btn-white latepoint-btn-sm"
											data-os-action="<?php echo esc_attr(OsRouterHelper::build_route_name('bookings', 'quick_edit')); ?>"
											data-os-params="<?php echo esc_attr(http_build_query(array('id' => $transaction->order_id))); ?>"
											data-os-output-target="side-panel">
											#<?php echo esc_html($transaction->order_id); ?>
										</a>
									<?php else: ?>
										<span class="no-order" style="color: var(--latepoint-color-disabled);">—</span>
									<?php endif; ?>
								</td>
							</tr>
							<?php if (!empty($transaction->notes)): ?>
								<tr class="transaction-notes-row">
									<td colspan="4"
										style="padding-bottom: 15px; border-bottom: 1px solid var(--latepoint-color-border-light);">
										<div class="transaction-notes latepoint-message latepoint-message-subtle"
											style="margin-top: 5px; padding: 5px 10px;">
											<i class="latepoint-icon latepoint-icon-message-square"></i>
											<?php echo esc_html($transaction->notes); ?>
										</div>
									</td>
								</tr>
							<?php else: ?>
								<tr>
									<td colspan="4"
										style="padding-top: 10px; border-bottom: 1px solid var(--latepoint-color-border-light);">
									</td>
								</tr>
							<?php endif; ?>
						<?php endforeach; ?>
					</tbody>
				</table>
			<?php else: ?>
				<div class="latepoint-message latepoint-message-subtle">
					<?php esc_html_e('No transactions found for this gift card.', 'latepoint-plus'); ?>
				</div>
			<?php endif; ?>
		</div>
	</div>

	<div class="os-form-buttons os-quick-form-buttons">
		<a href="#" class="latepoint-btn latepoint-btn-block latepoint-btn-lg"
			data-os-action="<?php echo esc_attr(OsRouterHelper::build_route_name('gift_cards', 'edit_form')); ?>"
			data-os-params="<?php echo esc_attr(http_build_query(array('id' => $gift_card->id))); ?>"
			data-os-output-target="side-panel" data-os-after-call="latepoint_init_gift_cards">
			<i class="latepoint-icon latepoint-icon-arrow-left"></i>
			<?php esc_html_e('Back to Gift Card', 'latepoint-plus'); ?>
		</a>
	</div>
</div>