<?php
/**
 * The fields of an address (checkout and "My account"). The store script hides the state list for countries
 * without states and shows only the chosen country's states; without the script every state is listed by country.
 *
 * $args: prefix ('' for plain names, e.g. 'delivery' for delivery[city]), values (field => value), errors (error key
 * => message), choices (CheckoutPages::address_choices()), b2b, phone_required, show_alias.
 *
 * @package BlazingSun\Store
 */

defined( 'ABSPATH' ) || exit;

$bs_store_prefix  = (string) $args['prefix'];
$bs_store_values  = (array) $args['values'];
$bs_store_choices = (array) $args['choices'];
$bs_store_country = (int) ( $bs_store_values['id_country'] ?? 0 ) > 0 ? (int) $bs_store_values['id_country'] : (int) $bs_store_choices['default_country'];
$bs_store_field   = static function ( string $field, string $label, array $more = array() ) use ( $args, $bs_store_prefix, $bs_store_values ): void {
	$key = '' === $bs_store_prefix ? $field : $bs_store_prefix . '_' . $field;
	bs_store_template_part(
		'field',
		$more + array(
			'name'      => '' === $bs_store_prefix ? $field : $bs_store_prefix . '[' . $field . ']',
			'id'        => 'bs-store-' . str_replace( '_', '-', $key ),
			'label'     => $label,
			'value'     => (string) ( $bs_store_values[ $field ] ?? '' ),
			'error'     => (string) ( $args['errors'][ $key ] ?? '' ),
			'error_key' => $key,
		)
	);
};

$bs_store_countries = array();
foreach ( $bs_store_choices['countries'] as $bs_store_id => $bs_store_c ) {
	$bs_store_countries[ $bs_store_id ] = $bs_store_c['name'];
}
$bs_store_states = array( 0 => __( 'Choose a state', 'bs-store' ) );
foreach ( $bs_store_choices['states'] as $bs_store_id => $bs_store_list ) {
	$bs_store_states[ $bs_store_choices['countries'][ $bs_store_id ]['name'] ] = $bs_store_list;
}
$bs_store_with_states = array_keys( array_filter( $bs_store_choices['countries'], static fn( array $c ): bool => $c['has_states'] ) );
$bs_store_with_dni    = array_keys( array_filter( $bs_store_choices['countries'], static fn( array $c ): bool => $c['needs_dni'] ) );
?>
<div class="bs-store-address-fields" data-bs-store-address
	data-bs-store-with-states="<?php echo esc_attr( implode( ',', $bs_store_with_states ) ); ?>"
	data-bs-store-with-dni="<?php echo esc_attr( implode( ',', $bs_store_with_dni ) ); ?>">
	<?php
	if ( ! empty( $args['show_alias'] ) ) {
		$bs_store_field(
			'alias',
			__( 'Name of this address', 'bs-store' ),
			array(
				'help'  => __( 'For example "Home" or "Office".', 'bs-store' ),
				'attrs' => array( 'maxlength' => '32' ),
			)
		);
	}
	$bs_store_field(
		'firstname',
		__( 'First name', 'bs-store' ),
		array(
			'required'     => true,
			'autocomplete' => 'given-name',
			'attrs'        => array( 'maxlength' => '32' ),
		)
	);
	$bs_store_field(
		'lastname',
		__( 'Last name', 'bs-store' ),
		array(
			'required'     => true,
			'autocomplete' => 'family-name',
			'attrs'        => array( 'maxlength' => '32' ),
		)
	);
	$bs_store_field(
		'company',
		__( 'Company', 'bs-store' ),
		array(
			'autocomplete' => 'organization',
			'attrs'        => array( 'maxlength' => '64' ),
		)
	);
	if ( ! empty( $args['b2b'] ) ) {
		$bs_store_field( 'vat_number', __( 'VAT number', 'bs-store' ), array( 'attrs' => array( 'maxlength' => '32' ) ) );
	}
	$bs_store_field(
		'address1',
		__( 'Address', 'bs-store' ),
		array(
			'required'     => true,
			'autocomplete' => 'address-line1',
			'attrs'        => array( 'maxlength' => '128' ),
		)
	);
	$bs_store_field(
		'address2',
		__( 'Address (line 2)', 'bs-store' ),
		array(
			'autocomplete' => 'address-line2',
			'attrs'        => array( 'maxlength' => '128' ),
		)
	);
	$bs_store_field(
		'postcode',
		__( 'Postcode', 'bs-store' ),
		array(
			'autocomplete' => 'postal-code',
			'attrs'        => array( 'maxlength' => '12' ),
		)
	);
	$bs_store_field(
		'city',
		__( 'City', 'bs-store' ),
		array(
			'required'     => true,
			'autocomplete' => 'address-level2',
			'attrs'        => array( 'maxlength' => '64' ),
		)
	);
	$bs_store_field(
		'id_country',
		__( 'Country', 'bs-store' ),
		array(
			'type'         => 'select',
			'required'     => true,
			'value'        => (string) $bs_store_country,
			'options'      => $bs_store_countries,
			'autocomplete' => 'country',
			'attrs'        => array( 'data-bs-store-country' => '' ),
		)
	);
	$bs_store_field(
		'id_state',
		__( 'State', 'bs-store' ),
		array(
			'type'    => 'select',
			'options' => $bs_store_states,
			'help'    => __( 'Only for countries with states.', 'bs-store' ),
			'attrs'   => array( 'data-bs-store-state' => '' ),
		)
	);
	$bs_store_field(
		'dni',
		__( 'Identification number', 'bs-store' ),
		array(
			'help'  => __( 'Only for countries that ask for one.', 'bs-store' ),
			'attrs' => array(
				'maxlength'         => '16',
				'data-bs-store-dni' => '',
			),
		)
	);
	$bs_store_phone_help = ! empty( $args['phone_required'] ) ? __( 'Please give at least one phone number.', 'bs-store' ) : '';
	$bs_store_field(
		'phone',
		__( 'Phone', 'bs-store' ),
		array(
			'type'         => 'tel',
			'autocomplete' => 'tel',
			'help'         => $bs_store_phone_help,
			'attrs'        => array( 'maxlength' => '32' ),
		)
	);
	$bs_store_field(
		'phone_mobile',
		__( 'Mobile phone', 'bs-store' ),
		array(
			'type'         => 'tel',
			'autocomplete' => 'tel',
			'attrs'        => array( 'maxlength' => '32' ),
		)
	);
	$bs_store_field(
		'other',
		__( 'Delivery notes', 'bs-store' ),
		array(
			'type'  => 'textarea',
			'attrs' => array( 'maxlength' => '300' ),
		)
	);
	?>
</div>
