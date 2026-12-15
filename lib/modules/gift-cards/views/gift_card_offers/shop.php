<?php
/**
 * [latepoint_gift_cards]
 *
 * @var OsGiftCardOfferModel[] $offers
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<?php if ( ! $offers ) : ?>
	<p class="lpgc-shop-empty"><?php esc_html_e( 'Gift cards are not on sale right now.', 'latepoint-plus' ); ?></p>
<?php else : ?>
	<ul class="lpgc-shop">
		<?php foreach ( $offers as $offer ) : ?>
			<li class="lpgc-shop-item">
				<a class="lpgc-shop-link" href="<?php echo esc_url( $offer->get_url() ); ?>">
					<span class="lpgc-tile">
						<span class="lpgc-tile-top"><?php bloginfo( 'name' ); ?></span>
						<span class="lpgc-tile-value">
							<?php
							echo $offer->is_custom()
								/* translators: %s: smallest amount */
								? esc_html( sprintf( __( 'From %s', 'latepoint-plus' ), OsMoneyHelper::format_price( $offer->get_min_amount(), true, true ) ) )
								: esc_html( OsMoneyHelper::format_price( $offer->value, true, true ) );
							?>
						</span>
						<span class="lpgc-tile-label"><?php echo esc_html( $offer->get_service_ids() ? __( 'Package', 'latepoint-plus' ) : __( 'Gift card', 'latepoint-plus' ) ); ?></span>
					</span>
					<span class="lpgc-shop-name"><?php echo esc_html( $offer->name ); ?></span>
					<span class="lpgc-shop-meta">
						<?php
						echo $offer->valid_days > 0
							/* translators: %d: days */
							? esc_html( sprintf( __( 'Digital code, valid for %d days', 'latepoint-plus' ), $offer->valid_days ) )
							: esc_html__( 'Digital code, no expiry', 'latepoint-plus' );
						?>
					</span>
					<?php if ( $offer->get_service_ids() ) : ?>
						<span class="lpgc-shop-meta">
							<?php
							/* translators: %s: names of services */
							echo esc_html( sprintf( __( 'For: %s', 'latepoint-plus' ), implode( ', ', $offer->get_service_names() ) ) );
							?>
						</span>
					<?php endif; ?>
					<span class="lpgc-shop-buy">
						<?php
						if ( $offer->is_custom() ) {
							esc_html_e( 'Choose your amount', 'latepoint-plus' );
						} else {
							/* translators: %s: price */
							echo esc_html( sprintf( __( 'Buy for %s', 'latepoint-plus' ), OsMoneyHelper::format_price( $offer->price, true, true ) ) );
						}
						?>
					</span>
				</a>
			</li>
		<?php endforeach; ?>
	</ul>
<?php endif; ?>
