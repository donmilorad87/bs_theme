<?php
/**
 * Personalisation fields of a product, inside its add-to-cart form: one line of text, or an image to upload. The store
 * script sends them with the product; a required field must be filled in before the product goes into the cart.
 *
 * Override: copy to blazing-sun/bs-store/customization.php in your theme; keep the field names and data-bs-store-customization.
 * $args: customization (id_customization_field, name, type 0 = file / 1 = text, required), id_prefix.
 *
 * @package BlazingSun\Store
 */

defined( 'ABSPATH' ) || exit;

$bs_store_prefix = sanitize_html_class( (string) ( $args['id_prefix'] ?? 'bs-store' ) );
?>
<fieldset class="bs-store-customization" data-bs-store-customization>
	<legend class="bs-store-customization__title"><?php esc_html_e( 'Personalisation', 'bs-store' ); ?></legend>
	<?php foreach ( $args['customization'] as $bs_store_field ) : ?>
		<?php
		$bs_store_field_id = (int) $bs_store_field['id_customization_field'];
		$bs_store_is_text  = 1 === (int) $bs_store_field['type'];
		bs_store_template_part(
			'field',
			array(
				'name'     => $bs_store_is_text ? 'bs_text[' . $bs_store_field_id . ']' : 'bs_file_' . $bs_store_field_id,
				'id'       => $bs_store_prefix . '-custom-' . $bs_store_field_id,
				'label'    => wp_strip_all_tags( $bs_store_field['name'] ),
				'type'     => $bs_store_is_text ? 'text' : 'file',
				'required' => 1 === (int) $bs_store_field['required'],
				'help'     => $bs_store_is_text ? '' : __( 'A JPEG, PNG, GIF or WebP image of up to 8 MB.', 'bs-store' ),
				'attrs'    => $bs_store_is_text ? array( 'maxlength' => '255' ) : array( 'accept' => 'image/jpeg,image/png,image/gif,image/webp' ),
			)
		);
		?>
	<?php endforeach; ?>
</fieldset>
