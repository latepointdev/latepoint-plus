<?php
/**
 * Sales links.
 *
 * @var OsGiftCardOfferModel[]    $offers
 * @var OsGiftCardPurchaseModel[] $sales
 * @var bool                      $can_sell
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<div class="lpgc-admin">
	<?php if ( ! $can_sell ) : ?>
		<div class="lpgc-notice">
			<?php esc_html_e( 'Buyers cannot pay yet: turn on an online payment processor under Settings → Payments. Until then the links show "not available".', 'latepoint-plus' ); ?>
		</div>
	<?php endif; ?>

	<div class="lpgc-shop-box">
		<div>
			<strong><?php esc_html_e( 'Gift card shop', 'latepoint-plus' ); ?></strong>
			<p><?php esc_html_e( 'Paste this shortcode into any page to show the cards below for customers to buy.', 'latepoint-plus' ); ?></p>
		</div>
		<div class="lpgc-inline">
			<input type="text" readonly value="[latepoint_gift_cards]" aria-label="<?php esc_attr_e( 'Shortcode', 'latepoint-plus' ); ?>">
			<button type="button" class="latepoint-btn latepoint-btn-outline latepoint-btn-sm" data-lpgc-copy="[latepoint_gift_cards]"><?php esc_html_e( 'Copy', 'latepoint-plus' ); ?></button>
		</div>
	</div>

	<div class="lpgc-toolbar">
		<p class="lpgc-help"><?php esc_html_e( 'Share a link. Each paid purchase creates a new gift card code and emails it to the buyer.', 'latepoint-plus' ); ?></p>
		<div class="lpgc-actions">
			<a href="#" class="latepoint-btn latepoint-btn-sm" data-os-action="<?php echo esc_attr( OsRouterHelper::build_route_name( 'gift_card_offers', 'new_form' ) ); ?>" data-os-output-target="side-panel">
				<i class="latepoint-icon latepoint-icon-plus"></i><span><?php esc_html_e( 'New sales link', 'latepoint-plus' ); ?></span>
			</a>
		</div>
	</div>

	<?php if ( $offers ) : ?>
		<div class="lpgc-offers">
			<?php foreach ( $offers as $offer ) : ?>
				<div class="lpgc-offer">
					<div class="lpgc-offer-head">
						<strong><?php echo esc_html( $offer->name ); ?></strong>
						<span class="lpgc-pill lpgc-pill-<?php echo esc_attr( $offer->status ); ?>"><?php 'active' === $offer->status ? esc_html_e( 'On sale', 'latepoint-plus' ) : esc_html_e( 'Off', 'latepoint-plus' ); ?></span>
					</div>
					<div class="lpgc-offer-meta">
						<?php
						/* translators: 1: price, 2: credit value */
						echo esc_html( sprintf( __( '%1$s buys %2$s of credit', 'latepoint-plus' ), OsMoneyHelper::format_price( $offer->price, true, false ), OsMoneyHelper::format_price( $offer->value, true, false ) ) );
						if ( $offer->valid_days > 0 ) {
							/* translators: %d: days */
							echo esc_html( ' · ' . sprintf( __( '%d days', 'latepoint-plus' ), $offer->valid_days ) );
						}
						?>
					</div>
					<div class="lpgc-inline">
						<input type="text" readonly value="<?php echo esc_url( $offer->get_url() ); ?>" aria-label="<?php esc_attr_e( 'Sales link', 'latepoint-plus' ); ?>">
						<button type="button" class="latepoint-btn latepoint-btn-outline latepoint-btn-sm" data-lpgc-copy="<?php echo esc_url( $offer->get_url() ); ?>"><?php esc_html_e( 'Copy link', 'latepoint-plus' ); ?></button>
					</div>
					<div class="lpgc-offer-actions">
						<a href="#" data-os-action="<?php echo esc_attr( OsRouterHelper::build_route_name( 'gift_card_offers', 'edit_form' ) ); ?>" data-os-params="<?php echo esc_attr( http_build_query( array( 'id' => $offer->id ) ) ); ?>" data-os-output-target="side-panel"><?php esc_html_e( 'Edit', 'latepoint-plus' ); ?></a>
						<a href="#" class="lpgc-danger"
							data-os-action="<?php echo esc_attr( OsRouterHelper::build_route_name( 'gift_card_offers', 'destroy' ) ); ?>"
							data-os-params="<?php echo esc_attr( http_build_query( array( 'id' => $offer->id, '_wpnonce' => wp_create_nonce( 'lpgc_delete_offer_' . $offer->id ) ) ) ); ?>"
							data-os-prompt="<?php esc_attr_e( 'Delete this sales link? Cards already sold keep working.', 'latepoint-plus' ); ?>"
							data-os-success-action="reload"><?php esc_html_e( 'Delete', 'latepoint-plus' ); ?></a>
					</div>
				</div>
			<?php endforeach; ?>
		</div>
	<?php else : ?>
		<div class="lpgc-empty">
			<i class="latepoint-icon latepoint-icon-external-link"></i>
			<h3><?php esc_html_e( 'No gift cards on sale yet', 'latepoint-plus' ); ?></h3>
			<p><?php esc_html_e( 'Start with three ready-made amounts, or create your own. You can edit them any time.', 'latepoint-plus' ); ?></p>
			<p class="lpgc-empty-action">
				<a href="#" class="latepoint-btn latepoint-btn-sm"
					data-os-action="<?php echo esc_attr( OsRouterHelper::build_route_name( 'gift_card_offers', 'create_starters' ) ); ?>"
					data-os-params="<?php echo esc_attr( http_build_query( array( '_wpnonce' => wp_create_nonce( 'lpgc_starters' ) ) ) ); ?>"
					data-os-success-action="reload">
					<?php
					echo esc_html(
						sprintf(
							/* translators: 1, 2, 3: amounts */
							__( 'Add %1$s, %2$s and %3$s cards', 'latepoint-plus' ),
							OsMoneyHelper::format_price( 20, true, true ),
							OsMoneyHelper::format_price( 30, true, true ),
							OsMoneyHelper::format_price( 40, true, true )
						)
					);
					?>
				</a>
			</p>
		</div>
	<?php endif; ?>

	<?php if ( $sales ) : ?>
		<h3 class="lpgc-subheading"><?php esc_html_e( 'Recent sales', 'latepoint-plus' ); ?></h3>
		<div class="lpgc-table-wrap">
			<table class="lpgc-table">
				<thead>
					<tr>
						<th><?php esc_html_e( 'Buyer', 'latepoint-plus' ); ?></th>
						<th><?php esc_html_e( 'Gift card', 'latepoint-plus' ); ?></th>
						<th class="lpgc-num"><?php esc_html_e( 'Paid', 'latepoint-plus' ); ?></th>
						<th><?php esc_html_e( 'Code', 'latepoint-plus' ); ?></th>
						<th><?php esc_html_e( 'Date', 'latepoint-plus' ); ?></th>
					</tr>
				</thead>
				<tbody>
					<?php foreach ( $sales as $sale ) : ?>
						<?php $card = $sale->gift_card_id ? new OsGiftCardModel( $sale->gift_card_id ) : null; ?>
						<tr>
							<td class="lpgc-code-cell"><?php echo esc_html( $sale->buyer_name ); ?><br><small><?php echo esc_html( $sale->buyer_email ); ?></small></td>
							<td data-label="<?php esc_attr_e( 'Gift card', 'latepoint-plus' ); ?>"><?php echo esc_html( $sale->offer_name ); ?></td>
							<td class="lpgc-num" data-label="<?php esc_attr_e( 'Paid', 'latepoint-plus' ); ?>"><?php echo esc_html( OsMoneyHelper::format_price( $sale->price, true, false ) ); ?></td>
							<td data-label="<?php esc_attr_e( 'Code', 'latepoint-plus' ); ?>">
								<?php
								echo esc_html( $card && $card->id ? $card->code : '—' );
								if ( 'cancelled' === $sale->status ) {
									echo ' <span class="lpgc-pill lpgc-pill-inactive">' . esc_html__( 'Cancelled', 'latepoint-plus' ) . '</span>';
								}
								?>
							</td>
							<td data-label="<?php esc_attr_e( 'Date', 'latepoint-plus' ); ?>"><?php echo esc_html( date_i18n( get_option( 'date_format' ), strtotime( $sale->created_at ) ) ); ?></td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
		</div>
	<?php endif; ?>
</div>
