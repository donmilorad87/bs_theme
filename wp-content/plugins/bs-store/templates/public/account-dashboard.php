<?php
/**
 * "My account" overview.
 *
 * $args: see Service\AccountPages::view().
 *
 * @package BlazingSun\Store
 */

defined( 'ABSPATH' ) || exit;
?>
<p>
	<?php
	/* translators: %s: customer name. */
	echo esc_html( sprintf( __( 'Welcome, %s. Here you can follow your orders and manage your details.', 'bs-store' ), $args['name'] ) );
	?>
</p>
<ul class="bs-store-account__tiles">
	<?php foreach ( array_slice( $args['menu'], 1 ) as $bs_store_item ) : ?>
		<li><a class="bs-store-card-box" href="<?php echo esc_url( $bs_store_item['url'] ); ?>"><?php echo esc_html( $bs_store_item['label'] ); ?></a></li>
	<?php endforeach; ?>
</ul>
<?php if ( '' !== $args['profile'] ) : ?>
	<p><?php esc_html_e( 'Your email address, password and picture are changed on your profile page.', 'bs-store' ); ?> <a href="<?php echo esc_url( $args['profile'] ); ?>"><?php esc_html_e( 'Go to your profile', 'bs-store' ); ?></a></p>
<?php endif; ?>
