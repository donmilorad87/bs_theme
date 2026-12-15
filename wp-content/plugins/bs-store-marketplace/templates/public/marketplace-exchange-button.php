<?php
/**
 * "Offer an exchange" under the buy form of a product open to exchange (the same for every visitor).
 *
 * Override: copy to blazing-sun/bs-store/marketplace-exchange-button.php in your theme.
 * $args: url (offer page of this product).
 *
 * @package BlazingSun\StoreMarketplace
 */

defined( 'ABSPATH' ) || exit;
?>
<p class="bs-mp-exchange-offer">
	<a class="bs-store-button bs-store-button--secondary" href="<?php echo esc_url( $args['url'] ); ?>"><?php esc_html_e( 'Offer an exchange', 'bs-store-marketplace' ); ?></a>
	<span class="bs-store-field__help"><?php esc_html_e( 'Sellers of this marketplace can offer one of their products for this one.', 'bs-store-marketplace' ); ?></span>
</p>
