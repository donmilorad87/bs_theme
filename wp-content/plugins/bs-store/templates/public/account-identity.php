<?php
/**
 * "My account" personal information. Email and password are changed on the theme's profile page.
 *
 * $args: see Service\AccountPages::view() (values, email, genders, b2b, profile, form).
 *
 * @package BlazingSun\Store
 */

defined( 'ABSPATH' ) || exit;

$bs_store_form  = (array) $args['form'];
$bs_store_v     = (array) $args['values'];
$bs_store_error = static fn( string $key ): string => 'identity' === $bs_store_form['action'] ? (string) ( $bs_store_form['errors'][ $key ] ?? '' ) : '';
$bs_store_text  = static function ( string $key, string $label, array $more = array() ) use ( $bs_store_v, $bs_store_error ): void {
	bs_store_template_part(
		'field',
		$more + array(
			'name'  => $key,
			'id'    => 'bs-store-identity-' . $key,
			'label' => $label,
			'value' => (string) ( $bs_store_v[ $key ] ?? '' ),
			'error' => $bs_store_error( $key ),
		)
	);
};
?>
<form method="post" class="bs-store-form" data-bs-store-form="account/identity" novalidate>
	<?php
	bs_store_template_part(
		'form-hidden',
		array(
			'action'  => 'identity',
			'form'    => $bs_store_form,
			'general' => array( 'identity' ),
		)
	);
	?>
	<?php
	$bs_store_text(
		'id_gender',
		__( 'Title', 'bs-store' ),
		array(
			'type'    => 'select',
			'options' => array( 0 => __( 'None', 'bs-store' ) ) + $args['genders'],
		)
	);
	// Inside the theme's profile page the name is edited with the profile's own fields.
	if ( empty( $args['embedded'] ) ) {
		$bs_store_text(
			'firstname',
			__( 'First name', 'bs-store' ),
			array(
				'required'     => true,
				'autocomplete' => 'given-name',
				'attrs'        => array( 'maxlength' => '32' ),
			)
		);
		$bs_store_text(
			'lastname',
			__( 'Last name', 'bs-store' ),
			array(
				'autocomplete' => 'family-name',
				'attrs'        => array( 'maxlength' => '32' ),
			)
		);
	}
	$bs_store_text(
		'birthday',
		__( 'Date of birth', 'bs-store' ),
		array(
			'type'         => 'date',
			'autocomplete' => 'bday',
		)
	);
	if ( $args['b2b'] ) {
		$bs_store_text(
			'company',
			__( 'Company', 'bs-store' ),
			array(
				'autocomplete' => 'organization',
				'attrs'        => array( 'maxlength' => '64' ),
			)
		);
		$bs_store_text( 'siret', __( 'Company registration number', 'bs-store' ), array( 'attrs' => array( 'maxlength' => '14' ) ) );
		$bs_store_text( 'ape', __( 'Business activity code', 'bs-store' ), array( 'attrs' => array( 'maxlength' => '5' ) ) );
		$bs_store_text(
			'website',
			__( 'Website', 'bs-store' ),
			array(
				'type'  => 'url',
				'attrs' => array( 'maxlength' => '128' ),
			)
		);
	}
	$bs_store_offers = (array) ( $args['offers'] ?? array() ) + array(
		'newsletter' => true,
		'optin'      => true,
	);
	if ( $bs_store_offers['newsletter'] ) {
		$bs_store_text(
			'newsletter',
			__( 'Send me the newsletter', 'bs-store' ),
			array(
				'type'    => 'checkbox',
				'checked' => '1' === $bs_store_v['newsletter'],
			)
		);
	}
	if ( $bs_store_offers['optin'] ) {
		$bs_store_text(
			'optin',
			__( 'Send me offers from the shop\'s partners', 'bs-store' ),
			array(
				'type'    => 'checkbox',
				'checked' => '1' === $bs_store_v['optin'],
			)
		);
	}
	?>
	<?php if ( empty( $args['embedded'] ) ) : ?>
		<p class="bs-store-field__help">
			<?php
			/* translators: %s: email address. */
			echo esc_html( sprintf( __( 'Your email address is %s.', 'bs-store' ), $args['email'] ) );
			?>
			<?php if ( '' !== $args['profile'] ) : ?>
				<a href="<?php echo esc_url( $args['profile'] ); ?>"><?php esc_html_e( 'Change your email address or password on your profile page', 'bs-store' ); ?></a>
			<?php endif; ?>
		</p>
	<?php endif; ?>
	<button type="submit" class="bs-store-button"><?php esc_html_e( 'Save', 'bs-store' ); ?></button>
</form>
