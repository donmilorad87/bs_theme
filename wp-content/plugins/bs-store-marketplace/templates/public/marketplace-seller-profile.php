<?php
/**
 * Shop profile form (also the application form).
 *
 * Override: copy to blazing-sun/bs-store/marketplace-seller-profile.php in your theme.
 * $args: see marketplace-seller.php, plus countries, form_action (bs_store_mp_profile | bs_store_mp_apply).
 *
 * @package BlazingSun\StoreMarketplace
 */

use BlazingSun\StoreMarketplace\Controller\SellerFormsController;

defined( 'ABSPATH' ) || exit;

$bs_store_mp_seller = $args['seller'];
$bs_store_mp_errors = (array) $args['form']['errors'];
$bs_store_mp_value  = static function ( string $name ) use ( $args, $bs_store_mp_seller ): string {
	if ( isset( $args['form']['values'][ $name ] ) && is_scalar( $args['form']['values'][ $name ] ) ) {
		return (string) $args['form']['values'][ $name ];
	}
	if ( null !== $bs_store_mp_seller ) {
		return (string) $bs_store_mp_seller->get( $name );
	}

	return 'email' === $name ? (string) wp_get_current_user()->user_email : '';
};
$bs_store_mp_field  = static function ( string $name, string $label, array $extra = array() ) use ( $bs_store_mp_value, $bs_store_mp_errors ): void {
	bs_store_template_part(
		'field',
		$extra + array(
			'name'  => $name,
			'id'    => 'bs-mp-' . $name,
			'label' => $label,
			'value' => $bs_store_mp_value( $name ),
			'error' => (string) ( $bs_store_mp_errors[ $name ] ?? '' ),
		)
	);
};
?>
<form method="post" class="bs-store-form bs-mp-form" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" enctype="multipart/form-data">
	<input type="hidden" name="action" value="<?php echo esc_attr( $args['form_action'] ?? 'bs_store_mp_profile' ); ?>">
	<?php wp_nonce_field( SellerFormsController::NONCE ); ?>
	<fieldset class="bs-mp-form__group">
		<legend><?php esc_html_e( 'Your shop', 'bs-store-marketplace' ); ?></legend>
		<?php
		$bs_store_mp_field( 'shop_name', __( 'Shop name', 'bs-store-marketplace' ), array( 'required' => true ) );
		$bs_store_mp_field(
			'slug',
			__( 'Shop address', 'bs-store-marketplace' ),
			/* translators: %s: example address of a shop page. */
			array( 'help' => sprintf( __( 'Your shop page will be %s. Lower-case latin letters, digits and dashes; leave empty to make it from the name.', 'bs-store-marketplace' ), bs_store_links()->page( 'seller/your-shop' ) ) )
		);
		$bs_store_mp_field( 'description', __( 'About your shop', 'bs-store-marketplace' ), array( 'type' => 'textarea' ) );
		?>
		<div class="bs-mp-form__files">
			<?php
			foreach ( array(
				'logo'   => __( 'Logo', 'bs-store-marketplace' ),
				'banner' => __( 'Banner', 'bs-store-marketplace' ),
			) as $bs_store_mp_key => $bs_store_mp_label ) :
				?>
				<div class="bs-store-field">
					<label class="bs-store-field__label" for="bs-mp-<?php echo esc_attr( $bs_store_mp_key ); ?>"><?php echo esc_html( $bs_store_mp_label ); ?></label>
					<?php if ( null !== $bs_store_mp_seller && (int) $bs_store_mp_seller->get( 'id_' . $bs_store_mp_key ) > 0 ) : ?>
						<?php bs_store_image( (int) $bs_store_mp_seller->get( 'id_' . $bs_store_mp_key ), 'thumbnail', $bs_store_mp_label ); ?>
					<?php endif; ?>
					<input class="bs-store-input" type="file" id="bs-mp-<?php echo esc_attr( $bs_store_mp_key ); ?>" name="<?php echo esc_attr( $bs_store_mp_key ); ?>" accept="image/jpeg,image/png,image/gif,image/webp" aria-describedby="bs-mp-<?php echo esc_attr( $bs_store_mp_key ); ?>-error">
					<p class="bs-store-field__error" id="bs-mp-<?php echo esc_attr( $bs_store_mp_key ); ?>-error"<?php echo isset( $bs_store_mp_errors[ $bs_store_mp_key ] ) ? '' : ' hidden'; ?>><?php echo esc_html( (string) ( $bs_store_mp_errors[ $bs_store_mp_key ] ?? '' ) ); ?></p>
				</div>
			<?php endforeach; ?>
		</div>
	</fieldset>
	<fieldset class="bs-mp-form__group">
		<legend><?php esc_html_e( 'Contact', 'bs-store-marketplace' ); ?></legend>
		<?php
		$bs_store_mp_field(
			'email',
			__( 'Contact email', 'bs-store-marketplace' ),
			array(
				'type'     => 'email',
				'required' => true,
				'help'     => __( 'We send new orders and news about your shop here.', 'bs-store-marketplace' ),
			)
		);
		$bs_store_mp_field( 'phone', __( 'Phone', 'bs-store-marketplace' ), array( 'type' => 'tel' ) );
		$bs_store_mp_field( 'address', __( 'Address', 'bs-store-marketplace' ) );
		$bs_store_mp_field( 'postcode', __( 'Postcode', 'bs-store-marketplace' ) );
		$bs_store_mp_field( 'city', __( 'City', 'bs-store-marketplace' ) );
		$bs_store_mp_field(
			'id_country',
			__( 'Country', 'bs-store-marketplace' ),
			array(
				'type'    => 'select',
				'options' => array( 0 => __( 'Choose a country', 'bs-store-marketplace' ) ) + (array) ( $args['countries'] ?? array() ),
			)
		);
		?>
	</fieldset>
	<fieldset class="bs-mp-form__group">
		<legend><?php esc_html_e( 'How we pay you', 'bs-store-marketplace' ); ?></legend>
		<?php
		$bs_store_mp_field(
			'payout_method',
			__( 'Payment by', 'bs-store-marketplace' ),
			array(
				'type'    => 'select',
				'options' => array(
					'bank'   => __( 'Bank transfer', 'bs-store-marketplace' ),
					'paypal' => __( 'PayPal', 'bs-store-marketplace' ),
				),
			)
		);
		$bs_store_mp_field(
			'payout_details',
			__( 'Account details', 'bs-store-marketplace' ),
			array(
				'type' => 'textarea',
				'help' => __( 'Bank: account holder, IBAN and bank name. PayPal: the email address of your PayPal account. Only you and the shop\'s staff can see this.', 'bs-store-marketplace' ),
			)
		);
		?>
	</fieldset>
	<p class="bs-store-account__actions">
		<button type="submit" class="bs-store-button"><?php echo esc_html( 'bs_store_mp_apply' === ( $args['form_action'] ?? '' ) ? __( 'Send my application', 'bs-store-marketplace' ) : __( 'Save the profile', 'bs-store-marketplace' ) ); ?></button>
	</p>
</form>
