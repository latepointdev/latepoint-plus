<?php
/**
 * Bulk Generate Gift Cards View
 *
 * @package LatePointGiftCards
 */

if (!defined('ABSPATH')) {
	exit;
}
?>

<div class="os-form-w">
	<form class="os-bulk-generate-form" action=""
		data-os-action="<?php echo esc_attr(OsRouterHelper::build_route_name('gift_cards', 'bulk_generate')); ?>"
		data-os-after-call="latepoint_gift_cards_bulk_generated">

		<div class="os-form-header">
			<h2><?php esc_html_e('Bulk Generate Gift Cards', 'latepoint-plus'); ?></h2>
			<a href="#" class="latepoint-side-panel-close latepoint-side-panel-close-trigger"><i
					class="latepoint-icon latepoint-icon-x"></i></a>
		</div>

		<div class="os-form-content">
			<div class="latepoint-message latepoint-message-subtle">
				<?php esc_html_e('Generate multiple gift cards at once with the same initial balance.', 'latepoint-plus'); ?>
			</div>

			<div class="os-row">
				<div class="os-col-6">
					<?php echo OsFormHelper::number_field('quantity', __('Number of Gift Cards', 'latepoint-plus'), 10, null, null, ['theme' => 'simple', 'min' => 1, 'max' => 100, 'required' => 'required']); ?>
					<div class="latepoint-message latepoint-message-subtle">
						<?php esc_html_e('Maximum 100 gift cards per batch.', 'latepoint-plus'); ?></div>
				</div>
				<div class="os-col-6">
					<?php echo OsFormHelper::number_field('balance', __('Balance per Card', 'latepoint-plus'), 100, null, null, ['theme' => 'simple', 'step' => '.01', 'min' => '0.01', 'required' => 'required']); ?>
				</div>
			</div>

			<?php echo OsFormHelper::text_field('prefix', __('Code Prefix (Optional)', 'latepoint-plus'), 'GC', ['theme' => 'simple', 'maxlength' => 10, 'placeholder' => __('e.g., HOLIDAY, PROMO', 'latepoint-plus')]); ?>
			<div class="latepoint-message latepoint-message-subtle">
				<?php esc_html_e('Codes will be generated as PREFIX-XXXXXXXX.', 'latepoint-plus'); ?></div>

			<?php echo OsFormHelper::text_field('expires_at', __('Expiration Date (Optional)', 'latepoint-plus'), '', ['theme' => 'simple', 'class' => 'os-mask-date', 'placeholder' => __('Leave empty for no expiration', 'latepoint-plus')]); ?>

			<div class="os-form-sub-header">
				<h3><?php esc_html_e('Preview', 'latepoint-plus'); ?></h3>
			</div>

			<div class="os-bulk-preview"
				style="background-color: var(--latepoint-color-bg-light); padding: 20px; border-radius: 8px;">
				<div class="preview-content">
					<p>
						<?php
						printf(
							/* translators: 1: number of cards, 2: balance amount */
							esc_html__('You will create %1$s gift cards with %2$s balance each.', 'latepoint-plus'),
							'<span id="preview-quantity" style="font-weight: bold; color: var(--latepoint-color-primary);">10</span>',
							'<span id="preview-balance" style="font-weight: bold; color: var(--latepoint-color-primary);">' . (class_exists('OsSettingsHelper') ? OsSettingsHelper::get_settings_value('currency_symbol', '$') : '$') . '100.00</span>'
						);
						?>
					</p>
					<p class="preview-total" style="font-size: 1.1em; margin-top: 10px;">
						<?php
						printf(
							/* translators: %s: total value */
							esc_html__('Total value: %s', 'latepoint-plus'),
							'<strong id="preview-total">' . (class_exists('OsSettingsHelper') ? OsSettingsHelper::get_settings_value('currency_symbol', '$') : '$') . '1,000.00</strong>'
						);
						?>
					</p>
				</div>
			</div>
		</div>

		<div class="os-form-buttons os-quick-form-buttons">
			<button type="submit" class="latepoint-btn latepoint-btn-block latepoint-btn-lg">
				<?php esc_html_e('Generate Gift Cards', 'latepoint-plus'); ?>
			</button>
		</div>
	</form>

	<div class="os-bulk-results" style="display: none;">
		<div class="os-form-header">
			<h2><?php esc_html_e('Generated Gift Cards', 'latepoint-plus'); ?></h2>
			<a href="#" class="latepoint-side-panel-close latepoint-side-panel-close-trigger"><i
					class="latepoint-icon latepoint-icon-x"></i></a>
		</div>
		<div class="os-form-content">
			<div class="results-message latepoint-message latepoint-message-success" style="margin-bottom: 20px;"></div>

			<div class="os-form-sub-header">
				<h3><?php esc_html_e('Gift Card Codes:', 'latepoint-plus'); ?></h3>
			</div>

			<?php echo OsFormHelper::textarea_field('generated-codes', false, '', ['theme' => 'simple', 'readonly' => 'readonly', 'rows' => 10, 'id' => 'generated-codes']); ?>

			<div style="margin-top: 15px;">
				<button type="button" class="latepoint-btn latepoint-btn-outline" id="copy-codes-btn">
					<i class="latepoint-icon latepoint-icon-copy"></i>
					<?php esc_html_e('Copy All Codes', 'latepoint-plus'); ?>
				</button>
			</div>
		</div>
	</div>
</div>