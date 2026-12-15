<?php
/**
 * Combinations of a product as JSON for the combination picker script.
 *
 * Override: copy to blazing-sun/bs-store/product-combinations.php in your theme. $args: see Service\ProductPage::view().
 *
 * @package BlazingSun\Store
 */

defined( 'ABSPATH' ) || exit;
?>
<?php if ( array() !== $args['picker']['combinations'] ) : ?>
	<script type="application/json" data-bs-store-combinations>
	<?php
	// JSON in a data block: the HEX flags turn < > & ' " into \u escapes, so it cannot close the script tag.
	echo wp_json_encode( $args['picker'], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- JSON data block, escaped by the HEX flags.
	?>
	</script>
<?php endif; ?>
