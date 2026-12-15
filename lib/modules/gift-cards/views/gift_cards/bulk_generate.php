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
			<div class="os-row">
				<?php
				echo OsFormHelper::text_field( 'quantity', __( 'How many (max 100)', 'latepoint-plus' ), '10', array( 'type' => 'number', 'min' => '1', 'max' => '100', 'step' => '1', 'class' => 'required', 'theme' => 'simple' ), array( 'class' => 'os-col-6' ) );
				echo OsFormHelper::text_field( 'balance', __( 'Value of each', 'latepoint-plus' ) . ( $symbol ? ' (' . $symbol . ')' : '' ), '50.00', array( 'type' => 'number', 'min' => '0.01', 'step' => '0.01', 'inputmode' => 'decimal', 'class' => 'required', 'theme' => 'simple' ), array( 'class' => 'os-col-6' ) );
				?>
			</div>
			<div class="os-row">
				<?php
				echo OsFormHelper::text_field( 'prefix', __( 'Code prefix', 'latepoint-plus' ), 'GC', array( 'maxlength' => 10, 'theme' => 'simple' ), array( 'class' => 'os-col-6' ) );
				echo OsFormHelper::text_field( 'expires_at', __( 'Expires (optional)', 'latepoint-plus' ), '', array( 'type' => 'date', 'theme' => 'simple' ), array( 'class' => 'os-col-6' ) );
				?>
			</div>
			<div class="lpgc-result" hidden>
				<?php echo OsFormHelper::textarea_field( 'lpgc_codes', '', '', array( 'rows' => 10, 'readonly' => 'readonly', 'theme' => 'simple', 'placeholder' => '' ) ); ?>
				<p class="lpgc-hint lpgc-result-message"></p>
				<button type="button" class="latepoint-btn latepoint-btn-outline latepoint-btn-sm lpgc-copy-codes"><?php esc_html_e( 'Copy all codes', 'latepoint-plus' ); ?></button>
			</div>
		</div>
		<div class="os-form-buttons os-quick-form-buttons lpgc-buttons">
			<button type="submit" class="latepoint-btn latepoint-btn-block latepoint-btn-lg"><?php esc_html_e( 'Generate', 'latepoint-plus' ); ?></button>
			<a href="<?php echo esc_url( OsRouterHelper::build_link( array( 'gift_cards', 'index' ) ) ); ?>" class="latepoint-btn latepoint-btn-outline lpgc-done" hidden><?php esc_html_e( 'Done', 'latepoint-plus' ); ?></a>
		</div>
	</form>
</div>
