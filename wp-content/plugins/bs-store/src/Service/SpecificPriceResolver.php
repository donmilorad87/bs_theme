<?php
/**
 * Picks the specific price that applies, the way thirty bees does (SpecificPrice::getSpecificPrice).
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Service;

/**
 * Pure. Rows are bs_store_specific_price rows of one product (id_product of the product or 0).
 *
 * A row matches when each of shop, currency, country, group, customer, combination and cart is 0 or the context's value,
 * the current time is inside its dates and its from_quantity is reached. Among the matches the order is:
 * cart rows, combination rows, highest from_quantity, rows typed in by hand before catalog-rule rows, highest score,
 * latest end, latest start. The score adds 2, 4, 8, … for each field equal to the context, the first field of the
 * priority order weighing most.
 */
final class SpecificPriceResolver {

	/** Default of BS_SPECIFIC_PRICE_PRIORITIES. */
	public const DEFAULT_PRIORITIES = 'id_shop;id_currency;id_country;id_group';

	public const QUANTITY_DISCOUNT = 'quantity_discount';

	/** Fields of the priority order, in thirty bees' completion order. */
	private const PRIORITY_FIELDS = array( 'id_shop', 'id_currency', 'id_country', 'id_group' );

	/** Columns compared with the context: column => PriceContext property. */
	private const CONTEXT_FIELDS = array(
		'id_shop'     => 'id_shop',
		'id_currency' => 'id_currency',
		'id_country'  => 'id_country',
		'id_group'    => 'id_group',
		'id_customer' => 'id_customer',
	);

	/**
	 * The specific price that applies, or null.
	 *
	 * @param array<int,array<string,mixed>> $rows                 Specific prices of the product.
	 * @param int                            $id_product           Product.
	 * @param int                            $id_product_attribute Combination, 0 for the product itself.
	 * @param int                            $quantity             Quantity being bought.
	 * @param PriceContext                   $context              Context.
	 * @param string                         $product_priority     The product's own priority order ('' = the store's).
	 * @return array<string,mixed>|null
	 */
	public function resolve( array $rows, int $id_product, int $id_product_attribute, int $quantity, PriceContext $context, string $product_priority = '' ): ?array {
		$priorities = self::priorities( '' !== $product_priority ? $product_priority : $context->priorities );
		$counted    = $context->qty_discount_on_combination || 0 === $context->id_cart || 0 === $context->cart_quantity ? $quantity : max( 1, $context->cart_quantity );
		if ( $counted > 1 && $this->quantity_discounts_disabled( $rows, $id_product, $id_product_attribute, $context, $priorities ) ) {
			$counted = 1;
		}

		$matches = array();
		foreach ( $rows as $row ) {
			if ( $this->matches( $row, $id_product, $id_product_attribute, $context->id_cart, $context ) && self::from_quantity( $row ) <= $counted ) {
				$matches[] = $row + array( 'score' => self::score( $row, $context, $priorities ) );
			}
		}
		usort(
			$matches,
			static fn( array $a, array $b ): int => array( (int) $b['id_cart'], (int) $b['id_product_attribute'], (int) $b['from_quantity'], (int) $a['id_specific_price_rule'], $b['score'], (string) $b['to'], (string) $b['from'] )
				<=> array( (int) $a['id_cart'], (int) $a['id_product_attribute'], (int) $a['from_quantity'], (int) $b['id_specific_price_rule'], $a['score'], (string) $a['to'], (string) $a['from'] )
		);

		return $matches[0] ?? null;
	}

	/**
	 * Quantity steps for the product page table: one row per combination and from_quantity above 1, lowest first.
	 *
	 * @param array<int,array<string,mixed>> $rows                 Specific prices of the product.
	 * @param int                            $id_product           Product.
	 * @param int|null                       $id_product_attribute Combination; null lists every combination.
	 * @param PriceContext                   $context              Context (its cart is ignored, as in thirty bees).
	 * @param string                         $product_priority     The product's own priority order ('' = the store's).
	 * @return array<int,array<string,mixed>>
	 */
	public function quantity_discounts( array $rows, int $id_product, ?int $id_product_attribute, PriceContext $context, string $product_priority = '' ): array {
		$priorities = self::priorities( '' !== $product_priority ? $product_priority : $context->priorities );
		if ( $this->quantity_discounts_disabled( $rows, $id_product, (int) $id_product_attribute, $context, $priorities ) ) {
			return array();
		}
		$matches = array();
		foreach ( $rows as $row ) {
			if ( $this->matches( $row, $id_product, $id_product_attribute, 0, $context ) ) {
				$matches[] = $row + array( 'score' => self::score( $row, $context, $priorities ) );
			}
		}
		usort(
			$matches,
			static fn( array $a, array $b ): int => array( (int) $a['from_quantity'], (int) $a['id_specific_price_rule'], $b['score'], (string) $b['to'], (string) $b['from'] )
				<=> array( (int) $b['from_quantity'], (int) $b['id_specific_price_rule'], $a['score'], (string) $a['to'], (string) $a['from'] )
		);

		$steps = array();
		foreach ( $matches as $row ) {
			$key = (int) $row['id_product_attribute'] . '-' . (int) $row['from_quantity'];
			if ( ! isset( $steps[ $key ] ) && (int) $row['from_quantity'] > 1 ) {
				$steps[ $key ] = $row;
			}
		}

		return array_values( $steps );
	}

