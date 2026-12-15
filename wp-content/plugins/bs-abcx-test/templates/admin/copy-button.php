<?php
/**
 * "Copy" button for a test address (behaviour: assets/js/admin/classes/CopyButton.js).
 *
 * @var string $bs_abcx_copy_text Text to copy.
 *
 * @package BlazingSun\AbcxTest
 */

defined( 'ABSPATH' ) || exit;
?>
<button type="button" class="button button-small bs-abcx-copy" aria-live="polite"
	data-bs-abcx-copy="<?php echo esc_attr( $bs_abcx_copy_text ); ?>"
	data-copied="<?php esc_attr_e( 'Copied', 'bs-abcx-test' ); ?>"
	data-failed="<?php esc_attr_e( 'Copy failed', 'bs-abcx-test' ); ?>"><?php esc_html_e( 'Copy', 'bs-abcx-test' ); ?></button>
