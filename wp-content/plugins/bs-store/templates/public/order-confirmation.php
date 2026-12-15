<?php
/**
 * Order confirmation: the order with what the customer must do to pay; or "waiting for the payment" after a gateway.
 *
 * Override: copy to blazing-sun/bs-store/order-confirmation.php in your theme. $args: see Service\CheckoutPages::confirmation().
 *
 * @package BlazingSun\Store
 */

defined( 'ABSPATH' ) || exit;
?>
<div class="bs-store-confirmation">
	<h1 class="bs-store-title" tabindex="-1"><?php echo esc_html( $args['title'] ); ?></h1>
	<?php if ( null !== $args['order'] ) : ?>
		<p class="bs-store-notice bs-store-notice--ok" role="status">
			<?php
			/* translators: 1: order reference, 2: email address. */
			echo esc_html( sprintf( __( 'Your order %1$s is placed. We sent a confirmation to %2$s.', 'bs-store' ), $args['order']['reference'], $args['order']['customer_email'] ) );
			?>
		</p>
		<?php if ( null !== $args['instructions'] && ( '' !== $args['instructions']['text'] || array() !== $args['instructions']['details'] ) ) : ?>
			<section class="bs-store-section bs-store-card-box" aria-labelledby="bs-store-pay-title">
				<h2 class="bs-store-section__title" id="bs-store-pay-title"><?php esc_html_e( 'How to pay', 'bs-store' ); ?></h2>
				<?php if ( '' !== $args['instructions']['text'] ) : ?>
					<p><?php echo esc_html( $args['instructions']['text'] ); ?></p>
				<?php endif; ?>
				<?php if ( array() !== $args['instructions']['details'] ) : ?>
					<dl class="bs-store-order__facts">
						<?php foreach ( $args['instructions']['details'] as $bs_store_label => $bs_store_value ) : ?>
							<div><dt><?php echo esc_html( (string) $bs_store_label ); ?></dt><dd><?php echo esc_html( (string) $bs_store_value ); ?></dd></div>
						<?php endforeach; ?>
					</dl>
				<?php endif; ?>
			</section>
		<?php endif; ?>
		<section class="bs-store-section" aria-labelledby="bs-store-order-title">
			<h2 class="bs-store-section__title" id="bs-store-order-title"><?php esc_html_e( 'Your order', 'bs-store' ); ?></h2>
			<?php
			bs_store_template_part(
				'order-detail',
				array(
					'order'         => $args['order'] + array(
						'history'  => array(),
						'messages' => array(),
					),
					'heading_level' => 3,
				)
			);
			?>
		</section>
		<p>
			<?php if ( $args['is_guest'] ) : ?>
				<?php esc_html_e( 'You can follow this order with its reference and your email address:', 'bs-store' ); ?>
				<a href="<?php echo esc_url( $args['tracking'] ); ?>"><?php esc_html_e( 'Track your order', 'bs-store' ); ?></a>
			<?php else : ?>
				<a href="<?php echo esc_url( $args['account'] ); ?>"><?php esc_html_e( 'See your orders', 'bs-store' ); ?></a>
			<?php endif; ?>
		</p>
	<?php elseif ( $args['pending'] ) : ?>
		<p class="bs-store-notice" role="status"><?php esc_html_e( 'We are waiting for the payment service to confirm your payment. You will receive an email as soon as your order is placed. You do not need to pay again.', 'bs-store' ); ?></p>
	<?php else : ?>
		<p class="bs-store-empty"><?php esc_html_e( 'This order cannot be found. Please use the link from your confirmation email.', 'bs-store' ); ?></p>
	<?php endif; ?>
</div>
