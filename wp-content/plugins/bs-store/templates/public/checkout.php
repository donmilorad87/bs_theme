<?php
/**
 * Checkout page: the same sections shown one step at a time (five-step checkout) or all on one page
 * (Preferences → Orders → Order process type). Works without JavaScript: every form posts to this page.
 *
 * Override: copy to blazing-sun/bs-store/checkout.php in your theme. $args: see Service\CheckoutPages::checkout().
 *
 * @package BlazingSun\Store
 */

defined( 'ABSPATH' ) || exit;

$bs_store_has_items = ! empty( $args['facts']['has_items'] );
?>
<div class="bs-store-checkout<?php echo $args['one_page'] ? ' bs-store-checkout--one-page' : ''; ?>">
	<h1 class="bs-store-title" tabindex="-1"><?php echo esc_html( $args['title'] ); ?></h1>

	<?php if ( ! $bs_store_has_items ) : ?>
		<p class="bs-store-empty">
			<?php esc_html_e( 'Your cart is empty.', 'bs-store' ); ?>
			<a href="<?php echo esc_url( $args['shop_url'] ); ?>"><?php esc_html_e( 'Continue shopping', 'bs-store' ); ?></a>
		</p>
	<?php else : ?>
		<?php if ( ! $args['one_page'] ) : ?>
			<nav class="bs-store-steps" aria-label="<?php esc_attr_e( 'Checkout steps', 'bs-store' ); ?>">
				<ol class="bs-store-steps__list">
					<?php foreach ( $args['steps'] as $bs_store_i => $bs_store_step ) : ?>
						<li class="bs-store-steps__item<?php echo $bs_store_step['done'] ? ' is-done' : ''; ?><?php echo $bs_store_step['current'] ? ' is-current' : ''; ?>">
							<?php if ( $bs_store_step['reachable'] && ! $bs_store_step['current'] ) : ?>
								<a href="<?php echo esc_url( $bs_store_step['url'] ); ?>"><span class="bs-store-steps__number"><?php echo esc_html( (string) ( $bs_store_i + 1 ) ); ?></span> <?php echo esc_html( $bs_store_step['label'] ); ?></a>
							<?php else : ?>
								<span <?php echo $bs_store_step['current'] ? 'aria-current="step"' : ''; ?>><span class="bs-store-steps__number"><?php echo esc_html( (string) ( $bs_store_i + 1 ) ); ?></span> <?php echo esc_html( $bs_store_step['label'] ); ?></span>
							<?php endif; ?>
						</li>
					<?php endforeach; ?>
				</ol>
			</nav>
		<?php endif; ?>

		<?php if ( $args['failed'] ) : ?>
			<p class="bs-store-notice bs-store-notice--bad" role="alert"><?php esc_html_e( 'The payment did not go through. Please choose a payment method and try again.', 'bs-store' ); ?></p>
		<?php endif; ?>

		<noscript><p class="bs-store-notice"><?php esc_html_e( 'JavaScript is off: each form reloads the page when you send it. Everything still works.', 'bs-store' ); ?></p></noscript>

		<?php foreach ( $args['sections'] as $bs_store_section ) : ?>
			<section class="bs-store-checkout__section" id="<?php echo esc_attr( 'bs-store-checkout-' . $bs_store_section ); ?>" aria-labelledby="<?php echo esc_attr( 'bs-store-checkout-' . $bs_store_section . '-title' ); ?>">
				<?php bs_store_template_part( 'checkout-' . $bs_store_section, $args ); ?>
			</section>
		<?php endforeach; ?>
	<?php endif; ?>
</div>
