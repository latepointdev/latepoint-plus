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
			<?php
			wp_nonce_field( 'lpgc_save_offer', '_wpnonce', false );
			echo OsFormHelper::hidden_field( 'offer[id]', $offer->id );
			echo OsFormHelper::text_field( 'offer[name]', __( 'Name buyers see', 'latepoint-plus' ), $offer->name, array( 'maxlength' => 110, 'class' => 'required', 'theme' => 'simple' ) );
			echo OsFormHelper::toggler_field(
				'offer[custom_amount]',
				__( 'Let buyers choose the amount', 'latepoint-plus' ),
				$offer->is_custom(),
				'lpgcCustomAmount',
				false,
				array( 'sub_label' => __( 'Buyers type their own amount, or pick a quick amount, instead of paying a fixed price.', 'latepoint-plus' ) )
			);
			?>
			<div class="lpgc-fixed-fields" <?php echo $offer->is_custom() ? 'style="display:none"' : ''; ?>>
				<div class="os-row">
					<?php
					echo OsFormHelper::money_field( 'offer[price]', __( 'Price', 'latepoint-plus' ), $offer->is_new_record() ? '' : $offer->price, array( 'theme' => 'simple' ), array( 'class' => 'os-col-6' ) );
					echo OsFormHelper::money_field( 'offer[value]', __( 'Credit on the card', 'latepoint-plus' ), $offer->is_new_record() ? '' : $offer->value, array( 'theme' => 'simple' ), array( 'class' => 'os-col-6' ) );
					?>
				</div>
			</div>
			<div class="lpgc-custom-fields" id="lpgcCustomAmount" <?php echo $offer->is_custom() ? '' : 'style="display:none"'; ?>>
				<div class="os-row">
					<?php
					echo OsFormHelper::money_field( 'offer[min_amount]', __( 'Smallest amount', 'latepoint-plus' ), floatval( $offer->min_amount ) > 0 ? $offer->min_amount : '', array( 'theme' => 'simple' ), array( 'class' => 'os-col-6' ) );
					echo OsFormHelper::money_field( 'offer[max_amount]', __( 'Largest amount (empty = no limit)', 'latepoint-plus' ), floatval( $offer->max_amount ) > 0 ? $offer->max_amount : '', array( 'theme' => 'simple' ), array( 'class' => 'os-col-6' ) );
					?>
				</div>
				<?php
				echo OsFormHelper::text_field( 'offer[amount_presets]', __( 'Quick amounts, separated by commas', 'latepoint-plus' ), $offer->amount_presets, array( 'placeholder' => '25, 50, 100', 'theme' => 'simple' ) );
				echo OsFormHelper::text_field( 'offer[bonus_percent]', __( 'Bonus credit (%)', 'latepoint-plus' ), floatval( $offer->bonus_percent ) > 0 ? $offer->bonus_percent : '', array( 'placeholder' => '0', 'inputmode' => 'decimal', 'theme' => 'simple' ) );
				?>
				<p class="lpgc-hint"><?php esc_html_e( 'A 10% bonus turns a 50 payment into 55 of credit. Leave empty for no bonus.', 'latepoint-plus' ); ?></p>
			</div>
			<?php
			echo OsFormHelper::multi_select_field(
				'offer[service_ids]',
				__( 'Package: only valid for these services (empty = any service)', 'latepoint-plus' ),
				OsGiftCardsHelper::service_options(),
				$offer->get_service_ids()
			);
			?>
			<p class="lpgc-hint"><?php esc_html_e( 'A package is a card that can only pay for the services you pick, so buyers can spread the credit across them however they like. Sell it for less than the credit to make it a bundle deal.', 'latepoint-plus' ); ?></p>
			<div class="os-row">
				<?php
				echo OsFormHelper::text_field( 'offer[valid_days]', __( 'Valid for days (0 = no expiry)', 'latepoint-plus' ), (int) $offer->valid_days, array( 'inputmode' => 'numeric', 'theme' => 'simple' ), array( 'class' => 'os-col-6' ) );
				echo OsFormHelper::select_field(
					'offer[status]',
					__( 'Status', 'latepoint-plus' ),
					array(
						'active'   => __( 'On sale', 'latepoint-plus' ),
						'inactive' => __( 'Off', 'latepoint-plus' ),
					),
					$offer->status ? $offer->status : 'active',
					array( 'theme' => 'simple' ),
					array( 'class' => 'os-col-6' )
				);
				?>
			</div>
		</div>
		<div class="os-form-buttons os-quick-form-buttons lpgc-buttons">
			<button type="submit" class="latepoint-btn latepoint-btn-block latepoint-btn-lg"><?php esc_html_e( 'Save sales link', 'latepoint-plus' ); ?></button>
		</div>
	</form>
</div>
