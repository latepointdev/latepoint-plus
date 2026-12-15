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
		<div class="latepoint-fix-records-warning">
			<i class="latepoint-icon latepoint-icon-info"></i>
			<div><?php esc_html_e( 'Buyers cannot pay yet: turn on an online payment processor under Settings → Payments. Until then the links show "not available".', 'latepoint-plus' ); ?></div>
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
						<span class="os-column-status <?php echo 'active' === $offer->status ? 'os-column-status-active' : 'os-column-status-disabled'; ?>"><?php 'active' === $offer->status ? esc_html_e( 'On sale', 'latepoint-plus' ) : esc_html_e( 'Off', 'latepoint-plus' ); ?></span>
					</div>
					<div class="lpgc-offer-meta">
						<?php
						if ( $offer->is_custom() ) {
							/* translators: 1: smallest amount, 2: largest amount */
							echo esc_html( sprintf( __( 'Buyer chooses: %1$s to %2$s', 'latepoint-plus' ), OsMoneyHelper::format_price( $offer->get_min_amount(), true, true ), OsMoneyHelper::format_price( $offer->get_max_amount(), true, true ) ) );
							if ( floatval( $offer->bonus_percent ) > 0 ) {
								/* translators: %s: bonus percent */
								echo esc_html( ' · ' . sprintf( __( '%s%% bonus', 'latepoint-plus' ), rtrim( rtrim( number_format( floatval( $offer->bonus_percent ), 2, '.', '' ), '0' ), '.' ) ) );
							}
						} else {
							/* translators: 1: price, 2: credit value */
							echo esc_html( sprintf( __( '%1$s buys %2$s of credit', 'latepoint-plus' ), OsMoneyHelper::format_price( $offer->price, true, false ), OsMoneyHelper::format_price( $offer->value, true, false ) ) );
						}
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
		<div class="no-results-w highlighted">
			<div class="icon-w"><i class="latepoint-icon latepoint-icon-external-link"></i></div>
			<h2 class="no-results-heading"><?php esc_html_e( 'No gift cards on sale yet', 'latepoint-plus' ); ?></h2>
			<div class="no-results-sub"><?php esc_html_e( 'Start with three ready-made amounts, or create your own. You can edit them any time.', 'latepoint-plus' ); ?></div>
			<a href="#" class="latepoint-btn"
				data-os-action="<?php echo esc_attr( OsRouterHelper::build_route_name( 'gift_card_offers', 'create_starters' ) ); ?>"
				data-os-params="<?php echo esc_attr( http_build_query( array( '_wpnonce' => wp_create_nonce( 'lpgc_starters' ) ) ) ); ?>"
				data-os-success-action="reload">
				<span>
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
				</span><i class="latepoint-icon latepoint-icon-arrow-right"></i>
			</a>
		</div>
	<?php endif; ?>

	<?php if ( $sales ) : ?>
		<div class="table-with-pagination-w has-scrollable-table lpgc-sales">
			<div class="os-pagination-w with-actions">
				<div class="table-heading-w"><h2 class="table-heading"><?php esc_html_e( 'Recent sales', 'latepoint-plus' ); ?></h2></div>
			</div>
			<div class="os-scrollable-table-w">
				<div class="os-table-w os-table-compact">
					<table class="os-table os-scrollable-table">
						<thead>
							<tr>
								<th><?php esc_html_e( 'Buyer', 'latepoint-plus' ); ?></th>
								<th><?php esc_html_e( 'Gift card', 'latepoint-plus' ); ?></th>
								<th><?php esc_html_e( 'Paid', 'latepoint-plus' ); ?></th>
								<th><?php esc_html_e( 'Code', 'latepoint-plus' ); ?></th>
								<th><?php esc_html_e( 'Date', 'latepoint-plus' ); ?></th>
							</tr>
						</thead>
						<tbody>
							<?php foreach ( $sales as $sale ) : ?>
								<?php $card = $sale->gift_card_id ? new OsGiftCardModel( $sale->gift_card_id ) : null; ?>
								<tr>
									<td><?php echo esc_html( $sale->buyer_name ); ?><br><small class="os-column-faded"><?php echo esc_html( $sale->buyer_email ); ?></small></td>
									<td><?php echo esc_html( $sale->offer_name ); ?></td>
									<td><?php echo esc_html( OsMoneyHelper::format_price( $sale->price, true, false ) ); ?></td>
									<td>
										<?php
										echo esc_html( $card && $card->id ? $card->code : '—' );
										if ( 'cancelled' === $sale->status ) {
											echo ' <span class="os-column-status os-column-status-disabled">' . esc_html__( 'Cancelled', 'latepoint-plus' ) . '</span>';
										}
										?>
									</td>
									<td><?php echo esc_html( date_i18n( get_option( 'date_format' ), strtotime( $sale->created_at ) ) ); ?></td>
								</tr>
							<?php endforeach; ?>
						</tbody>
					</table>
				</div>
			</div>
		</div>
	<?php endif; ?>
</div>
