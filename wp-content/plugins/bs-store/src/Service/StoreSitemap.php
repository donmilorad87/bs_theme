<?php
/**
 * Store addresses for the theme's sitemap: store home, categories, products, brands and suppliers.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Service;

use DateTimeImmutable;
use DateTimeZone;
use Exception;

/**
 * Cart, checkout and account pages are left out (they are personal and noindex). The repositories must already be
 * limited to the visitors' group, so the sitemap lists what an anonymous visitor can open.
 */
final class StoreSitemap {

	/** Sitemap type the theme lists as store-<language>.xml. */
	public const TYPE = 'store';

	/**
	 * Constructor.
	 *
	 * @param StoreLinks        $links    Store URLs (in the default language).
	 * @param ProductRepository $products Products.
	 * @param CatalogRepository $catalog  Categories, brands, suppliers.
	 */
	public function __construct(
		private readonly StoreLinks $links,
		private readonly ProductRepository $products,
		private readonly CatalogRepository $catalog
	) {}

	/**
	 * Every store address, products with their change date.
	 *
	 * shortcut: one product read per URL (StoreLinks::product); batch it if a shop has many thousands of products.
	 *
	 * @param int      $limit  Most addresses.
	 * @param bool     $brands Brand and supplier pages are shown (BS_DISPLAY_SUPPLIERS).
	 * @param string[] $extra  More pages (our stores, best sellers) when the shop shows them.
	 * @return array<int,array{loc:string,lastmod?:string}>
	 */
	public function urls( int $limit, bool $brands = true, array $extra = array() ): array {
		$pages = array_merge( array( $this->links->home() ), $extra );
		foreach ( $this->catalog->category_page_ids() as $id ) {
			$pages[] = $this->links->category( $id );
		}
		foreach ( $brands ? array( 'manufacturer', 'supplier' ) : array() as $kind ) {
			foreach ( $this->catalog->brands( $kind ) as $row ) {
				$pages[] = $this->links->{$kind}( (int) $row[ 'id_' . $kind ] );
			}
		}
		$urls = array_map( static fn( string $loc ): array => array( 'loc' => $loc ), array_values( array_unique( array_filter( $pages ) ) ) );
		foreach ( $this->products->catalog_rows( max( 0, $limit - count( $urls ) ) ) as $row ) {
			$loc     = $this->links->product( $row['id_product'] );
			$lastmod = self::lastmod( $row['date_upd'], wp_timezone() );
			if ( '' !== $loc ) {
				$urls[] = array( 'loc' => $loc ) + ( '' === $lastmod ? array() : array( 'lastmod' => $lastmod ) );
			}
		}

		return array_slice( $urls, 0, $limit );
	}

	/**
	 * A database date ("Y-m-d H:i:s", site time) in W3C form; '' for a zero or broken date.
	 *
	 * @param string       $date Date.
	 * @param DateTimeZone $zone Site time zone.
	 */
	public static function lastmod( string $date, DateTimeZone $zone ): string {
		if ( 1 !== preg_match( '/^[1-9]\d{3}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/', $date ) ) {
			return '';
		}
		try {
			return ( new DateTimeImmutable( $date, $zone ) )->format( DATE_W3C );
		} catch ( Exception $e ) {
			return '';
		}
	}

	/**
	 * Addresses moved from one language root to another; addresses outside the first root are dropped.
	 *
	 * @param array<int,array{loc:string,lastmod?:string}> $urls Addresses.
	 * @param string                                        $from Root they start with.
	 * @param string                                        $to   Root of the language wanted.
	 * @return array<int,array{loc:string,lastmod?:string}>
	 */
	public static function localize( array $urls, string $from, string $to ): array {
		$out = array();
		foreach ( $urls as $url ) {
			$moved = StoreLinks::alternates( $url['loc'], $from, array( 'to' => $to ) );
			if ( isset( $moved['to'] ) ) {
				$out[] = array( 'loc' => $moved['to'] ) + $url;
			}
		}

		return $out;
	}
}
