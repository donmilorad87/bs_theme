<?php
/**
 * One product in a list: image, name, price, flags, availability and add to cart (products without combinations)
 * or a link to choose options.
 *
 * Override: copy to blazing-sun/bs-store/product-card.php in your theme. $args: a card from ProductPresenter::card().
 *
 * @package BlazingSun\Store
 */

defined( 'ABSPATH' ) || exit;

$bs_store_card = $args;
?>
<li class="bs-store-card">
	<article class="bs-store-card__inner">
		<a class="bs-store-card__image" href="<?php echo esc_url( $bs_store_card['url'] ); ?>" tabindex="-1" aria-hidden="true">
			<?php bs_store_image( (int) $bs_store_card['image'], 'home', '' ); ?>
		</a>
		<p class="bs-store-card__flags">
			<?php if ( $bs_store_card['is_new'] ) : ?>
				<span class="bs-store-badge bs-store-badge--new"><?php esc_html_e( 'New', 'bs-store' ); ?></span>
			<?php endif; ?>
			<?php if ( $bs_store_card['on_sale'] ) : ?>
				<span class="bs-store-badge bs-store-badge--sale"><?php esc_html_e( 'On sale!', 'bs-store' ); ?></span>
			<?php endif; ?>
		</p>
		<h3 class="bs-store-card__name"><a href="<?php echo esc_url( $bs_store_card['url'] ); ?>"><?php echo esc_html( wp_strip_all_tags( $bs_store_card['name'] ) ); ?></a></h3>
		<?php bs_store_template_part( 'price', $bs_store_card ); ?>
		<?php if ( 'out_of_stock' === $bs_store_card['availability']['state'] ) : ?>
			<p class="bs-store-availability bs-store-availability--out_of_stock"><?php esc_html_e( 'Out of stock', 'bs-store' ); ?></p>
		<?php endif; ?>
		<?php if ( $bs_store_card['can_add'] ) : ?>
			<?php
			bs_store_template_part(
				'add-to-cart',
				array(
					'id'               => $bs_store_card['id'],
					'combination'      => 0,
					'minimal_quantity' => $bs_store_card['minimal_quantity'],
					'quantity_field'   => false,
					'id_prefix'        => 'bs-store-card',
				)
			);
			?>
		<?php elseif ( ! empty( $bs_store_card['options_button'] ) && $bs_store_card['availability']['orderable'] ) : ?>
			<a class="bs-store-button bs-store-button--secondary" href="<?php echo esc_url( $bs_store_card['url'] ); ?>">
				<?php esc_html_e( 'Choose options', 'bs-store' ); ?><span class="screen-reader-text"> <?php echo esc_html( wp_strip_all_tags( $bs_store_card['name'] ) ); ?></span>
			</a>
		<?php endif; ?>
	</article>
</li>
