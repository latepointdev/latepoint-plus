<?php
/**
 * The gift card buy box. It is shown inside LatePoint's own "clean" page, the same one the
 * invoice and payment screens use, so the buyer never leaves the LatePoint look.
 *
 * @var OsGiftCardOfferModel|null $offer
 * @var array                     $data
 * @var string                    $error
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$lpgc_custom = $offer && $offer->is_custom();
?>
<div class="clean-layout-content-wrapper lpgc-buy-wrapper">
	<?php if ( ! $offer ) : ?>
		<div class="clean-layout-content-header"><h2><?php esc_html_e( 'Gift card', 'latepoint-plus' ); ?></h2></div>
		<div class="clean-layout-content-body">
			<div class="latepoint-message latepoint-message-error"><?php echo esc_html( $error ); ?></div>
		</div>
	<?php else : ?>
		<form method="post" class="lpgc-buy-form">
			<div class="clean-layout-content-header"><h2><?php echo esc_html( $offer->name ); ?></h2></div>
			<div class="clean-layout-content-body is-dotted">
				<?php if ( $error ) : ?>
					<div class="latepoint-message latepoint-message-error" role="alert"><?php echo esc_html( $error ); ?></div>
				<?php endif; ?>

				<div class="invoice-due-amount-wrapper lpgc-amount">
					<div class="invoice-due-amount-inner">
						<?php if ( $lpgc_custom ) : ?>
							<?php
							$presets = $offer->get_presets();
							if ( $presets ) :
								?>
								<div class="lp-options lpgc-presets" role="group" aria-label="<?php esc_attr_e( 'Quick amounts', 'latepoint-plus' ); ?>">
									<?php foreach ( $presets as $preset ) : ?>
										<button type="button" class="lp-option lpgc-preset" data-amount="<?php echo esc_attr( $preset ); ?>"><span class="lp-option-label"><?php echo esc_html( OsMoneyHelper::format_price( $preset, true, true ) ); ?></span></button>
									<?php endforeach; ?>
								</div>
							<?php endif; ?>
							<?php
							echo OsFormHelper::text_field(
								'amount',
								__( 'Amount', 'latepoint-plus' ),
								'' !== $data['amount'] ? $data['amount'] : '',
								array(
									'inputmode'    => 'decimal',
									'autocomplete' => 'off',
									'class'        => 'required lpgc-amount-input',
									'required'     => 'required',
									'placeholder'  => sprintf(
										/* translators: 1: smallest amount, 2: largest amount */
										__( '%1$s to %2$s', 'latepoint-plus' ),
										OsMoneyHelper::format_price( $offer->get_min_amount(), true, true ),
										OsMoneyHelper::format_price( $offer->get_max_amount(), true, true )
									),
								)
							);
							?>
							<div class="id-sub-info lpgc-credit-note" data-bonus="<?php echo esc_attr( floatval( $offer->bonus_percent ) ); ?>">
								<?php
								if ( floatval( $offer->bonus_percent ) > 0 ) {
									/* translators: %s: bonus percent */
									echo esc_html( sprintf( __( 'Includes a %s%% bonus on the credit.', 'latepoint-plus' ), rtrim( rtrim( number_format( floatval( $offer->bonus_percent ), 2, '.', '' ), '0' ), '.' ) ) );
								}
								if ( $offer->valid_days > 0 ) {
									/* translators: %d: number of days */
									echo ' ' . esc_html( sprintf( __( 'Valid for %d days.', 'latepoint-plus' ), $offer->valid_days ) );
								}
								?>
							</div>
						<?php else : ?>
							<div class="id-amount"><?php echo esc_html( OsMoneyHelper::format_price( $offer->price, true, false ) ); ?></div>
							<div class="id-sub-info">
								<?php
								/* translators: %s: credit amount */
								echo esc_html( sprintf( __( '%s of booking credit', 'latepoint-plus' ), OsMoneyHelper::format_price( $offer->value, true, false ) ) );
								if ( $offer->valid_days > 0 ) {
									/* translators: %d: number of days */
									echo esc_html( ', ' . sprintf( __( 'valid for %d days', 'latepoint-plus' ), $offer->valid_days ) );
								}
								?>
							</div>
						<?php endif; ?>
						<?php if ( $offer->get_service_ids() ) : ?>
							<div class="id-sub-info lpgc-package-note">
								<?php
								/* translators: %s: names of services */
								echo esc_html( sprintf( __( 'Can be used for: %s', 'latepoint-plus' ), implode( ', ', $offer->get_service_names() ) ) );
								?>
							</div>
						<?php endif; ?>
					</div>
				</div>

				<?php wp_nonce_field( 'lpgc_buy_' . $offer->id ); ?>
				<input type="text" name="website" value="" class="lpgc-hp" tabindex="-1" autocomplete="off" aria-hidden="true">

				<div class="os-row">
					<?php
					echo OsFormHelper::text_field( 'first_name', __( 'First name', 'latepoint-plus' ), $data['first_name'], array( 'maxlength' => 100, 'autocomplete' => 'given-name', 'class' => 'required', 'required' => 'required' ), array( 'class' => 'os-col-6' ) );
					echo OsFormHelper::text_field( 'last_name', __( 'Last name', 'latepoint-plus' ), $data['last_name'], array( 'maxlength' => 100, 'autocomplete' => 'family-name', 'class' => 'required', 'required' => 'required' ), array( 'class' => 'os-col-6' ) );
					echo OsFormHelper::text_field( 'buyer_email', __( 'Your email', 'latepoint-plus' ), $data['buyer_email'], array( 'type' => 'email', 'maxlength' => 100, 'autocomplete' => 'email', 'class' => 'required', 'required' => 'required' ), array( 'class' => 'os-col-12' ) );
					?>
				</div>

				<div class="os-form-sub-header lpgc-recipient-heading"><h3><?php esc_html_e( 'Sending it to someone? (optional)', 'latepoint-plus' ); ?></h3></div>
				<div class="os-row">
					<?php
					echo OsFormHelper::text_field( 'recipient_name', __( 'Their name', 'latepoint-plus' ), $data['recipient_name'], array( 'maxlength' => 100 ), array( 'class' => 'os-col-6' ) );
					echo OsFormHelper::text_field( 'recipient_email', __( 'Their email', 'latepoint-plus' ), $data['recipient_email'], array( 'type' => 'email', 'maxlength' => 100 ), array( 'class' => 'os-col-6' ) );
					echo OsFormHelper::text_field(
						'deliver_on',
						__( 'Send on (optional)', 'latepoint-plus' ),
						$data['deliver_on'],
						array(
							'type' => 'date',
							'min'  => wp_date( 'Y-m-d' ),
							'max'  => wp_date( 'Y-m-d', time() + 366 * DAY_IN_SECONDS ),
						),
						array( 'class' => 'os-col-12' )
					);
					echo OsFormHelper::textarea_field( 'message', __( 'Message', 'latepoint-plus' ), $data['message'], array( 'rows' => 3, 'maxlength' => 500 ), array( 'class' => 'os-col-12' ) );
					?>
				</div>
			</div>
			<div class="clean-layout-content-footer">
				<button type="submit" class="latepoint-btn latepoint-btn-primary latepoint-btn-block">
					<span><?php esc_html_e( 'Continue to payment', 'latepoint-plus' ); ?></span>
					<i class="latepoint-icon latepoint-icon-arrow-right1"></i>
				</button>
			</div>
			<p class="lpgc-note"><?php esc_html_e( 'The gift card code is emailed as soon as payment is complete.', 'latepoint-plus' ); ?></p>
		</form>
		<?php if ( $lpgc_custom ) : ?>
			<script>
				document.addEventListener('click', function (e) {
					var button = e.target.closest ? e.target.closest('.lpgc-preset') : null;
					if (!button) { return; }
					var input = document.querySelector('.lpgc-amount-input');
					if (!input) { return; }
					input.value = button.getAttribute('data-amount');
					input.closest('.os-form-group').classList.add('has-value');
					[].forEach.call(document.querySelectorAll('.lpgc-preset'), function (b) { b.classList.toggle('selected', b === button); });
				});
			</script>
		<?php endif; ?>
	<?php endif; ?>
</div>
