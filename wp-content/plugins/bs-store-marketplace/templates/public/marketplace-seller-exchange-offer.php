<?php
/**
 * Offer form: one of the seller's own products for a product of another seller, with the price difference.
 *
 * Override: copy to blazing-sun/bs-store/marketplace-seller-exchange-offer.php in your theme.
 * $args: see marketplace-seller.php, plus enabled, may_sell, theirs (ExchangeCatalog::item()), their_shop,
 * their_variants (id => label), choices (id => {name, variants}), choice_prices (id => price), id_product.
 *
 * @package BlazingSun\StoreMarketplace
 */

use BlazingSun\StoreMarketplace\Controller\SellerFormsController;

defined( 'ABSPATH' ) || exit;

$bs_store_mp_errors = (array) $args['form']['errors'];
$bs_store_mp_values = (array) $args['form']['values'];
$bs_store_mp_mine   = array( '' => __( 'Choose one of your products', 'bs-store-marketplace' ) );
foreach ( $args['choices'] as $bs_store_mp_id => $bs_store_mp_choice ) {
	$bs_store_mp_price = $args['choice_prices'][ $bs_store_mp_id ] ?? '';
	if ( array() === $bs_store_mp_choice['variants'] ) {
		/* translators: 1: product name, 2: price. */
		$bs_store_mp_mine[ $bs_store_mp_id . ':0' ] = sprintf( __( '%1$s (%2$s)', 'bs-store-marketplace' ), $bs_store_mp_choice['name'], $bs_store_mp_price );
		continue;
	}
	foreach ( $bs_store_mp_choice['variants'] as $bs_store_mp_ipa => $bs_store_mp_variant ) {
		/* translators: 1: product name, 2: variant, 3: price of the product. */
		$bs_store_mp_mine[ $bs_store_mp_id . ':' . $bs_store_mp_ipa ] = sprintf( __( '%1$s – %2$s (%3$s)', 'bs-store-marketplace' ), $bs_store_mp_choice['name'], $bs_store_mp_variant, $bs_store_mp_price );
	}
}
?>
<p><a href="<?php echo esc_url( bs_store_links()->page( 'seller/exchanges' ) ); ?>"><?php esc_html_e( 'Back to the exchanges', 'bs-store-marketplace' ); ?></a></p>
<?php if ( ! $args['enabled'] ) : ?>
	<p class="bs-store-empty"><?php esc_html_e( 'Exchanges are switched off by the shop.', 'bs-store-marketplace' ); ?></p>
<?php elseif ( ! $args['may_sell'] ) : ?>
	<p class="bs-store-empty"><?php esc_html_e( 'You can offer exchanges once your shop is open.', 'bs-store-marketplace' ); ?></p>
<?php elseif ( array() === $args['choices'] ) : ?>
	<p class="bs-store-empty"><?php esc_html_e( 'You need at least one product for sale in your shop to offer an exchange.', 'bs-store-marketplace' ); ?> <a href="<?php echo esc_url( bs_store_links()->page( 'seller/product' ) ); ?>"><?php esc_html_e( 'Add a product', 'bs-store-marketplace' ); ?></a></p>
<?php else : ?>
	<div class="bs-mp-swap__item bs-mp-offer-target">
		<span class="bs-mp-tile__label"><?php esc_html_e( 'You ask for', 'bs-store-marketplace' ); ?></span>
		<?php if ( '' !== $args['theirs']['image'] ) : ?>
			<img class="bs-mp-swap__image" src="<?php echo esc_url( $args['theirs']['image'] ); ?>" alt="" width="96" height="96" loading="lazy">
		<?php endif; ?>
		<a href="<?php echo esc_url( $args['theirs']['url'] ); ?>"><strong><?php echo esc_html( $args['theirs']['name'] ); ?></strong></a>
		<?php /* translators: 1: price, 2: shop name. */ ?>
		<span class="bs-mp-tile__label"><?php echo esc_html( sprintf( __( 'Price in the shop now: %1$s · sold by %2$s', 'bs-store-marketplace' ), $args['theirs']['price_formatted'], $args['their_shop'] ) ); ?></span>
	</div>
	<form method="post" class="bs-store-form bs-mp-form" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
		<input type="hidden" name="action" value="bs_store_mp_exchange_propose">
		<input type="hidden" name="id_product" value="<?php echo esc_attr( (string) $args['id_product'] ); ?>">
		<?php wp_nonce_field( SellerFormsController::NONCE ); ?>
		<fieldset class="bs-mp-form__group">
			<legend><?php esc_html_e( 'Your offer', 'bs-store-marketplace' ); ?></legend>
			<?php
			if ( array() !== $args['their_variants'] ) {
				bs_store_template_part(
					'field',
					array(
						'name'     => 'id_product_attribute',
						'id'       => 'bs-mp-offer-variant',
						'label'    => __( 'Variant you want', 'bs-store-marketplace' ),
						'type'     => 'select',
						'options'  => $args['their_variants'],
						'value'    => (string) ( $bs_store_mp_values['id_product_attribute'] ?? '' ),
						'error'    => (string) ( $bs_store_mp_errors['id_product_attribute'] ?? '' ),
						'required' => true,
					)
				);
			}
			bs_store_template_part(
				'field',
				array(
					'name'      => 'my_choice',
					'id'        => 'bs-mp-offer-mine',
					'label'     => __( 'Your product you give for it', 'bs-store-marketplace' ),
					'type'      => 'select',
					'options'   => $bs_store_mp_mine,
					'value'     => (string) ( $bs_store_mp_values['my_choice'] ?? '' ),
					'error'     => (string) ( $bs_store_mp_errors['my_product'] ?? $bs_store_mp_errors['my_product_attribute'] ?? '' ),
					'error_key' => 'my_product',
					'help'      => __( 'One piece of each product is exchanged. The prices are a hint for the difference.', 'bs-store-marketplace' ),
					'required'  => true,
				)
			);
			bs_store_template_part(
				'marketplace-exchange-offer-fields',
				array(
					'prefix' => 'bs-mp-offer',
					'payer'  => (string) ( $bs_store_mp_values['payer'] ?? 'me' ),
					'amount' => (string) ( $bs_store_mp_values['amount'] ?? '' ),
					'error'  => (string) ( $bs_store_mp_errors['amount'] ?? '' ),
				)
			);
			?>
			<p><button type="submit" class="bs-store-button"><?php esc_html_e( 'Send the offer', 'bs-store-marketplace' ); ?></button></p>
		</fieldset>
	</form>
<?php endif; ?>
