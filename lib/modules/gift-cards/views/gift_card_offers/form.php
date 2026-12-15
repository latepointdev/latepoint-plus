<?php
/**
 * Add / edit a sales link (side panel).
 *
 * @var OsGiftCardOfferModel $offer
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$symbol = trim( OsSettingsHelper::get_settings_value( 'currency_symbol_before', '' ) . OsSettingsHelper::get_settings_value( 'currency_symbol_after', '' ) );
$suffix = $symbol ? ' (' . $symbol . ')' : '';
$money  = function ( $value ) {
	return ( null === $value || '' === $value ) ? '' : number_format( floatval( $value ), 2, '.', '' );
};
?>
<div class="os-form-w">
	<form class="lpgc-form" data-lpgc-route="<?php echo esc_attr( OsRouterHelper::build_route_name( 'gift_card_offers', 'save' ) ); ?>">
		<div class="os-form-header">
			<h2><?php $offer->is_new_record() ? esc_html_e( 'New sales link', 'latepoint-plus' ) : esc_html_e( 'Edit sales link', 'latepoint-plus' ); ?></h2>
			<a href="#" class="latepoint-side-panel-close latepoint-side-panel-close-trigger"><i class="latepoint-icon latepoint-icon-x"></i></a>
		</div>
		<div class="os-form-content lpgc-fields">
			<?php wp_nonce_field( 'lpgc_save_offer', '_wpnonce', false ); ?>
			<input type="hidden" name="offer[id]" value="<?php echo esc_attr( $offer->id ); ?>">
			<label class="lpgc-field">
				<span><?php esc_html_e( 'Name buyers see', 'latepoint-plus' ); ?></span>
				<input type="text" name="offer[name]" maxlength="110" required value="<?php echo esc_attr( $offer->name ); ?>">
			</label>
			<div class="lpgc-columns">
				<label class="lpgc-field">
					<span><?php echo esc_html( __( 'Price', 'latepoint-plus' ) . $suffix ); ?></span>
					<input type="number" name="offer[price]" min="0.01" step="0.01" inputmode="decimal" required value="<?php echo esc_attr( $money( $offer->price ) ); ?>">
				</label>
				<label class="lpgc-field">
					<span><?php echo esc_html( __( 'Credit on the card', 'latepoint-plus' ) . $suffix ); ?></span>
					<input type="number" name="offer[value]" min="0.01" step="0.01" inputmode="decimal" required value="<?php echo esc_attr( $money( $offer->value ) ); ?>">
				</label>
			</div>
			<div class="lpgc-columns">
				<label class="lpgc-field">
					<span><?php esc_html_e( 'Valid for days (0 = no expiry)', 'latepoint-plus' ); ?></span>
					<input type="number" name="offer[valid_days]" min="0" step="1" value="<?php echo esc_attr( (int) $offer->valid_days ); ?>">
				</label>
				<label class="lpgc-field">
					<span><?php esc_html_e( 'Status', 'latepoint-plus' ); ?></span>
					<select name="offer[status]">
						<option value="active" <?php selected( $offer->status, 'active' ); ?>><?php esc_html_e( 'On sale', 'latepoint-plus' ); ?></option>
						<option value="inactive" <?php selected( $offer->status, 'inactive' ); ?>><?php esc_html_e( 'Off', 'latepoint-plus' ); ?></option>
					</select>
				</label>
			</div>
		</div>
		<div class="os-form-buttons os-quick-form-buttons lpgc-buttons">
			<button type="submit" class="latepoint-btn"><?php esc_html_e( 'Save sales link', 'latepoint-plus' ); ?></button>
		</div>
	</form>
</div>
