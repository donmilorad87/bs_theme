<?php
/**
 * Shown instead of the store to visitors from a country the store does not serve (Preferences → Geolocation).
 *
 * Override: copy to blazing-sun/bs-store/restricted-country.php in your theme. $args: title. The IP database credit its
 * licence asks for is printed in the page footer.
 *
 * @package BlazingSun\Store
 */

defined( 'ABSPATH' ) || exit;
?>
<div class="bs-store-maintenance bs-store-restricted">
	<h1 class="bs-store-title"><?php echo esc_html( $args['title'] ); ?></h1>
	<p><?php esc_html_e( 'Sorry, our store does not sell to your country, so the catalogue is not available here.', 'bs-store' ); ?></p>
</div>
