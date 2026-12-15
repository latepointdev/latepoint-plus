<?php
/**
 * Put store credit on a customer's account (side panel).
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$symbol = trim( OsSettingsHelper::get_settings_value( 'currency_symbol_before', '' ) . OsSettingsHelper::get_settings_value( 'currency_symbol_after', '' ) );
$suffix = $symbol ? ' (' . $symbol . ')' : '';

$customers = new OsCustomerModel();
$customers = $customers->order_by( 'first_name asc, last_name asc' )->set_limit( 500 )->get_results_as_models();
?>
<div class="os-form-w">
	<form class="lpgc-form" data-lpgc-route="<?php echo esc_attr( OsRouterHelper::build_route_name( 'gift_cards', 'add_credit' ) ); ?>">
		<div class="os-form-header">
			<h2><?php esc_html_e( 'Add store credit', 'latepoint-plus' ); ?></h2>
			<a href="#" class="latepoint-side-panel-close latepoint-side-panel-close-trigger"><i class="latepoint-icon latepoint-icon-x"></i></a>
		</div>
		<div class="os-form-content lpgc-fields">
			<?php
			wp_nonce_field( 'lpgc_save_card', '_wpnonce', false );
			$customer_options = array( '' => __( 'Choose a customer', 'latepoint-plus' ) );
			foreach ( $customers as $customer ) {
				$customer_options[ $customer->id ] = $customer->full_name . ' (' . $customer->email . ')';
			}
			echo OsFormHelper::select_field( 'customer_id', __( 'Customer', 'latepoint-plus' ), $customer_options, '', array( 'theme' => 'simple', 'class' => 'required' ) );
			echo OsFormHelper::text_field( 'amount', __( 'Amount', 'latepoint-plus' ) . $suffix, '', array( 'type' => 'number', 'step' => '0.01', 'min' => '0.01', 'inputmode' => 'decimal', 'class' => 'required', 'theme' => 'simple' ) );
			echo OsFormHelper::text_field( 'note', __( 'Note (shown in the history)', 'latepoint-plus' ), '', array( 'maxlength' => 200, 'theme' => 'simple' ) );
			?>
			<p class="lpgc-hint"><?php esc_html_e( 'Store credit never expires. The customer can use it at checkout once signed in.', 'latepoint-plus' ); ?></p>
		</div>
		<div class="os-form-buttons os-quick-form-buttons lpgc-buttons">
			<button type="submit" class="latepoint-btn latepoint-btn-block latepoint-btn-lg"><?php esc_html_e( 'Add credit', 'latepoint-plus' ); ?></button>
		</div>
	</form>
</div>
