<?php
/**
 * Shipping cost of a carrier for a cart, and the carriers a customer can choose from.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Service;

use BlazingSun\Store\Model\Carrier;

/**
 * Pure: no database, no hooks. Costs are without tax; the price engine adds the tax of the carrier's
 * id_tax_rules_group.
 *
 * Carrier (as returned by Model\Carrier::for_shipping()):
 *   id_carrier int, name string, active 0|1, is_free 0|1, shipping_method METHOD_*, range_behavior OUT_OF_RANGE_*,
 *   shipping_handling 0|1, max_width / max_height / max_depth int (0 = no limit), max_weight float (0 = no limit),
 *   position int, zones int[] (zones served), groups int[] (customer groups allowed),
 *   ranges list<{delimiter1: float, delimiter2: float, prices: array<int zone id, float>}>
 *   (from delimiter1 included to delimiter2 excluded; weight ranges or price ranges, following shipping_method).
 *
 * Cart:
 *   weight float (total weight), total float (products total after discounts, as the customer sees it),
 *   products list<{width, height, depth, weight}> (one entry per product line; optional),
 *   additional_shipping float (sum of the products' extra shipping cost × quantity; optional).
 *
 * Settings (all optional): handling float (BS_SHIPPING_HANDLING), free_price float (BS_SHIPPING_FREE_PRICE),
 *   free_weight float (BS_SHIPPING_FREE_WEIGHT), sort SORT_* (BS_CARRIER_DEFAULT_SORT),
 *   order ORDER_* (BS_CARRIER_DEFAULT_ORDER), default_method METHOD_WEIGHT|METHOD_PRICE (for carriers with METHOD_DEFAULT).
 */
final class ShippingCalculator {

	public const METHOD_DEFAULT = 0;
	public const METHOD_WEIGHT  = 1;
	public const METHOD_PRICE   = 2;
	public const METHOD_FREE    = 3;

	public const OUT_OF_RANGE_HIGHEST = 0;
	public const OUT_OF_RANGE_DISABLE = 1;

	public const SORT_BY_PRICE    = 0;
	public const SORT_BY_POSITION = 1;
	public const ORDER_ASC        = 0;
	public const ORDER_DESC       = 1;

	/**
	 * Constructor.
	 *
	 * @param array<string,int|float> $settings See the class description.
	 * @param array<int,array<string,mixed>> $carriers Carriers carriers_for() chooses from.
	 */
	public function __construct(
		private readonly array $settings = array(),
		private readonly array $carriers = array()
	) {}

	/**
	 * Calculator with the shop's settings and its active carriers.
	 *
	 * @param Configuration $config Store settings.
	 */
	public static function create( Configuration $config ): self {
		return new self(
			array(
				'handling'    => (float) $config->get( 'BS_SHIPPING_HANDLING', '0' ),
				'free_price'  => (float) $config->get( 'BS_SHIPPING_FREE_PRICE', '0' ),
				'free_weight' => (float) $config->get( 'BS_SHIPPING_FREE_WEIGHT', '0' ),
				'sort'        => (int) $config->get( 'BS_CARRIER_DEFAULT_SORT', '0' ),
				'order'       => (int) $config->get( 'BS_CARRIER_DEFAULT_ORDER', '0' ),
			),
			Carrier::for_shipping()
		);
	}

	/**
	 * Shipping cost without tax, or null when the carrier cannot deliver this cart to this zone.
	 *
	 * @param array<string,mixed> $carrier Carrier, see the class description.
	 * @param int                 $zone_id Zone of the delivery address.
	 * @param array<string,mixed> $cart    Cart, see the class description.
	 */
	public function cost( array $carrier, int $zone_id, array $cart ): ?float {
		if ( empty( $carrier['active'] ) || ! in_array( $zone_id, array_map( 'intval', $carrier['zones'] ?? array() ), true ) || ! $this->fits( $carrier, $cart ) ) {
			return null;
		}
		$method = $this->method( $carrier );
		if ( self::METHOD_FREE === $method ) {
			return 0.0;
		}

		$price = $this->range_price( $carrier, $zone_id, (float) ( self::METHOD_WEIGHT === $method ? $cart['weight'] : $cart['total'] ) );
		if ( null === $price ) {
			return null;
		}
		$free_price  = (float) ( $this->settings['free_price'] ?? 0 );
		$free_weight = (float) ( $this->settings['free_weight'] ?? 0 );
		if ( ( $free_price > 0 && (float) $cart['total'] >= $free_price ) || ( $free_weight > 0 && (float) $cart['weight'] >= $free_weight ) ) {
			return 0.0;
		}
		if ( ! empty( $carrier['shipping_handling'] ) ) {
			$price += (float) ( $this->settings['handling'] ?? 0 );
		}

		return round( $price + (float) ( $cart['additional_shipping'] ?? 0 ), 6 );
	}

