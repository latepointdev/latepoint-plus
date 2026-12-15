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
			<?php
			wp_nonce_field( 'lpgc_save_card', '_wpnonce', false );
			if ( ! $is_new ) {
				echo OsFormHelper::hidden_field( 'gift_card[id]', $gift_card->id );
			}

			$customer_options = array( '' => __( 'Anyone with the code', 'latepoint-plus' ) );
			foreach ( $customers as $customer ) {
				$customer_options[ $customer->id ] = $customer->full_name . ' (' . $customer->email . ')';
			}
			?>

			<div class="lpgc-inline lpgc-code-row">
				<?php
				echo OsFormHelper::text_field(
					'gift_card[code]',
					__( 'Code', 'latepoint-plus' ),
					$gift_card->code,
					array_merge( array( 'maxlength' => 50, 'class' => 'lpgc-code-input required', 'theme' => 'simple' ), $is_new ? array() : array( 'readonly' => 'readonly' ) ),
					array( 'class' => 'lpgc-grow' )
				);
				?>
				<?php if ( $is_new ) : ?>
					<button type="button" class="latepoint-btn latepoint-btn-outline lpgc-new-code" title="<?php esc_attr_e( 'New random code', 'latepoint-plus' ); ?>" aria-label="<?php esc_attr_e( 'New random code', 'latepoint-plus' ); ?>"><i class="latepoint-icon latepoint-icon-refresh-cw"></i></button>
				<?php else : ?>
					<button type="button" class="latepoint-btn latepoint-btn-outline" data-lpgc-copy="<?php echo esc_attr( $gift_card->code ); ?>"><?php esc_html_e( 'Copy', 'latepoint-plus' ); ?></button>
				<?php endif; ?>
			</div>

			<?php echo OsFormHelper::text_field( 'gift_card[name]', __( 'Name (only you see this)', 'latepoint-plus' ), $gift_card->name, array( 'maxlength' => 110, 'theme' => 'simple' ) ); ?>

			<div class="os-row">
				<?php
				echo OsFormHelper::text_field(
					'gift_card[initial_balance]',
					__( 'Value', 'latepoint-plus' ) . $suffix,
					$money( $gift_card->initial_balance ),
					array_merge( array( 'type' => 'number', 'step' => '0.01', 'min' => '0.01', 'inputmode' => 'decimal', 'class' => 'required', 'theme' => 'simple' ), $is_new ? array() : array( 'readonly' => 'readonly' ) ),
					array( 'class' => $is_new ? 'os-col-12' : 'os-col-6' )
				);
				if ( ! $is_new ) {
					echo OsFormHelper::text_field( 'gift_card[current_balance]', __( 'Balance left', 'latepoint-plus' ) . $suffix, $money( $gift_card->current_balance ), array( 'type' => 'number', 'step' => '0.01', 'min' => '0', 'inputmode' => 'decimal', 'class' => 'required', 'theme' => 'simple' ), array( 'class' => 'os-col-6' ) );
				}
				?>
			</div>

			<div class="os-row">
				<?php
				echo OsFormHelper::select_field( 'gift_card[status]', __( 'Status', 'latepoint-plus' ), OsGiftCardModel::get_statuses(), $gift_card->status, array( 'theme' => 'simple' ), array( 'class' => 'os-col-6' ) );
				echo OsFormHelper::text_field( 'gift_card[expires_at]', __( 'Expires (optional)', 'latepoint-plus' ), $expires, array( 'type' => 'date', 'theme' => 'simple' ), array( 'class' => 'os-col-6' ) );
				?>
			</div>

			<?php
			if ( ! $gift_card->is_credit() ) {
				echo OsFormHelper::multi_select_field(
					'gift_card[service_ids]',
					__( 'Only valid for these services (empty = any service)', 'latepoint-plus' ),
					OsGiftCardsHelper::service_options(),
					$gift_card->get_service_ids()
				);
			}
			echo OsFormHelper::select_field( 'gift_card[customer_id]', __( 'Only for this customer (optional)', 'latepoint-plus' ), $customer_options, (string) (int) $gift_card->customer_id ? (int) $gift_card->customer_id : '', array( 'theme' => 'simple' ) );
			echo OsFormHelper::textarea_field( 'gift_card[notes]', __( 'Notes', 'latepoint-plus' ), $gift_card->notes, array( 'rows' => 3, 'theme' => 'simple' ) );
			?>

			<?php if ( $is_new ) : ?>
				<div class="os-form-sub-header lpgc-sub-header"><h3><?php esc_html_e( 'Email this card (optional)', 'latepoint-plus' ); ?></h3></div>
				<?php
				echo OsFormHelper::text_field( 'gift_card[email_to]', __( 'Email to', 'latepoint-plus' ), '', array( 'type' => 'email', 'maxlength' => 100, 'theme' => 'simple' ) );
				echo OsFormHelper::textarea_field( 'gift_card[email_message]', __( 'Message', 'latepoint-plus' ), '', array( 'rows' => 2, 'maxlength' => 500, 'theme' => 'simple' ) );
				?>
			<?php elseif ( ! $gift_card->is_credit() ) : ?>
				<div class="os-form-sub-header lpgc-sub-header"><h3><?php esc_html_e( 'Send this card by email', 'latepoint-plus' ); ?></h3></div>
				<?php
				$sale    = new OsGiftCardPurchaseModel();
				$sale    = $sale->where( array( 'gift_card_id' => $gift_card->id ) )->set_limit( 1 )->get_results_as_models();
				$suggest = '';
				if ( $sale && $sale->id ) {
					$suggest = is_email( $sale->recipient_email ) ? $sale->recipient_email : $sale->buyer_email;
				}
				?>
				<div class="lpgc-inline lpgc-code-row">
					<?php echo OsFormHelper::text_field( 'lpgc_resend_to', __( 'Email to', 'latepoint-plus' ), $suggest, array( 'type' => 'email', 'maxlength' => 100, 'class' => 'lpgc-resend-to', 'theme' => 'simple' ), array( 'class' => 'lpgc-grow' ) ); ?>
					<button type="button" class="latepoint-btn latepoint-btn-outline lpgc-resend" data-lpgc-route="<?php echo esc_attr( OsRouterHelper::build_route_name( 'gift_cards', 'resend' ) ); ?>" data-lpgc-id="<?php echo esc_attr( $gift_card->id ); ?>"><?php esc_html_e( 'Send', 'latepoint-plus' ); ?></button>
				</div>
			<?php endif; ?>
		</div>
		<div class="os-form-buttons os-quick-form-buttons lpgc-buttons">
			<button type="submit" class="latepoint-btn latepoint-btn-block latepoint-btn-lg"><?php $is_new ? esc_html_e( 'Create gift card', 'latepoint-plus' ) : esc_html_e( 'Save changes', 'latepoint-plus' ); ?></button>
		</div>
	</form>
</div>
