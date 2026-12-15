<?php
/**
 * Public purchase page.
 *
 * @var OsGiftCardOfferModel|null $offer
 * @var array                     $data
 * @var string                    $error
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
	<title><?php echo esc_html( ( $offer ? $offer->name : __( 'Gift card', 'latepoint-plus' ) ) . ' - ' . get_bloginfo( 'name' ) ); ?></title>
	<link rel="stylesheet" href="<?php echo esc_url( LATEPOINT_PLUS_PLUGIN_URL . 'public/gift-cards/css/gift-cards-buy.css?v=' . LATEPOINT_PLUS_VERSION ); // phpcs:ignore WordPress.WP.EnqueuedResources ?>">
</head>
<body>
<main class="lpgc-buy">
	<p class="lpgc-site"><?php bloginfo( 'name' ); ?></p>
	<?php if ( ! $offer ) : ?>
		<h1><?php esc_html_e( 'Gift card', 'latepoint-plus' ); ?></h1>
		<p class="lpgc-error"><?php echo esc_html( $error ); ?></p>
	<?php else : ?>
		<h1><?php echo esc_html( $offer->name ); ?></h1>
		<p class="lpgc-price">
			<strong><?php echo esc_html( OsMoneyHelper::format_price( $offer->price, true, false ) ); ?></strong>
			<span>
				<?php
				/* translators: %s: credit amount */
				echo esc_html( sprintf( __( '%s of booking credit', 'latepoint-plus' ), OsMoneyHelper::format_price( $offer->value, true, false ) ) );
				if ( $offer->valid_days > 0 ) {
					/* translators: %d: number of days */
					echo esc_html( ', ' . sprintf( __( 'valid for %d days', 'latepoint-plus' ), $offer->valid_days ) );
				}
				?>
			</span>
		</p>
		<?php if ( $error ) : ?>
			<p class="lpgc-error" role="alert"><?php echo esc_html( $error ); ?></p>
		<?php endif; ?>
		<form method="post">
			<?php wp_nonce_field( 'lpgc_buy_' . $offer->id ); ?>
			<input type="text" name="website" value="" class="lpgc-hp" tabindex="-1" autocomplete="off" aria-hidden="true">
			<div class="lpgc-two">
				<label><?php esc_html_e( 'First name', 'latepoint-plus' ); ?>
					<input type="text" name="first_name" required maxlength="100" autocomplete="given-name" value="<?php echo esc_attr( $data['first_name'] ); ?>"></label>
				<label><?php esc_html_e( 'Last name', 'latepoint-plus' ); ?>
					<input type="text" name="last_name" required maxlength="100" autocomplete="family-name" value="<?php echo esc_attr( $data['last_name'] ); ?>"></label>
			</div>
			<label><?php esc_html_e( 'Your email', 'latepoint-plus' ); ?>
				<input type="email" name="buyer_email" required maxlength="100" autocomplete="email" value="<?php echo esc_attr( $data['buyer_email'] ); ?>"></label>
			<fieldset>
				<legend><?php esc_html_e( 'Sending it to someone? (optional)', 'latepoint-plus' ); ?></legend>
				<label><?php esc_html_e( 'Their name', 'latepoint-plus' ); ?>
					<input type="text" name="recipient_name" maxlength="100" value="<?php echo esc_attr( $data['recipient_name'] ); ?>"></label>
				<label><?php esc_html_e( 'Their email', 'latepoint-plus' ); ?>
					<input type="email" name="recipient_email" maxlength="100" value="<?php echo esc_attr( $data['recipient_email'] ); ?>"></label>
				<label><?php esc_html_e( 'Message', 'latepoint-plus' ); ?>
					<textarea name="message" rows="3" maxlength="500"><?php echo esc_textarea( $data['message'] ); ?></textarea></label>
			</fieldset>
			<button type="submit"><?php esc_html_e( 'Continue to payment', 'latepoint-plus' ); ?></button>
			<p class="lpgc-note"><?php esc_html_e( 'The gift card code is emailed as soon as payment is complete.', 'latepoint-plus' ); ?></p>
		</form>
	<?php endif; ?>
</main>
</body>
</html>
