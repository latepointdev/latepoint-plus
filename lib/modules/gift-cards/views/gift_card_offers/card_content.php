<?php
/**
 * Digital gift card, shown inside LatePoint's own clean page.
 *
 * @var OsGiftCardPurchaseModel|null $purchase
 * @var OsGiftCardModel|null         $card
 * @var string                       $pay_url
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$lpgc_pending = ! $card && $purchase && 'pending' === $purchase->status;
if ( $card ) {
	$lpgc_heading = __( 'Your gift card', 'latepoint-plus' );
} elseif ( $lpgc_pending ) {
	$lpgc_heading = __( 'Waiting for payment', 'latepoint-plus' );
} else {
	$lpgc_heading = __( 'Gift card unavailable', 'latepoint-plus' );
}
?>
<div class="clean-layout-content-wrapper lpgc-buy-wrapper lpgc-card-wrapper">
	<div class="clean-layout-content-header"><h2><?php echo esc_html( $lpgc_heading ); ?></h2></div>
	<div class="clean-layout-content-body">
		<?php if ( $card ) : ?>
			<div class="lpgc-card">
				<span class="lpgc-card-site"><?php bloginfo( 'name' ); ?></span>
				<span class="lpgc-card-label"><?php esc_html_e( 'Gift card', 'latepoint-plus' ); ?></span>
				<strong class="lpgc-card-value"><?php echo esc_html( $card->get_formatted_initial_balance() ); ?></strong>
				<span class="lpgc-card-code" id="lpgc-card-code"><?php echo esc_html( $card->code ); ?></span>
				<span class="lpgc-card-expiry">
					<?php
					if ( $card->expires_at && '0000-00-00' !== $card->expires_at ) {
						/* translators: %s: date */
						echo esc_html( sprintf( __( 'Use by %s', 'latepoint-plus' ), date_i18n( get_option( 'date_format' ), strtotime( $card->expires_at ) ) ) );
					} else {
						esc_html_e( 'No expiry date', 'latepoint-plus' );
					}
					?>
				</span>
			</div>
			<?php if ( $purchase->recipient_name || $purchase->message ) : ?>
				<div class="lpgc-greeting">
					<?php if ( $purchase->recipient_name ) : ?>
						<p>
							<?php
							/* translators: 1: recipient, 2: buyer */
							echo esc_html( sprintf( __( 'For %1$s, from %2$s', 'latepoint-plus' ), $purchase->recipient_name, $purchase->buyer_name ) );
							?>
						</p>
					<?php endif; ?>
					<?php if ( $purchase->message ) : ?>
						<blockquote><?php echo nl2br( esc_html( $purchase->message ) ); ?></blockquote>
					<?php endif; ?>
				</div>
			<?php endif; ?>
			<?php if ( $card->is_restricted() ) : ?>
				<p class="lpgc-balance">
					<?php
					/* translators: %s: names of services */
					echo esc_html( sprintf( __( 'Valid for: %s', 'latepoint-plus' ), OsGiftCardsHelper::service_names_text( $card->get_service_ids() ) ) );
					?>
				</p>
			<?php endif; ?>
			<p class="lpgc-balance">
				<?php
				if ( LATEPOINT_GIFT_CARD_STATUS_INACTIVE === $card->status ) {
					esc_html_e( 'This card has been switched off.', 'latepoint-plus' );
				} else {
					/* translators: %s: balance */
					echo esc_html( sprintf( __( 'Balance left: %s', 'latepoint-plus' ), $card->get_formatted_balance() ) );
				}
				?>
			</p>
			<p class="lpgc-note"><?php esc_html_e( 'Enter the code at checkout when you book.', 'latepoint-plus' ); ?> <a href="<?php echo esc_url( home_url( '/' ) ); ?>"><?php esc_html_e( 'Book now', 'latepoint-plus' ); ?></a></p>
		<?php elseif ( $lpgc_pending ) : ?>
			<p><?php esc_html_e( 'Your gift card appears here as soon as payment is complete.', 'latepoint-plus' ); ?></p>
		<?php else : ?>
			<div class="latepoint-message latepoint-message-error"><?php esc_html_e( 'This link is not valid, or the purchase was cancelled. Please contact us.', 'latepoint-plus' ); ?></div>
		<?php endif; ?>
	</div>
	<?php if ( $card ) : ?>
		<div class="clean-layout-content-footer lpgc-card-actions">
			<button type="button" id="lpgc-copy" class="latepoint-btn latepoint-btn-primary latepoint-btn-block"><span><?php esc_html_e( 'Copy code', 'latepoint-plus' ); ?></span></button>
			<button type="button" id="lpgc-print" class="latepoint-btn latepoint-btn-outline latepoint-btn-block"><span><?php esc_html_e( 'Print', 'latepoint-plus' ); ?></span></button>
		</div>
	<?php elseif ( $lpgc_pending && $pay_url ) : ?>
		<div class="clean-layout-content-footer">
			<a class="latepoint-btn latepoint-btn-primary latepoint-btn-block" href="<?php echo esc_url( $pay_url ); ?>"><span><?php esc_html_e( 'Pay now', 'latepoint-plus' ); ?></span><i class="latepoint-icon latepoint-icon-arrow-right1"></i></a>
		</div>
	<?php endif; ?>
</div>
<?php if ( $card ) : ?>
<script>
document.getElementById('lpgc-print').addEventListener('click', function () { window.print(); });
document.getElementById('lpgc-copy').addEventListener('click', function () {
	var button = this, label = button.querySelector('span'), code = document.getElementById('lpgc-card-code');
	var done = function () { label.textContent = <?php echo wp_json_encode( __( 'Copied', 'latepoint-plus' ) ); ?>; };
	var select = function () {
		var range = document.createRange();
		range.selectNodeContents(code);
		window.getSelection().removeAllRanges();
		window.getSelection().addRange(range);
		if (document.execCommand('copy')) { done(); }
	};
	if (navigator.clipboard && window.isSecureContext) {
		navigator.clipboard.writeText(code.textContent).then(done, select);
	} else {
		select();
	}
});
</script>
<?php endif; ?>
