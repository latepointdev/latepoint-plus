<?php
/**
 * Public purchase page. It uses LatePoint's own clean page layout (the one used for invoices
 * and payment screens) and only supplies the content.
 *
 * @var OsGiftCardOfferModel|null $offer
 * @var array                     $data
 * @var string                    $error
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$page_title = esc_html( ( $offer ? $offer->name : __( 'Gift card', 'latepoint-plus' ) ) . ' - ' . get_bloginfo( 'name' ) );
$view       = LATEPOINT_GIFT_CARDS_MODULE_PATH . 'views/gift_card_offers/buy_form.php';

// Without a LatePoint layout (should not happen), fall back to a bare page.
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