	/**
	 * Priority order completed like thirty bees: unknown names dropped, quantity_discount and id_customer put first and
	 * the shop, currency, country and group fields added at the end when missing.
	 *
	 * @param string $priority Names separated by ';'.
	 * @return string[]
	 */
	public static function priorities( string $priority ): array {
		$allowed = array_merge( array( self::QUANTITY_DISCOUNT, 'id_customer' ), self::PRIORITY_FIELDS );
		$list    = array_values( array_intersect( array_unique( explode( ';', $priority ) ), $allowed ) );
		foreach ( array( 'id_customer', self::QUANTITY_DISCOUNT ) as $first ) {
			if ( ! in_array( $first, $list, true ) ) {
				array_unshift( $list, $first );
			}
		}

		return array_values( array_unique( array_merge( $list, self::PRIORITY_FIELDS ) ) );
	}

	/**
	 * Whether a row applies to the context, leaving its quantity aside.
	 *
	 * @param array<string,mixed> $row                  Specific price.
	 * @param int                 $id_product           Product.
	 * @param int|null            $id_product_attribute Combination; null accepts every combination.
	 * @param int                 $id_cart              Cart, 0 for none.
	 * @param PriceContext        $context              Context.
	 */
	private function matches( array $row, int $id_product, ?int $id_product_attribute, int $id_cart, PriceContext $context ): bool {
		foreach ( self::CONTEXT_FIELDS as $column => $property ) {
			if ( ! in_array( (int) $row[ $column ], array( 0, $context->$property ), true ) ) {
				return false;
			}
		}
		if ( null !== $id_product_attribute && ! in_array( (int) $row['id_product_attribute'], array( 0, $id_product_attribute ), true ) ) {
			return false;
		}

		return in_array( (int) $row['id_product'], array( 0, $id_product ), true )
			&& in_array( (int) $row['id_cart'], array( 0, $id_cart ), true )
			&& self::current( $row, $context->now );
	}

	/**
	 * Thirty bees' rule: with quantity_discount placed after other fields in the priority order, a running price for
	 * quantity 1 that matches one of those earlier fields switches quantity discounts off.
	 *
	 * @param array<int,array<string,mixed>> $rows                 Specific prices of the product.
	 * @param int                            $id_product           Product.
	 * @param int                            $id_product_attribute Combination, 0 for any.
	 * @param PriceContext                   $context              Context.
	 * @param string[]                       $priorities           Completed priority order.
	 */
	private function quantity_discounts_disabled( array $rows, int $id_product, int $id_product_attribute, PriceContext $context, array $priorities ): bool {
		$before = array_slice( $priorities, 0, (int) array_search( self::QUANTITY_DISCOUNT, $priorities, true ) );
		$fields = array();
		foreach ( $before as $field ) {
			if ( 0 !== $context->{self::CONTEXT_FIELDS[ $field ]} ) {
				$fields[ $field ] = $context->{self::CONTEXT_FIELDS[ $field ]};
			}
		}
		if ( array() === $fields ) {
			return false;
		}
		foreach ( $rows as $row ) {
			if ( 1 !== (int) $row['from_quantity'] || (int) $row['id_product'] !== $id_product || ! self::current( $row, $context->now ) ) {
				continue;
			}
			if ( $id_product_attribute > 0 && ! in_array( (int) $row['id_product_attribute'], array( 0, $id_product_attribute ), true ) ) {
				continue;
			}
			if ( array() !== array_intersect_assoc( array_map( 'intval', array_intersect_key( $row, $fields ) ), $fields ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Score of a row: 2^(n+1) for each field equal to the context, n counted from the end of the priority order.
	 *
	 * @param array<string,mixed> $row        Specific price.
	 * @param PriceContext        $context    Context.
	 * @param string[]            $priorities Completed priority order.
	 */
	private static function score( array $row, PriceContext $context, array $priorities ): int {
		$score = 0;
		foreach ( array_reverse( $priorities ) as $index => $field ) {
			if ( isset( self::CONTEXT_FIELDS[ $field ] ) && (int) $row[ $field ] === $context->{self::CONTEXT_FIELDS[ $field ]} ) {
				$score += 2 ** ( $index + 1 );
			}
		}

		return $score;
	}

	/**
	 * Quantity from which a row applies; 0 and 1 both mean "from the first one".
	 *
	 * @param array<string,mixed> $row Specific price.
	 */
	private static function from_quantity( array $row ): int {
		return max( 0, (int) $row['from_quantity'] > 1 ? (int) $row['from_quantity'] : 0 );
	}

	/**
	 * Whether the current time is inside the row's dates; an empty or zero date is open.
	 *
	 * @param array<string,mixed> $row Specific price.
	 * @param string              $now Y-m-d H:i:s.
	 */
	private static function current( array $row, string $now ): bool {
		$from = self::date( $row['from'] ?? null );
		$to   = self::date( $row['to'] ?? null );

		return ( '' === $from || $now >= $from ) && ( '' === $to || $now <= $to );
	}

	/**
	 * A stored date, '' when it is not set.
	 *
	 * @param mixed $value Column value.
	 */
	private static function date( $value ): string {
		$value = (string) $value;

		return '' === $value || str_starts_with( $value, '0000-00-00' ) ? '' : $value;
	}
}
