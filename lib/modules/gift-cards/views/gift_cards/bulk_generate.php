<?php
/**
 * Bulk generate (side panel).
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$symbol = trim( OsSettingsHelper::get_settings_value( 'currency_symbol_before', '' ) . OsSettingsHelper::get_settings_value( 'currency_symbol_after', '' ) );
?>
<div class="os-form-w">
	<form class="lpgc-form" data-lpgc-route="<?php echo esc_attr( OsRouterHelper::build_route_name( 'gift_cards', 'bulk_generate' ) ); ?>">
		<div class="os-form-header">
			<h2><?php esc_html_e( 'Bulk generate', 'latepoint-plus' ); ?></h2>
			<a href="#" class="latepoint-side-panel-close latepoint-side-panel-close-trigger"><i class="latepoint-icon latepoint-icon-x"></i></a>
		</div>
		<div class="os-form-content lpgc-fields">
			<?php wp_nonce_field( 'lpgc_bulk', '_wpnonce', false ); ?>
			<div class="lpgc-columns">
				<label class="lpgc-field">
					<span><?php esc_html_e( 'How many (max 100)', 'latepoint-plus' ); ?></span>
					<input type="number" name="quantity" min="1" max="100" step="1" value="10" required>
				</label>
				<label class="lpgc-field">
					<span><?php echo esc_html( __( 'Value of each', 'latepoint-plus' ) . ( $symbol ? ' (' . $symbol . ')' : '' ) ); ?></span>
					<input type="number" name="balance" min="0.01" step="0.01" inputmode="decimal" value="50.00" required>
				</label>
			</div>
			<div class="lpgc-columns">
				<label class="lpgc-field">
					<span><?php esc_html_e( 'Code prefix', 'latepoint-plus' ); ?></span>
					<input type="text" name="prefix" value="GC" maxlength="10">
				</label>
				<label class="lpgc-field">
					<span><?php esc_html_e( 'Expires (optional)', 'latepoint-plus' ); ?></span>
					<input type="date" name="expires_at">
				</label>
			</div>
			<div class="lpgc-result" hidden>
				<label class="lpgc-field">
					<span class="lpgc-result-message"></span>
					<textarea rows="10" readonly></textarea>
				</label>
				<button type="button" class="latepoint-btn latepoint-btn-outline latepoint-btn-sm lpgc-copy-codes"><?php esc_html_e( 'Copy all codes', 'latepoint-plus' ); ?></button>
			</div>
		</div>
		<div class="os-form-buttons os-quick-form-buttons lpgc-buttons">
			<button type="submit" class="latepoint-btn"><?php esc_html_e( 'Generate', 'latepoint-plus' ); ?></button>
			<a href="<?php echo esc_url( OsRouterHelper::build_link( array( 'gift_cards', 'index' ) ) ); ?>" class="latepoint-btn latepoint-btn-outline lpgc-done" hidden><?php esc_html_e( 'Done', 'latepoint-plus' ); ?></a>
		</div>
	</form>
</div>
