<?php
/**
 * Finds store addresses that several pages share (thirty bees' Preferences → SEO & URLs → Duplicate URLs).
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Service;

/**
 * Pure: the caller passes the rows and the URL patterns; every page's path below the store base is built the way
 * StoreLinks builds it, and pages with the same path (letter case ignored, as the database compares) are grouped.
 * Within a group the page the router serves comes first: fixed pages, then StoreRouter::ORDER, then WordPress
 * pages (the store's rewrite rules come before WordPress', so those are never reached).
 */
final class DuplicateUrlFinder {

	/** Who wins an address, first to last. */
	public const PRIORITY = array( 'page', 'category', 'product', 'manufacturer', 'supplier', 'wp_page' );

	/** Deepest category chain followed (also stops a broken tree that loops). */
	private const MAX_DEPTH = 50;

	/**
	 * Groups of pages sharing an address.
	 *
	 * @param array<string,mixed>  $data  categories (id_category, id_parent, level_depth, name, link_rewrite), products
	 *                                    (id_product, name, link_rewrite, id_category_default, reference, ean13,
	 *                                    id_manufacturer, id_supplier), manufacturer / supplier (id, name),
	 *                                    pages (path => route), wp_pages (WordPress pages: id, name, path below the base).
	 * @param array<string,string> $rules Route => URL pattern (BS_ROUTE_<route>_rule).
	 * @return array<int,array<int,array{entity:string,id:int,name:string,path:string}>> Groups of two or more, the page shown first.
	 */
	public static function find( array $data, array $rules ): array {
		$by_path = array();
		foreach ( self::pages( $data, $rules ) as $page ) {
			$by_path[ mb_strtolower( $page['path'] ) ][] = $page;
		}
		$rank   = array_flip( self::PRIORITY );
		$groups = array();
		foreach ( $by_path as $pages ) {
			if ( count( $pages ) < 2 ) {
				continue;
			}
			usort( $pages, static fn( array $a, array $b ): int => array( $rank[ $a['entity'] ], $a['id'] ) <=> array( $rank[ $b['entity'] ], $b['id'] ) );
			$groups[] = $pages;
		}

		return $groups;
	}

	/**
	 * Every page with its path.
	 *
	 * @param array<string,mixed>  $data  See find().
	 * @param array<string,string> $rules See find().
	 * @return array<int,array{entity:string,id:int,name:string,path:string}>
	 */
	private static function pages( array $data, array $rules ): array {
		$categories = array();
		foreach ( (array) ( $data['categories'] ?? array() ) as $row ) {
			$categories[ (int) $row['id_category'] ] = $row;
		}
		$brands = array();
		$pages  = array();
		foreach ( array( 'manufacturer', 'supplier' ) as $kind ) {
			foreach ( (array) ( $data[ $kind ] ?? array() ) as $row ) {
				$brands[ $kind ][ (int) $row['id'] ] = sanitize_title( (string) $row['name'] );
				$pages[]                             = self::page( $kind, (int) $row['id'], (string) $row['name'], self::path( $kind, $rules, array( 'rewrite' => $brands[ $kind ][ (int) $row['id'] ] ), (int) $row['id'] ) );
			}
		}
		foreach ( $categories as $id => $row ) {
			if ( (int) $row['level_depth'] > 1 ) {
				$values  = array(
					'rewrite'    => (string) $row['link_rewrite'],
					'categories' => self::chain_path( $categories, (int) $row['id_parent'] ),
				);
				$pages[] = self::page( 'category', $id, (string) $row['name'], self::path( 'category', $rules, $values, $id ) );
			}
		}
		foreach ( (array) ( $data['products'] ?? array() ) as $row ) {
			$id      = (int) $row['id_product'];
			$pages[] = self::page( 'product', $id, (string) $row['name'], self::path( 'product', $rules, self::product_values( $row, $categories, $brands ), $id ) );
		}
		foreach ( (array) ( $data['pages'] ?? array() ) as $path => $route ) {
			$pages[] = self::page( 'page', 0, (string) $route, (string) $path );
		}
		foreach ( (array) ( $data['wp_pages'] ?? array() ) as $row ) {
			$pages[] = self::page( 'wp_page', (int) $row['id'], (string) $row['name'], (string) $row['path'] );
		}

		return $pages;
	}

	/**
	 * Keywords of a product URL (as StoreLinks::product_keywords()).
	 *
	 * @param array<string,mixed>                $row        Product row.
	 * @param array<int,array<string,mixed>>     $categories Categories by id.
	 * @param array<string,array<int,string>>    $brands     Kind => id => slug.
	 * @return array<string,string>
	 */
	private static function product_values( array $row, array $categories, array $brands ): array {
		$default  = (int) $row['id_category_default'];
		$category = $categories[ $default ] ?? null;

		return array(
			'rewrite'      => (string) $row['link_rewrite'],
			'ean13'        => (string) $row['ean13'],
			'reference'    => sanitize_title( (string) $row['reference'] ),
			'category'     => null !== $category && (int) $category['level_depth'] > 1 ? (string) $category['link_rewrite'] : '',
			'categories'   => self::chain_path( $categories, $default ),
			'manufacturer' => $brands['manufacturer'][ (int) $row['id_manufacturer'] ] ?? '',
			'supplier'     => $brands['supplier'][ (int) $row['id_supplier'] ] ?? '',
		);
	}

	/**
	 * "shoes/boots" for a category and its parents, without Root and Home.
	 *
	 * @param array<int,array<string,mixed>> $categories Categories by id.
	 * @param int                            $id         Last category of the chain.
	 */
	private static function chain_path( array $categories, int $id ): string {
		$parts = array();
		for ( $depth = 0; $depth < self::MAX_DEPTH && isset( $categories[ $id ] ); $depth++ ) {
			$row = $categories[ $id ];
			if ( (int) $row['level_depth'] > 1 ) {
				array_unshift( $parts, (string) $row['link_rewrite'] );
			}
			$id = (int) $row['id_parent'];
		}

		return implode( '/', $parts );
	}

	/**
	 * Path of a page from its route's pattern; the seeded pattern when the saved one is not valid.
	 *
	 * @param string               $route  Route.
	 * @param array<string,string> $rules  Patterns.
	 * @param array<string,string> $values Keywords.
	 * @param int                  $id     Id keyword.
	 */
	private static function path( string $route, array $rules, array $values, int $id ): string {
		$rule = (string) ( $rules[ $route ] ?? '' );
		if ( ! RouteRules::is_valid( $route, $rule ) ) {
			$rule = 'product' === $route ? '{categories:/}{rewrite}' : '{rewrite}';
		}

		return rawurldecode( trim( RouteRules::build( $rule, $values + array( 'id' => (string) $id ) ), '/' ) );
	}

	/**
	 * One report row.
	 *
	 * @param string $entity Entity.
	 * @param int    $id     Id.
	 * @param string $name   Name.
	 * @param string $path   Path below the store base.
	 * @return array{entity:string,id:int,name:string,path:string}
	 */
	private static function page( string $entity, int $id, string $name, string $path ): array {
		return array(
			'entity' => $entity,
			'id'     => $id,
			'name'   => $name,
			'path'   => trim( $path, '/' ),
		);
	}
}
