<?php
/**
 * Shown instead of the store while it is closed (Preferences → Maintenance → Shop is open: off).
 *
 * Override: copy to blazing-sun/bs-store/maintenance.php in your theme. $args: title.
 *
 * @package BlazingSun\Store
 */

defined( 'ABSPATH' ) || exit;
?>
<div class="bs-store-maintenance">
	<h1 class="bs-store-title"><?php echo esc_html( $args['title'] ); ?></h1>
	<p><?php esc_html_e( 'We are making some improvements. Please come back soon.', 'bs-store' ); ?></p>
</div>
