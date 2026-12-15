<?php
/**
 * One form field with its visible label, help text and error (tied to the field with aria-describedby).
 *
 * Override: copy to blazing-sun/bs-store/field.php in your theme; keep data-bs-store-error (the store script fills it).
 * $args: name, id, label, type (text, email, tel, date, number, textarea, select, checkbox), value, error, error_key
 * (key of the error in the form's answer; default: name), required, autocomplete, options (value => label, or
 * group label => array( value => label ) for a select), help, checked, attrs (extra attributes, name => value).
 *
 * @package BlazingSun\Store
 */

defined( 'ABSPATH' ) || exit;

$bs_store_f        = $args + array(
	'type'         => 'text',
	'value'        => '',
	'error'        => '',
	'error_key'    => $args['name'],
	'required'     => false,
	'autocomplete' => '',
	'options'      => array(),
	'help'         => '',
	'checked'      => false,
	'attrs'        => array(),
);
$bs_store_id       = (string) $bs_store_f['id'];
$bs_store_describe = trim( ( '' !== $bs_store_f['help'] ? $bs_store_id . '-help ' : '' ) . $bs_store_id . '-error' );
$bs_store_attrs    = array(
	'id'               => $bs_store_id,
	'name'             => (string) $bs_store_f['name'],
	'aria-describedby' => $bs_store_describe,
) + ( '' !== $bs_store_f['error'] ? array( 'aria-invalid' => 'true' ) : array() )
	+ ( $bs_store_f['required'] ? array( 'required' => 'required' ) : array() )
	+ ( '' !== $bs_store_f['autocomplete'] ? array( 'autocomplete' => (string) $bs_store_f['autocomplete'] ) : array() )
	+ (array) $bs_store_f['attrs'];
$bs_store_is_check = 'checkbox' === $bs_store_f['type'];
?>
<div class="bs-store-field<?php echo $bs_store_is_check ? ' bs-store-field--check' : ''; ?>">
	<?php if ( $bs_store_is_check ) : ?>
		<input type="checkbox" value="1"
			<?php
			foreach ( $bs_store_attrs as $bs_store_name => $bs_store_value ) {
				echo ' ' . esc_attr( $bs_store_name ) . '="' . esc_attr( (string) $bs_store_value ) . '"';
			}
			checked( (bool) $bs_store_f['checked'] );
			?>
		>
	<?php endif; ?>
	<label class="bs-store-field__label" for="<?php echo esc_attr( $bs_store_id ); ?>">
		<?php echo esc_html( $bs_store_f['label'] ); ?>
		<?php if ( $bs_store_f['required'] ) : ?>
			<span class="bs-store-field__required" aria-hidden="true">*</span>
		<?php endif; ?>
	</label>
	<?php if ( ! $bs_store_is_check ) : ?>
		<?php if ( 'select' === $bs_store_f['type'] ) : ?>
			<select class="bs-store-input"
				<?php
				foreach ( $bs_store_attrs as $bs_store_name => $bs_store_value ) {
					echo ' ' . esc_attr( $bs_store_name ) . '="' . esc_attr( (string) $bs_store_value ) . '"';
				}
				?>
			>
				<?php foreach ( (array) $bs_store_f['options'] as $bs_store_key => $bs_store_label ) : ?>
					<?php if ( is_array( $bs_store_label ) ) : ?>
						<optgroup label="<?php echo esc_attr( (string) $bs_store_key ); ?>">
							<?php foreach ( $bs_store_label as $bs_store_sub => $bs_store_sub_label ) : ?>
								<option value="<?php echo esc_attr( (string) $bs_store_sub ); ?>" <?php selected( (string) $bs_store_f['value'], (string) $bs_store_sub ); ?>><?php echo esc_html( (string) $bs_store_sub_label ); ?></option>
							<?php endforeach; ?>
						</optgroup>
					<?php else : ?>
						<option value="<?php echo esc_attr( (string) $bs_store_key ); ?>" <?php selected( (string) $bs_store_f['value'], (string) $bs_store_key ); ?>><?php echo esc_html( (string) $bs_store_label ); ?></option>
					<?php endif; ?>
				<?php endforeach; ?>
			</select>
		<?php elseif ( 'textarea' === $bs_store_f['type'] ) : ?>
			<textarea class="bs-store-input" rows="3"
				<?php
				foreach ( $bs_store_attrs as $bs_store_name => $bs_store_value ) {
					echo ' ' . esc_attr( $bs_store_name ) . '="' . esc_attr( (string) $bs_store_value ) . '"';
				}
				?>
			><?php echo esc_textarea( (string) $bs_store_f['value'] ); ?></textarea>
		<?php else : ?>
			<input class="bs-store-input" type="<?php echo esc_attr( (string) $bs_store_f['type'] ); ?>" value="<?php echo esc_attr( (string) $bs_store_f['value'] ); ?>"
				<?php
				foreach ( $bs_store_attrs as $bs_store_name => $bs_store_value ) {
					echo ' ' . esc_attr( $bs_store_name ) . '="' . esc_attr( (string) $bs_store_value ) . '"';
				}
				?>
			>
		<?php endif; ?>
	<?php endif; ?>
	<?php if ( '' !== $bs_store_f['help'] ) : ?>
		<p class="bs-store-field__help" id="<?php echo esc_attr( $bs_store_id . '-help' ); ?>"><?php echo esc_html( $bs_store_f['help'] ); ?></p>
	<?php endif; ?>
	<p class="bs-store-field__error" id="<?php echo esc_attr( $bs_store_id . '-error' ); ?>" data-bs-store-error="<?php echo esc_attr( (string) $bs_store_f['error_key'] ); ?>"<?php echo '' === $bs_store_f['error'] ? ' hidden' : ''; ?>><?php echo esc_html( $bs_store_f['error'] ); ?></p>
</div>
