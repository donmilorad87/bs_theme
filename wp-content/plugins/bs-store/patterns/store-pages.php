<?php
/**
 * Default block layouts of the store pages (page => block markup). Used for new store pages and offered as block
 * patterns ("BS Store" in the inserter).
 *
 * @package BlazingSun\Store
 */

defined( 'ABSPATH' ) || exit;

$bs_store_block = static fn( string $name, array $attrs = array() ): string => '<!-- wp:bs-store/' . $name . ( array() === $attrs ? '' : ' ' . serialize_block_attributes( $attrs ) ) . ' /-->' . "\n";
$bs_store_group = static fn( string $class_name, string $inner ): string => '<!-- wp:group ' . serialize_block_attributes( array( 'className' => $class_name ) ) . " -->\n<div class=\"wp-block-group " . esc_attr( $class_name ) . "\">\n" . $inner . "</div>\n<!-- /wp:group -->\n";

return array(
	'store'    => $bs_store_block( 'store-breadcrumb' )
		. $bs_store_block( 'store-search' )
		. $bs_store_block( 'store-heading' )
		. $bs_store_block( 'store-categories' )
		. $bs_store_block( 'store-products', array( 'heading' => __( 'Featured products', 'bs-store' ) ) )
		. $bs_store_block(
			'store-products',
			array(
				'source'  => 'new',
				'heading' => __( 'New products', 'bs-store' ),
			)
		),
	'category' => $bs_store_block( 'store-breadcrumb' )
		. $bs_store_block( 'store-heading' )
		. $bs_store_group(
			'bs-store-layout',
			$bs_store_group( 'bs-store-layout__aside', $bs_store_block( 'store-categories', array( 'heading' => __( 'Subcategories', 'bs-store' ) ) ) )
			. $bs_store_group( 'bs-store-layout__main', $bs_store_block( 'store-sort' ) . $bs_store_block( 'store-products', array( 'columns' => 3 ) ) )
		),
	'product'  => $bs_store_block( 'store-breadcrumb' )
		. $bs_store_group(
			'bs-store-product__top',
			$bs_store_block( 'product-gallery' )
			. $bs_store_group( 'bs-store-product__summary', $bs_store_block( 'product-title' ) . $bs_store_block( 'product-summary' ) . $bs_store_block( 'product-price' ) . $bs_store_block( 'product-buy' ) )
		)
		. $bs_store_block( 'product-details' )
		. $bs_store_block( 'product-accessories' ),
	'cart'     => $bs_store_block( 'store-breadcrumb' ) . $bs_store_block( 'cart' ),
	'checkout' => $bs_store_block( 'store-breadcrumb' ) . $bs_store_block( 'checkout' ),
	'account'  => $bs_store_block( 'store-breadcrumb' ) . $bs_store_block( 'account' ),
);
