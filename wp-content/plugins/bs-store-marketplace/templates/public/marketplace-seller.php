<?php
/**
 * Seller dashboard ("My shop"): the shop menu and one section (marketplace-seller-<section>.php).
 *
 * Override: copy to blazing-sun/bs-store/marketplace-seller.php in your theme.
 * $args: section, title, signed_in, login_url, seller (Seller|null), statuses, menu, form (errors, values), notice,
 * shop_url, money (callable), and the section's own keys.
 *
 * @package BlazingSun\StoreMarketplace
 */

defined( 'ABSPATH' ) || exit;

$bs_store_mp_notices = array(
	'applied'  => array( 'ok', __( 'Thank you! Your application was sent.', 'bs-store-marketplace' ) ),
	'saved'    => array( 'ok', __( 'Saved.', 'bs-store-marketplace' ) ),
	'deleted'  => array( 'ok', __( 'The product was deleted.', 'bs-store-marketplace' ) ),
	'disabled' => array( 'ok', __( 'The product was already ordered, so it was switched off instead of deleted.', 'bs-store-marketplace' ) ),
	'shipped'  => array( 'ok', __( 'The order is marked as shipped and the customer was told.', 'bs-store-marketplace' ) ),
	'failed'   => array( 'bad', __( 'Please check the fields marked below.', 'bs-store-marketplace' ) ),
	'offered'  => array( 'ok', __( 'Your exchange offer was sent. The other seller gets an email.', 'bs-store-marketplace' ) ),
	'done'     => array( 'ok', __( 'Done. The other seller gets an email.', 'bs-store-marketplace' ) ),
);
$bs_store_mp_seller  = $args['seller'];
?>
<div class="bs-store-account bs-mp">
	<h1 class="bs-store-title" tabindex="-1"><?php echo esc_html( $args['title'] ); ?></h1>
	<?php if ( ! $args['signed_in'] ) : ?>
		<p class="bs-store-empty"><?php esc_html_e( 'Please sign in to open or manage your shop.', 'bs-store-marketplace' ); ?> <a href="<?php echo esc_url( $args['login_url'] ); ?>"><?php esc_html_e( 'Sign in', 'bs-store-marketplace' ); ?></a></p>
	<?php else : ?>
		<div class="bs-store-account__layout">
			<nav class="bs-store-account__menu" aria-label="<?php esc_attr_e( 'My shop', 'bs-store-marketplace' ); ?>">
				<ul>
					<?php foreach ( $args['menu'] as $bs_store_mp_item ) : ?>
						<li><a href="<?php echo esc_url( $bs_store_mp_item['url'] ); ?>"<?php echo $bs_store_mp_item['current'] ? ' aria-current="page"' : ''; ?>><?php echo esc_html( $bs_store_mp_item['label'] ); ?></a></li>
					<?php endforeach; ?>
				</ul>
			</nav>
			<div class="bs-store-account__content">
				<?php if ( isset( $bs_store_mp_notices[ $args['notice'] ] ) ) : ?>
					<p class="bs-store-notice bs-store-notice--<?php echo esc_attr( $bs_store_mp_notices[ $args['notice'] ][0] ); ?>" role="<?php echo 'bad' === $bs_store_mp_notices[ $args['notice'] ][0] ? 'alert' : 'status'; ?>"><?php echo esc_html( $bs_store_mp_notices[ $args['notice'] ][1] ); ?></p>
				<?php endif; ?>
				<?php if ( isset( $args['form']['errors']['form'] ) ) : ?>
					<p class="bs-store-notice bs-store-notice--bad" role="alert"><?php echo esc_html( $args['form']['errors']['form'] ); ?></p>
				<?php endif; ?>
				<?php if ( null !== $bs_store_mp_seller && 'apply' !== $args['section'] && ! $bs_store_mp_seller->is_active() ) : ?>
					<p class="bs-mp-status bs-mp-status--<?php echo esc_attr( (string) $bs_store_mp_seller->get( 'status' ) ); ?>"><?php echo esc_html( $args['statuses'][ (string) $bs_store_mp_seller->get( 'status' ) ] ?? '' ); ?></p>
				<?php endif; ?>
				<?php if ( ! empty( $args['not_found'] ) ) : ?>
					<p class="bs-store-empty"><?php esc_html_e( 'This cannot be found in your shop.', 'bs-store-marketplace' ); ?></p>
				<?php elseif ( null === $bs_store_mp_seller && 'apply' !== $args['section'] ) : ?>
					<p class="bs-store-empty"><?php esc_html_e( 'You do not have a shop yet.', 'bs-store-marketplace' ); ?> <a href="<?php echo esc_url( bs_store_links()->page( 'seller/apply' ) ); ?>"><?php esc_html_e( 'Open your shop', 'bs-store-marketplace' ); ?></a></p>
				<?php else : ?>
					<?php bs_store_template_part( 'marketplace-seller-' . $args['section'], $args ); ?>
				<?php endif; ?>
			</div>
		</div>
	<?php endif; ?>
</div>
