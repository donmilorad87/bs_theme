<?php
/**
 * Our stores: map (when the shop set a Google Maps API key and the list is not simplified) and one card per store.
 *
 * Override: copy to blazing-sun/bs-store/stores.php in your theme. $args: title, stores (name, lines, phone, fax, email,
 * hours (day, hours), image, note), map (key, lat, lng, icon, markers) or null.
 *
 * @package BlazingSun\Store
 */

defined( 'ABSPATH' ) || exit;

$bs_store_map = $args['map'];
?>
<div class="bs-store-stores">
	<h1 class="bs-store-title"><?php echo esc_html( $args['title'] ); ?></h1>

	<?php if ( null !== $bs_store_map && array() !== $bs_store_map['markers'] ) : ?>
		<div class="bs-store-stores__map" id="bs-store-stores-map" role="region" aria-label="<?php esc_attr_e( 'Map of our stores', 'bs-store' ); ?>"
			data-bs-store-map="<?php echo esc_attr( (string) wp_json_encode( $bs_store_map ) ); ?>"></div>
	<?php endif; ?>

	<ul class="bs-store-stores__list">
		<?php foreach ( $args['stores'] as $bs_store_store ) : ?>
			<li class="bs-store-stores__item">
				<?php if ( $bs_store_store['image'] > 0 ) : ?>
					<?php bs_store_image( (int) $bs_store_store['image'], 'medium', '' ); ?>
				<?php endif; ?>
				<h2 class="bs-store-stores__name"><?php echo esc_html( wp_strip_all_tags( $bs_store_store['name'] ) ); ?></h2>
				<address>
					<?php echo wp_kses( implode( '<br>', array_map( 'esc_html', $bs_store_store['lines'] ) ), array( 'br' => array() ) ); ?>
				</address>
				<?php if ( '' !== $bs_store_store['phone'] ) : ?>
					<p><?php esc_html_e( 'Phone:', 'bs-store' ); ?> <a href="<?php echo esc_url( 'tel:' . preg_replace( '/[^0-9+]/', '', $bs_store_store['phone'] ) ); ?>"><?php echo esc_html( $bs_store_store['phone'] ); ?></a></p>
				<?php endif; ?>
				<?php if ( '' !== $bs_store_store['fax'] ) : ?>
					<p><?php esc_html_e( 'Fax:', 'bs-store' ); ?> <?php echo esc_html( $bs_store_store['fax'] ); ?></p>
				<?php endif; ?>
				<?php if ( is_email( $bs_store_store['email'] ) ) : ?>
					<p><a href="<?php echo esc_url( 'mailto:' . $bs_store_store['email'] ); ?>"><?php echo esc_html( $bs_store_store['email'] ); ?></a></p>
				<?php endif; ?>
				<?php if ( array() !== $bs_store_store['hours'] ) : ?>
					<table class="bs-store-table bs-store-stores__hours">
						<caption><?php esc_html_e( 'Opening hours', 'bs-store' ); ?></caption>
						<tbody>
							<?php foreach ( $bs_store_store['hours'] as $bs_store_day ) : ?>
								<tr><th scope="row"><?php echo esc_html( $bs_store_day['day'] ); ?></th><td><?php echo esc_html( $bs_store_day['hours'] ); ?></td></tr>
							<?php endforeach; ?>
						</tbody>
					</table>
				<?php endif; ?>
				<?php if ( '' !== trim( wp_strip_all_tags( $bs_store_store['note'] ) ) ) : ?>
					<div class="bs-store-stores__note"><?php echo wp_kses_post( $bs_store_store['note'] ); ?></div>
				<?php endif; ?>
			</li>
		<?php endforeach; ?>
	</ul>
</div>
