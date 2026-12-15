<?php
/**
 * Checkout section: who orders. Signing in and registering use the theme's own pages (they come back here);
 * ordering as a guest asks for an email and a name when the shop allows it.
 *
 * $args: see Service\CheckoutPages::checkout().
 *
 * @package BlazingSun\Store
 */

defined( 'ABSPATH' ) || exit;

$bs_store_form  = (array) $args['form'];
$bs_store_typed = 'guest' === $bs_store_form['action'] ? (array) $bs_store_form['input'] : array();
$bs_store_error = static fn( string $key ): string => 'guest' === $bs_store_form['action'] ? (string) ( $bs_store_form['errors'][ $key ] ?? '' ) : '';
$bs_store_value = static fn( string $key ): string => is_scalar( $bs_store_typed[ $key ] ?? null ) ? (string) $bs_store_typed[ $key ] : '';
?>
<h2 class="bs-store-section__title" id="bs-store-checkout-login-title"><?php esc_html_e( 'Your details', 'bs-store' ); ?></h2>

<?php if ( ! $args['available']['login'] ) : ?>
	<p class="bs-store-empty"><?php esc_html_e( 'Please check your order above first.', 'bs-store' ); ?></p>
<?php elseif ( null !== $args['customer'] ) : ?>
	<p>
		<?php
		/* translators: 1: customer name, 2: email address. */
		echo esc_html( sprintf( __( 'Ordering as %1$s (%2$s).', 'bs-store' ), $args['customer']['name'], $args['customer']['email'] ) );
		?>
	</p>
	<?php if ( ! $args['one_page'] ) : ?>
		<p class="bs-store-checkout__next"><a class="bs-store-button" href="<?php echo esc_url( bs_store_links()->checkout_step( 'address' ) ); ?>"><?php esc_html_e( 'Continue', 'bs-store' ); ?></a></p>
	<?php endif; ?>
<?php else : ?>
	<div class="bs-store-checkout__choices">
		<div class="bs-store-card-box">
			<h3><?php esc_html_e( 'I have an account', 'bs-store' ); ?></h3>
			<p><a class="bs-store-button" href="<?php echo esc_url( $args['links']['login'] ); ?>"><?php esc_html_e( 'Sign in', 'bs-store' ); ?></a></p>
			<p><a href="<?php echo esc_url( $args['links']['forgot'] ); ?>"><?php esc_html_e( 'Forgot your password?', 'bs-store' ); ?></a></p>
		</div>
		<div class="bs-store-card-box">
			<h3><?php esc_html_e( 'I am new here', 'bs-store' ); ?></h3>
			<p><a class="bs-store-button bs-store-button--secondary" href="<?php echo esc_url( $args['links']['register'] ); ?>"><?php esc_html_e( 'Create an account', 'bs-store' ); ?></a></p>
		</div>
		<?php if ( $args['guest_enabled'] ) : ?>
			<form method="post" class="bs-store-form bs-store-card-box" data-bs-store-form="checkout/guest" novalidate>
				<h3><?php esc_html_e( 'Order without an account', 'bs-store' ); ?></h3>
				<?php
				bs_store_template_part(
					'form-hidden',
					array(
						'action' => 'guest',
						'form'   => $bs_store_form,
					)
				);
				?>
				<?php
				bs_store_template_part(
					'field',
					array(
						'name'         => 'email',
						'id'           => 'bs-store-guest-email',
						'label'        => __( 'Email address', 'bs-store' ),
						'type'         => 'email',
						'required'     => true,
						'autocomplete' => 'email',
						'value'        => $bs_store_value( 'email' ),
						'error'        => $bs_store_error( 'email' ),
					)
				);
				bs_store_template_part(
					'field',
					array(
						'name'         => 'firstname',
						'id'           => 'bs-store-guest-firstname',
						'label'        => __( 'First name', 'bs-store' ),
						'required'     => true,
						'autocomplete' => 'given-name',
						'value'        => $bs_store_value( 'firstname' ),
						'error'        => $bs_store_error( 'firstname' ),
						'attrs'        => array( 'maxlength' => '32' ),
					)
				);
				bs_store_template_part(
					'field',
					array(
						'name'         => 'lastname',
						'id'           => 'bs-store-guest-lastname',
						'label'        => __( 'Last name', 'bs-store' ),
						'required'     => true,
						'autocomplete' => 'family-name',
						'value'        => $bs_store_value( 'lastname' ),
						'error'        => $bs_store_error( 'lastname' ),
						'attrs'        => array( 'maxlength' => '32' ),
					)
				);
				if ( ! empty( $args['newsletter'] ) ) {
					bs_store_template_part(
						'field',
						array(
							'name'    => 'newsletter',
							'id'      => 'bs-store-guest-newsletter',
							'label'   => __( 'Send me the newsletter', 'bs-store' ),
							'type'    => 'checkbox',
							'checked' => '' !== $bs_store_value( 'newsletter' ),
						)
					);
				}
				?>
				<button type="submit" class="bs-store-button"><?php esc_html_e( 'Continue as a guest', 'bs-store' ); ?></button>
			</form>
		<?php endif; ?>
	</div>
<?php endif; ?>
