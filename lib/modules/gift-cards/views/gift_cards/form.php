<?php
/**
 * Add / edit a gift card (side panel).
 *
 * @var OsGiftCardModel $gift_card
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$is_new = $gift_card->is_new_record();
$money  = function ( $value ) {
	return ( null === $value || '' === $value ) ? '' : number_format( floatval( $value ), 2, '.', '' );
};
$symbol  = trim( OsSettingsHelper::get_settings_value( 'currency_symbol_before', '' ) . OsSettingsHelper::get_settings_value( 'currency_symbol_after', '' ) );
$suffix  = $symbol ? ' (' . $symbol . ')' : '';
$expires = $gift_card->expires_at && '0000-00-00' !== $gift_card->expires_at ? $gift_card->expires_at : '';

$customers = new OsCustomerModel();
$customers = $customers->order_by( 'first_name asc, last_name asc' )->set_limit( 500 )->get_results_as_models();
?>
<div class="os-form-w">
	<form class="lpgc-form" data-lpgc-route="<?php echo esc_attr( OsRouterHelper::build_route_name( 'gift_cards', $is_new ? 'create' : 'update' ) ); ?>">
		<div class="os-form-header">
			<h2><?php $is_new ? esc_html_e( 'New gift card', 'latepoint-plus' ) : esc_html_e( 'Edit gift card', 'latepoint-plus' ); ?></h2>
			<a href="#" class="latepoint-side-panel-close latepoint-side-panel-close-trigger"><i class="latepoint-icon latepoint-icon-x"></i></a>
		</div>
		<div class="os-form-content lpgc-fields">
			<?php wp_nonce_field( 'lpgc_save_card', '_wpnonce', false ); ?>
			<?php if ( ! $is_new ) : ?>
				<input type="hidden" name="gift_card[id]" value="<?php echo esc_attr( $gift_card->id ); ?>">
			<?php endif; ?>

			<label class="lpgc-field">
				<span><?php esc_html_e( 'Code', 'latepoint-plus' ); ?></span>
				<span class="lpgc-inline">
					<input type="text" name="gift_card[code]" class="lpgc-code-input" value="<?php echo esc_attr( $gift_card->code ); ?>" required maxlength="50" <?php echo $is_new ? '' : 'readonly'; ?>>
					<?php if ( $is_new ) : ?>
						<button type="button" class="latepoint-btn latepoint-btn-outline lpgc-new-code" title="<?php esc_attr_e( 'New random code', 'latepoint-plus' ); ?>" aria-label="<?php esc_attr_e( 'New random code', 'latepoint-plus' ); ?>"><i class="latepoint-icon latepoint-icon-refresh-cw"></i></button>
					<?php else : ?>
						<button type="button" class="latepoint-btn latepoint-btn-outline" data-lpgc-copy="<?php echo esc_attr( $gift_card->code ); ?>"><?php esc_html_e( 'Copy', 'latepoint-plus' ); ?></button>
					<?php endif; ?>
				</span>
			</label>

			<label class="lpgc-field">
				<span><?php esc_html_e( 'Name (only you see this)', 'latepoint-plus' ); ?></span>
				<input type="text" name="gift_card[name]" maxlength="110" value="<?php echo esc_attr( $gift_card->name ); ?>">
			</label>

			<div class="lpgc-columns">
				<label class="lpgc-field">
					<span><?php echo esc_html( __( 'Value', 'latepoint-plus' ) . $suffix ); ?></span>
					<input type="number" name="gift_card[initial_balance]" step="0.01" min="0.01" inputmode="decimal" required value="<?php echo esc_attr( $money( $gift_card->initial_balance ) ); ?>" <?php echo $is_new ? '' : 'readonly'; ?>>
				</label>
				<?php if ( ! $is_new ) : ?>
					<label class="lpgc-field">
						<span><?php echo esc_html( __( 'Balance left', 'latepoint-plus' ) . $suffix ); ?></span>
						<input type="number" name="gift_card[current_balance]" step="0.01" min="0" inputmode="decimal" required value="<?php echo esc_attr( $money( $gift_card->current_balance ) ); ?>">
					</label>
				<?php endif; ?>
			</div>

			<div class="lpgc-columns">
				<label class="lpgc-field">
					<span><?php esc_html_e( 'Status', 'latepoint-plus' ); ?></span>
					<select name="gift_card[status]">
						<?php foreach ( OsGiftCardModel::get_statuses() as $key => $label ) : ?>
							<option value="<?php echo esc_attr( $key ); ?>" <?php selected( $gift_card->status, $key ); ?>><?php echo esc_html( $label ); ?></option>
						<?php endforeach; ?>
					</select>
				</label>
				<label class="lpgc-field">
					<span><?php esc_html_e( 'Expires (optional)', 'latepoint-plus' ); ?></span>
					<input type="date" name="gift_card[expires_at]" value="<?php echo esc_attr( $expires ); ?>">
				</label>
			</div>

			<label class="lpgc-field">
				<span><?php esc_html_e( 'Only for this customer (optional)', 'latepoint-plus' ); ?></span>
				<select name="gift_card[customer_id]">
					<option value=""><?php esc_html_e( 'Anyone with the code', 'latepoint-plus' ); ?></option>
					<?php foreach ( $customers as $customer ) : ?>
						<option value="<?php echo esc_attr( $customer->id ); ?>" <?php selected( (int) $gift_card->customer_id, (int) $customer->id ); ?>><?php echo esc_html( $customer->full_name . ' (' . $customer->email . ')' ); ?></option>
					<?php endforeach; ?>
				</select>
			</label>

			<label class="lpgc-field">
				<span><?php esc_html_e( 'Notes', 'latepoint-plus' ); ?></span>
				<textarea name="gift_card[notes]" rows="3"><?php echo esc_textarea( $gift_card->notes ); ?></textarea>
			</label>
		</div>
		<div class="os-form-buttons os-quick-form-buttons lpgc-buttons">
			<button type="submit" class="latepoint-btn"><?php $is_new ? esc_html_e( 'Create gift card', 'latepoint-plus' ) : esc_html_e( 'Save changes', 'latepoint-plus' ); ?></button>
		</div>
	</form>
</div>
