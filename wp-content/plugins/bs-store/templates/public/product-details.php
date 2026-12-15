<?php
/**
 * Product page, lower part: description, features, documents, pack contents, accessories.
 *
 * Override: copy to blazing-sun/bs-store/product-details.php in your theme.
 * $args: bs_store_sections (which parts, in order), bs_store_tabs (shown as tabs by the store script), description (HTML), features (name, value), attachments (name, description, url, size), pack (name, url, quantity), accessories (cards).
 *
 * @package BlazingSun\Store
 */

defined( 'ABSPATH' ) || exit;

$bs_store_sections = (array) ( $args['bs_store_sections'] ?? array( 'description', 'features', 'pack', 'downloads', 'accessories' ) );
?>
<div class="bs-store-details"<?php echo empty( $args['bs_store_tabs'] ) ? '' : ' data-bs-store-tabs'; ?>>
	<?php
	foreach ( $bs_store_sections as $bs_store_section ) {
		bs_store_template_part( 'product-' . sanitize_key( (string) $bs_store_section ), $args );
	}
	?>
</div>
