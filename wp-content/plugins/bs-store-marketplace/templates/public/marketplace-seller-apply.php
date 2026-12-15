<?php
/**
 * "Open your shop": the application form (the shop profile form), or where the application stands.
 *
 * Override: copy to blazing-sun/bs-store/marketplace-seller-apply.php in your theme. $args: see marketplace-seller.php.
 *
 * @package BlazingSun\StoreMarketplace
 */

defined( 'ABSPATH' ) || exit;

$bs_store_mp_seller = $args['seller'];
?>
<?php if ( null !== $bs_store_mp_seller && 'rejected' !== $bs_store_mp_seller->get( 'status' ) ) : ?>
	<p><?php echo esc_html( $args['statuses'][ (string) $bs_store_mp_seller->get( 'status' ) ] ?? '' ); ?></p>
	<p><a class="bs-store-button" href="<?php echo esc_url( bs_store_links()->page( 'seller' ) ); ?>"><?php esc_html_e( 'Go to my shop', 'bs-store-marketplace' ); ?></a></p>
<?php else : ?>
	<p><?php esc_html_e( 'Sell your own products here. Tell us about your shop; we check every application and write to you by email.', 'bs-store-marketplace' ); ?></p>
	<?php if ( null !== $bs_store_mp_seller && '' !== (string) $bs_store_mp_seller->get( 'status_reason' ) ) : ?>
		<?php /* translators: %s: reason written by the shop. */ ?>
		<p class="bs-mp-status bs-mp-status--rejected"><?php echo esc_html( sprintf( __( 'Your last application was not accepted: %s', 'bs-store-marketplace' ), (string) $bs_store_mp_seller->get( 'status_reason' ) ) ); ?></p>
	<?php endif; ?>
	<?php bs_store_template_part( 'marketplace-seller-profile', array( 'form_action' => 'bs_store_mp_apply' ) + $args ); ?>
<?php endif; ?>
