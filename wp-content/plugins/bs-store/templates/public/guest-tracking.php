<?php
/**
 * Guest order tracking: order reference + email address → the order.
 *
 * Override: copy to blazing-sun/bs-store/guest-tracking.php in your theme. $args: see Service\CheckoutPages::tracking().
 *
 * @package BlazingSun\Store
 */

defined( 'ABSPATH' ) || exit;
?>
<div class="bs-store-tracking">
	<h1 class="bs-store-title" tabindex="-1"><?php echo esc_html( $args['title'] ); ?></h1>
	<p><?php esc_html_e( 'Ordered without an account? Enter the order reference from your confirmation email and your email address.', 'bs-store' ); ?></p>
	<form method="post" class="bs-store-form bs-store-tracking__form" novalidate>
		<input type="hidden" name="_bs_store_nonce" value="<?php echo esc_attr( wp_create_nonce( 'bs_store_form' ) ); ?>">
		<input type="hidden" name="bs_store_action" value="track">
		<?php
		bs_store_template_part(
			'field',
			array(
				'name'      => 'reference',
				'id'        => 'bs-store-track-reference',
				'label'     => __( 'Order reference', 'bs-store' ),
				'required'  => true,
				'value'     => $args['asked']['reference'],
				'error'     => $args['error'],
				'error_key' => 'reference',
				'attrs'     => array(
					'maxlength'      => '32',
					'autocapitalize' => 'characters',
				),
			)
		);
		bs_store_template_part(
			'field',
			array(
				'name'         => 'email',
				'id'           => 'bs-store-track-email',
				'label'        => __( 'Email address', 'bs-store' ),
				'type'         => 'email',
				'required'     => true,
				'autocomplete' => 'email',
				'value'        => $args['asked']['email'],
			)
		);
		?>
		<button type="submit" class="bs-store-button"><?php esc_html_e( 'Show my order', 'bs-store' ); ?></button>
	</form>
	<?php if ( null !== $args['order'] ) : ?>
		<section class="bs-store-section" aria-labelledby="bs-store-tracked-title" data-bs-store-focus-on-load>
			<h2 class="bs-store-section__title" id="bs-store-tracked-title" tabindex="-1">
				<?php
				/* translators: %s: order reference. */
				echo esc_html( sprintf( __( 'Order %s', 'bs-store' ), $args['order']['reference'] ) );
				?>
			</h2>
			<?php
			bs_store_template_part(
				'order-detail',
				array(
					'order'         => $args['order'],
					'heading_level' => 3,
				)
			);
			?>
		</section>
		<?php if ( '' !== $args['forgot'] ) : ?>
			<p class="bs-store-notice">
				<?php esc_html_e( 'Want to see all your orders in one place? Choose a password for your account:', 'bs-store' ); ?>
				<a href="<?php echo esc_url( $args['forgot'] ); ?>"><?php esc_html_e( 'Set a password', 'bs-store' ); ?></a>
			</p>
		<?php endif; ?>
	<?php endif; ?>
</div>
