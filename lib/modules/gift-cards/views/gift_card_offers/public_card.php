<?php
/**
 * Digital gift card page. It uses LatePoint's own clean page layout (the one used for invoices
 * and payment screens) and only supplies the content.
 *
 * @var OsGiftCardPurchaseModel|null $purchase
 * @var OsGiftCardModel|null         $card
 * @var string                       $pay_url
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

header( 'X-Robots-Tag: noindex, nofollow' );
header( 'Referrer-Policy: no-referrer' ); // The page address holds the card's secret link.

// Styles for the card itself, loaded by LatePoint's clean layout together with its own.
wp_register_style( 'latepoint-plus-gift-cards-buy-box', LATEPOINT_PLUS_PLUGIN_URL . 'public/gift-cards/css/gift-cards-buy-box.css', array(), LATEPOINT_PLUS_VERSION );
add_filter(
	'latepoint_clean_layout_css_files',
	function ( $files ) {
		$files[] = 'latepoint-plus-gift-cards-buy-box';
		return $files;
	}
);

$page_title = esc_html( __( 'Gift card', 'latepoint-plus' ) . ' - ' . get_bloginfo( 'name' ) );
$view       = LATEPOINT_GIFT_CARDS_MODULE_PATH . 'views/gift_card_offers/card_content.php';

$layout = defined( 'LATEPOINT_VIEWS_LAYOUTS_ABSPATH' ) ? LATEPOINT_VIEWS_LAYOUTS_ABSPATH . 'clean.php' : '';
if ( $layout && file_exists( $layout ) ) {
	include $layout; // Prints the page and ends the request.
}
?><!DOCTYPE html>
<html <?php language_attributes(); ?>>
<head>
	<meta charset="<?php bloginfo( 'charset' ); ?>">
	<meta name="viewport" content="width=device-width, initial-scale=1">
	<title><?php echo $page_title; // Already escaped. ?></title>
</head>
<body><?php include $view; ?></body>
</html>
