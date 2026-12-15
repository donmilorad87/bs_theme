<?php
/**
 * Cleans the settings of a store block (they come from post content, so anyone who can edit a page wrote them).
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Blocks;

use BlazingSun\Store\Service\StorefrontPages;

/**
 * Every attribute any store block has, with its allowed values; unknown keys are dropped.
 */
final class BlockAttributes {

	/** Most products in a hand-picked list. */
	public const MAX_PRODUCTS = 48;

	/** Product grid sources: the page's own list, Home category, a chosen category, new, on sale, hand-picked. */
	public const SOURCES = array( 'current', 'featured', 'category', 'new', 'sale', 'manual' );

	/**
	 * Clean attributes with defaults for what is missing.
	 *
	 * @param array<string,mixed> $raw Attributes of the block.
	 * @return array{source:string,category:int,products:int[],columns:int,perPage:int,order:string,pagination:bool,tabs:bool,availability:bool,heading:string,kind:string,sample:int}
	 */
	public static function clean( array $raw ): array {
		$source = (string) ( $raw['source'] ?? '' );
		$order  = (string) ( $raw['order'] ?? '' );

		return array(
			'source'       => in_array( $source, self::SOURCES, true ) ? $source : 'current',
			'category'     => absint( $raw['category'] ?? 0 ),
			'products'     => self::ids( $raw['products'] ?? array() ),
			'columns'      => self::between( $raw['columns'] ?? 4, 1, 6 ),
			'perPage'      => self::between( $raw['perPage'] ?? 8, 1, 48 ),
			'order'        => in_array( $order, StorefrontPages::SORTS, true ) ? $order : '',
			'pagination'   => (bool) ( $raw['pagination'] ?? true ),
			'tabs'         => (bool) ( $raw['tabs'] ?? true ),
			'availability' => (bool) ( $raw['availability'] ?? true ),
			'heading'      => mb_substr( sanitize_text_field( (string) ( $raw['heading'] ?? '' ) ), 0, 120 ),
			'kind'         => 'supplier' === ( $raw['kind'] ?? '' ) ? 'supplier' : 'manufacturer',
			'sample'       => absint( $raw['sample'] ?? 0 ),
		);
	}

	/**
	 * Whole number within bounds.
	 *
	 * @param mixed $value Value.
	 * @param int   $min   Lowest.
	 * @param int   $max   Highest.
	 */
	private static function between( $value, int $min, int $max ): int {
		return max( $min, min( $max, (int) $value ) );
	}

	/**
	 * Product ids: positive, once each, at most MAX_PRODUCTS.
	 *
	 * @param mixed $value List.
	 * @return int[]
	 */
	private static function ids( $value ): array {
		$ids = is_array( $value ) ? array_map( 'absint', $value ) : array();

		return array_slice( array_values( array_unique( array_filter( $ids ) ) ), 0, self::MAX_PRODUCTS );
	}
}