	/**
	 * Carriers that can deliver the cart, each with its cost in `price`, sorted by the shop's settings.
	 *
	 * @param int                 $zone_id   Zone of the delivery address.
	 * @param int[]               $group_ids Customer groups of the customer (the visitor group for a guest).
	 * @param array<string,mixed> $cart      Cart, see the class description.
	 * @return array<int,array<string,mixed>>
	 */
	public function carriers_for( int $zone_id, array $group_ids, array $cart ): array {
		$available = array();
		foreach ( $this->carriers as $carrier ) {
			if ( array() === array_intersect( array_map( 'intval', $carrier['groups'] ?? array() ), array_map( 'intval', $group_ids ) ) ) {
				continue;
			}
			$price = $this->cost( $carrier, $zone_id, $cart );
			if ( null !== $price ) {
				$available[] = array( 'price' => $price ) + $carrier;
			}
		}

		$key  = self::SORT_BY_PRICE === (int) ( $this->settings['sort'] ?? self::SORT_BY_PRICE ) ? 'price' : 'position';
		$sign = self::ORDER_DESC === (int) ( $this->settings['order'] ?? self::ORDER_ASC ) ? -1 : 1;
		usort(
			$available,
			static function ( array $a, array $b ) use ( $key, $sign ): int {
				// Ties keep the shop's position order, then the oldest carrier first.
				$order = $sign * ( $a[ $key ] <=> $b[ $key ] );
				if ( 0 === $order ) {
					$order = (int) $a['position'] <=> (int) $b['position'];
				}

				return 0 === $order ? (int) $a['id_carrier'] <=> (int) $b['id_carrier'] : $order;
			}
		);

		return $available;
	}

	/**
	 * Billing method; a carrier saved with "default" follows the shop setting.
	 *
	 * @param array<string,mixed> $carrier Carrier.
	 */
	private function method( array $carrier ): int {
		if ( ! empty( $carrier['is_free'] ) ) {
			return self::METHOD_FREE;
		}
		$method = (int) ( $carrier['shipping_method'] ?? self::METHOD_DEFAULT );
		if ( self::METHOD_DEFAULT === $method ) {
			return self::METHOD_WEIGHT === (int) ( $this->settings['default_method'] ?? self::METHOD_PRICE ) ? self::METHOD_WEIGHT : self::METHOD_PRICE;
		}

		return $method;
	}

	/**
	 * Price of the range holding $value for the zone. Outside every range: the highest range's price, or null when
	 * the carrier is set to switch off. Null too when the zone has no price at all.
	 *
	 * @param array<string,mixed> $carrier Carrier.
	 * @param int                 $zone_id Zone.
	 * @param float               $value   Cart weight or total.
	 */
	private function range_price( array $carrier, int $zone_id, float $value ): ?float {
		$highest = null;
		$top     = null;
		foreach ( $carrier['ranges'] ?? array() as $range ) {
			if ( ! isset( $range['prices'][ $zone_id ] ) ) {
				continue;
			}
			$price = (float) $range['prices'][ $zone_id ];
			if ( $value >= (float) $range['delimiter1'] && $value < (float) $range['delimiter2'] ) {
				return $price;
			}
			if ( null === $top || (float) $range['delimiter2'] > $top ) {
				$top     = (float) $range['delimiter2'];
				$highest = $price;
			}
		}

		return self::OUT_OF_RANGE_DISABLE === (int) ( $carrier['range_behavior'] ?? 0 ) ? null : $highest;
	}

	/**
	 * Whether the cart is within the carrier's weight limit and every product within its size limits.
	 * Sizes are compared largest to largest, so a product may be turned on its side.
	 *
	 * @param array<string,mixed> $carrier Carrier.
	 * @param array<string,mixed> $cart    Cart.
	 */
	private function fits( array $carrier, array $cart ): bool {
		$max_weight = (float) ( $carrier['max_weight'] ?? 0 );
		if ( $max_weight > 0 && (float) $cart['weight'] > $max_weight ) {
			return false;
		}
		$limits = array( (int) ( $carrier['max_width'] ?? 0 ), (int) ( $carrier['max_height'] ?? 0 ), (int) ( $carrier['max_depth'] ?? 0 ) );
		rsort( $limits );
		foreach ( $cart['products'] ?? array() as $product ) {
			if ( $max_weight > 0 && (float) ( $product['weight'] ?? 0 ) > $max_weight ) {
				return false;
			}
			$sizes = array( (int) round( (float) ( $product['width'] ?? 0 ) ), (int) round( (float) ( $product['height'] ?? 0 ) ), (int) round( (float) ( $product['depth'] ?? 0 ) ) );
			rsort( $sizes );
			foreach ( $limits as $i => $limit ) {
				if ( $limit > 0 && $limit < $sizes[ $i ] ) {
					return false;
				}
			}
		}

		return true;
	}
}
