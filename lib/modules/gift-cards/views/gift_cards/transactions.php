<?php
/**
 * History of one gift card (side panel).
 *
 * @var OsGiftCardModel                $gift_card
 * @var OsGiftCardTransactionModel[]   $transactions
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<div class="os-form-w">
	<div class="os-form-header">
		<h2><?php echo esc_html( $gift_card->code ); ?></h2>
		<a href="#" class="latepoint-side-panel-close latepoint-side-panel-close-trigger"><i class="latepoint-icon latepoint-icon-x"></i></a>
	</div>
	<div class="os-form-content">
		<div class="lpgc-stats">
			<div class="lpgc-stat"><span><?php esc_html_e( 'Value', 'latepoint-plus' ); ?></span><strong><?php echo esc_html( $gift_card->get_formatted_initial_balance() ); ?></strong></div>
			<div class="lpgc-stat"><span><?php esc_html_e( 'Balance left', 'latepoint-plus' ); ?></span><strong><?php echo esc_html( $gift_card->get_formatted_balance() ); ?></strong></div>
		</div>
		<?php if ( $transactions ) : ?>
			<ul class="lpgc-history">
				<?php foreach ( $transactions as $transaction ) : ?>
					<?php $order = $transaction->get_order(); ?>
					<li>
						<div class="lpgc-history-top">
							<strong><?php echo esc_html( $transaction->get_nice_transaction_type() ); ?></strong>
							<strong><?php echo esc_html( $transaction->get_formatted_amount() ); ?></strong>
						</div>
						<div class="lpgc-history-meta">
							<span><?php echo esc_html( $transaction->get_formatted_date() ); ?></span>
							<span><?php echo esc_html( $transaction->get_formatted_balance_before() . ' → ' . $transaction->get_formatted_balance_after() ); ?></span>
						</div>
						<?php if ( $transaction->notes ) : ?>
							<div class="lpgc-history-note">
								<?php echo esc_html( $transaction->notes ); ?>
								<?php if ( $order ) : ?>
									· <a href="#" data-os-action="<?php echo esc_attr( OsRouterHelper::build_route_name( 'orders', 'quick_edit' ) ); ?>" data-os-params="<?php echo esc_attr( http_build_query( array( 'id' => $order->id ) ) ); ?>" data-os-output-target="side-panel"><?php esc_html_e( 'Open order', 'latepoint-plus' ); ?></a>
								<?php endif; ?>
							</div>
						<?php endif; ?>
					</li>
				<?php endforeach; ?>
			</ul>
		<?php else : ?>
			<p><?php esc_html_e( 'No history yet.', 'latepoint-plus' ); ?></p>
		<?php endif; ?>
	</div>
</div>
