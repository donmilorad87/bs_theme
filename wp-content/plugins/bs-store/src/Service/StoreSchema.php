<?php
/**
 * Schema.org nodes of the store pages, added to the theme's JSON-LD graph.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Service;

/**
 * Pure builders: arrays in, graph nodes out.
 */
final class StoreSchema {

	private const AVAILABILITY = array(
		'in_stock'     => 'InStock',
		'last_items'   => 'LimitedAvailability',
		'backorder'    => 'BackOrder',
		'out_of_stock' => 'OutOfStock',
		'unavailable'  => 'Discontinued',
	);

	private const CONDITION = array(
		'new'         => 'NewCondition',
		'used'        => 'UsedCondition',
		'refurbished' => 'RefurbishedCondition',
	);

	/**
	 * BreadcrumbList node.
	 *
	 * @param string                                   $id    Node id.
	 * @param array<int,array{label:string,url:string}> $items Crumbs, first = site home; url '' for the current page.
	 * @return array<string,mixed>
	 */
	public static function breadcrumb_list( string $id, array $items ): array {
		$elements = array();
		foreach ( array_values( $items ) as $index => $item ) {
			$element = array(
				'@type'    => 'ListItem',
				'position' => $index + 1,
				'name'     => wp_strip_all_tags( $item['label'] ),
			);
			if ( '' !== $item['url'] ) {
				$element['item'] = array( '@id' => $item['url'] );
			}
			$elements[] = $element;
		}

		return array(
			'@type'           => 'BreadcrumbList',
			'@id'             => $id,
			'itemListElement' => $elements,
		);
	}

	/**
	 * ItemList node of the products shown on a list page.
	 *
	 * @param array<int,array<string,mixed>> $cards Product cards (url, name).
	 * @return array<string,mixed>
	 */
	public static function item_list( array $cards ): array {
		$elements = array();
		foreach ( array_values( $cards ) as $index => $card ) {
			$elements[] = array(
				'@type'    => 'ListItem',
				'position' => $index + 1,
				'url'      => (string) $card['url'],
				'name'     => wp_strip_all_tags( (string) $card['name'] ),
			);
		}

		return array(
			'@type'           => 'ItemList',
			'itemListElement' => $elements,
		);
	}

	/**
	 * Product node with its offer.
	 *
	 * @param array<string,mixed> $product url, name, description, sku, images (URLs), brand, condition, price, currency, state, show_price.
	 * @return array<string,mixed>
	 */
	public static function product( array $product ): array {
		$node = array_filter(
			array(
				'@type'       => 'Product',
				'@id'         => $product['url'] . '#product',
				'name'        => wp_strip_all_tags( (string) $product['name'] ),
				'description' => trim( wp_strip_all_tags( (string) ( $product['description'] ?? '' ) ) ),
				'sku'         => (string) ( $product['sku'] ?? '' ),
				'image'       => array_values( (array) ( $product['images'] ?? array() ) ),
				'url'         => (string) $product['url'],
			)
		);
		if ( '' !== (string) ( $product['brand'] ?? '' ) ) {
			$node['brand'] = array(
				'@type' => 'Brand',
				'name'  => wp_strip_all_tags( (string) $product['brand'] ),
			);
		}
		if ( ! empty( $product['show_price'] ) ) {
			$node['offers'] = array(
				'@type'         => 'Offer',
				'url'           => (string) $product['url'],
				'price'         => number_format( (float) $product['price'], 2, '.', '' ),
				'priceCurrency' => (string) $product['currency'],
				'availability'  => 'https://schema.org/' . ( self::AVAILABILITY[ $product['state'] ?? '' ] ?? 'InStock' ),
				'itemCondition' => 'https://schema.org/' . ( self::CONDITION[ $product['condition'] ?? '' ] ?? 'NewCondition' ),
			);
		}

		return $node;
	}
}
