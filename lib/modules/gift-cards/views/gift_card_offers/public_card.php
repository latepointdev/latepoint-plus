<?php
/**
 * Digital gift card page.
 *
 * @var OsGiftCardPurchaseModel|null $purchase
 * @var OsGiftCardModel|null         $card
 * @var string                       $pay_url
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?><!DOCTYPE html>
<html <?php language_attributes(); ?>>
<head>
	<meta charset="<?php bloginfo( 'charset' ); ?>">
	<meta name="viewport" content="width=device-width, initial-scale=1">
	<meta name="robots" content="noindex, nofollow">
	<meta name="referrer" content="no-referrer">
	<title><?php echo esc_html( __( 'Gift card', 'latepoint-plus' ) . ' - ' . get_bloginfo( 'name' ) ); ?></title>
	<link rel="stylesheet" href="<?php echo esc_url( LATEPOINT_PLUS_PLUGIN_URL . 'public/gift-cards/css/gift-cards-buy.css?v=' . LATEPOINT_PLUS_VERSION ); // phpcs:ignore WordPress.WP.EnqueuedResources ?>">
</head>
<body>
<main class="lpgc-buy">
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
		<div class="lpgc-card-actions">
			<button type="button" id="lpgc-copy"><?php esc_html_e( 'Copy code', 'latepoint-plus' ); ?></button>
			<button type="button" class="lpgc-secondary" id="lpgc-print"><?php esc_html_e( 'Print', 'latepoint-plus' ); ?></button>
		</div>
		<p class="lpgc-note"><?php esc_html_e( 'Enter the code at checkout when you book.', 'latepoint-plus' ); ?> <a href="<?php echo esc_url( home_url( '/' ) ); ?>"><?php esc_html_e( 'Book now', 'latepoint-plus' ); ?></a></p>
		<script>
		document.getElementById('lpgc-print').addEventListener('click', function () { window.print(); });
		document.getElementById('lpgc-copy').addEventListener('click', function () {
			var button = this, code = document.getElementById('lpgc-card-code');
			var done = function () { button.textContent = <?php echo wp_json_encode( __( 'Copied', 'latepoint-plus' ) ); ?>; };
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
	<?php elseif ( $purchase && 'pending' === $purchase->status ) : ?>
		<p class="lpgc-site"><?php bloginfo( 'name' ); ?></p>
		<h1><?php esc_html_e( 'Waiting for payment', 'latepoint-plus' ); ?></h1>
		<p><?php esc_html_e( 'Your gift card appears here as soon as payment is complete.', 'latepoint-plus' ); ?></p>
		<?php if ( $pay_url ) : ?>
			<a class="lpgc-button" href="<?php echo esc_url( $pay_url ); ?>"><?php esc_html_e( 'Pay now', 'latepoint-plus' ); ?></a>
		<?php endif; ?>
	<?php else : ?>
		<p class="lpgc-site"><?php bloginfo( 'name' ); ?></p>
		<h1><?php esc_html_e( 'Gift card unavailable', 'latepoint-plus' ); ?></h1>
		<p><?php esc_html_e( 'This link is not valid, or the purchase was cancelled. Please contact us.', 'latepoint-plus' ); ?></p>
	<?php endif; ?>
</main>
</body>
</html>
