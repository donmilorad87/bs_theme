<?php
/**
 * "My account": the account menu and one section (account-content.php). Shown only without the theme's profile
 * page; with it, these pages are sections of the profile.
 *
 * Override: copy to blazing-sun/bs-store/account.php in your theme. $args: see Service\AccountPages::view().
 *
 * @package BlazingSun\Store
 */

defined( 'ABSPATH' ) || exit;
?>
<div class="bs-store-account">
	<h1 class="bs-store-title" tabindex="-1"><?php echo esc_html( $args['title'] ); ?></h1>
	<div class="bs-store-account__layout">
		<nav class="bs-store-account__menu" aria-label="<?php esc_attr_e( 'My account', 'bs-store' ); ?>">
			<ul>
				<?php foreach ( $args['menu'] as $bs_store_item ) : ?>
					<li><a href="<?php echo esc_url( $bs_store_item['url'] ); ?>"<?php echo $bs_store_item['current'] ? ' aria-current="page"' : ''; ?>><?php echo esc_html( $bs_store_item['label'] ); ?></a></li>
				<?php endforeach; ?>
				<?php if ( '' !== $args['profile'] ) : ?>
					<li><a href="<?php echo esc_url( $args['profile'] ); ?>"><?php esc_html_e( 'Email and password', 'bs-store' ); ?></a></li>
				<?php endif; ?>
			</ul>
		</nav>
		<div class="bs-store-account__content">
			<?php bs_store_template_part( 'account-content', $args ); ?>
		</div>
	</div>
</div>
