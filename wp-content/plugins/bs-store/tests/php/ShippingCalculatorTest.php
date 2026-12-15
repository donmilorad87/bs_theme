<?php
/**
 * Shipping cost of a carrier for a cart, and the list of carriers a customer can choose from.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Tests;

use BlazingSun\Store\Service\ShippingCalculator;
use PHPUnit\Framework\TestCase;

final class ShippingCalculatorTest extends TestCase {

	private const EUROPE = 1;
	private const ASIA   = 3;

	/**
	 * A paid carrier billed by weight, serving Europe and Asia: 0–5 kg costs 4 (Europe) / 9 (Asia), 5–10 kg costs 6 / 12.
	 *
	 * @param array<string,mixed> $changes Columns to override.
	 * @return array<string,mixed>
	 */
	private function carrier( array $changes = array() ): array {
		return $changes + array(
			'id_carrier'        => 2,
			'name'              => 'Post',
			'active'            => 1,
			'is_free'           => 0,
			'shipping_method'   => ShippingCalculator::METHOD_WEIGHT,
			'range_behavior'    => ShippingCalculator::OUT_OF_RANGE_HIGHEST,
			'shipping_handling' => 0,
			'max_width'         => 0,
			'max_height'        => 0,
			'max_depth'         => 0,
			'max_weight'        => 0,
			'position'          => 0,
			'zones'             => array( self::EUROPE, self::ASIA ),
			'groups'            => array( 1, 2, 3 ),
			'ranges'            => array(
				array(
					'delimiter1' => 0,
					'delimiter2' => 5,
					'prices'     => array(
						self::EUROPE => 4,
						self::ASIA   => 9,
					),
				),
				array(
					'delimiter1' => 5,
					'delimiter2' => 10,
					'prices'     => array(
						self::EUROPE => 6,
						self::ASIA   => 12,
					),
				),
			),
		);
	}

	/**
	 * @param array<string,mixed> $changes Keys to override.
	 * @return array<string,mixed>
	 */
	private function cart( array $changes = array() ): array {
		return $changes + array(
			'weight'   => 2.0,
			'total'    => 50.0,
			'products' => array(),
		);
	}

	public function testPicksTheRangeOfTheCartWeightAndZone(): void {
		$calc = new ShippingCalculator();
		$this->assertSame( 4.0, $calc->cost( $this->carrier(), self::EUROPE, $this->cart() ) );
		$this->assertSame( 12.0, $calc->cost( $this->carrier(), self::ASIA, $this->cart( array( 'weight' => 7.5 ) ) ) );
		// The lower limit is included, the upper one is not.
		$this->assertSame( 6.0, $calc->cost( $this->carrier(), self::EUROPE, $this->cart( array( 'weight' => 5.0 ) ) ) );
	}

	public function testBillingByPriceUsesTheProductTotal(): void {
		$carrier = $this->carrier( array( 'shipping_method' => ShippingCalculator::METHOD_PRICE ) );
		$calc    = new ShippingCalculator();
		$this->assertSame( 4.0, $calc->cost( $carrier, self::EUROPE, $this->cart( array( 'total' => 3.0 ) ) ) );
		$this->assertSame( 6.0, $calc->cost( $carrier, self::EUROPE, $this->cart( array( 'total' => 9.99 ) ) ) );
	}

	public function testTheShopDefaultMethodDecidesForOldCarriers(): void {
		$carrier = $this->carrier( array( 'shipping_method' => ShippingCalculator::METHOD_DEFAULT ) );
		$cart    = $this->cart(
			array(
				'weight' => 7,
				'total'  => 1,
			)
		);
		$this->assertSame( 6.0, ( new ShippingCalculator( array( 'default_method' => ShippingCalculator::METHOD_WEIGHT ) ) )->cost( $carrier, self::EUROPE, $cart ) );
		$this->assertSame( 4.0, ( new ShippingCalculator( array( 'default_method' => ShippingCalculator::METHOD_PRICE ) ) )->cost( $carrier, self::EUROPE, $cart ) );
	}

	public function testOutOfRangeAppliesTheHighestRangeOrDisablesTheCarrier(): void {
		$calc = new ShippingCalculator();
		$cart = $this->cart( array( 'weight' => 25 ) );
		$this->assertSame( 6.0, $calc->cost( $this->carrier(), self::EUROPE, $cart ) );
		$this->assertNull( $calc->cost( $this->carrier( array( 'range_behavior' => ShippingCalculator::OUT_OF_RANGE_DISABLE ) ), self::EUROPE, $cart ) );
	}

	public function testZoneWithoutPricesOrNotServedIsNotAvailable(): void {
		$calc = new ShippingCalculator();
		$this->assertNull( $calc->cost( $this->carrier(), 5, $this->cart() ) );
		$this->assertNull( $calc->cost( $this->carrier( array( 'zones' => array( self::EUROPE, self::ASIA, 5 ) ) ), 5, $this->cart() ) );
		$this->assertNull( $calc->cost( $this->carrier( array( 'zones' => array( self::ASIA ) ) ), self::EUROPE, $this->cart() ) );
	}

	public function testInactiveCarrierIsNotAvailable(): void {
		$this->assertNull( ( new ShippingCalculator() )->cost( $this->carrier( array( 'active' => 0 ) ), self::EUROPE, $this->cart() ) );
	}

	public function testFreeCarrierCostsNothingWithoutRanges(): void {
		$carrier = $this->carrier(
			array(
				'is_free'           => 1,
				'ranges'            => array(),
				'shipping_handling' => 1,
			)
		);
		$this->assertSame( 0.0, ( new ShippingCalculator( array( 'handling' => 2 ) ) )->cost( $carrier, self::EUROPE, $this->cart() ) );
	}

	public function testFreeShippingThresholds(): void {
		$by_price = new ShippingCalculator( array( 'free_price' => 50 ) );
		$this->assertSame( 0.0, $by_price->cost( $this->carrier(), self::EUROPE, $this->cart() ) );
		$this->assertSame( 4.0, $by_price->cost( $this->carrier(), self::EUROPE, $this->cart( array( 'total' => 49.99 ) ) ) );

		$by_weight = new ShippingCalculator( array( 'free_weight' => 2 ) );
		$this->assertSame( 0.0, $by_weight->cost( $this->carrier(), self::EUROPE, $this->cart() ) );
		$this->assertSame( 4.0, $by_weight->cost( $this->carrier(), self::EUROPE, $this->cart( array( 'weight' => 1.5 ) ) ) );

		// A threshold of 0 means "off".
		$this->assertSame( 4.0, ( new ShippingCalculator( array( 'free_price' => 0 ) ) )->cost( $this->carrier(), self::EUROPE, $this->cart() ) );
	}

	public function testFreeShippingDoesNotRescueACarrierThatIsOutOfRange(): void {
		$calc    = new ShippingCalculator( array( 'free_price' => 10 ) );
		$carrier = $this->carrier( array( 'range_behavior' => ShippingCalculator::OUT_OF_RANGE_DISABLE ) );
		$this->assertNull( $calc->cost( $carrier, self::EUROPE, $this->cart( array( 'weight' => 25 ) ) ) );
	}

	public function testHandlingAndPerProductCostsAreAdded(): void {
		$calc = new ShippingCalculator( array( 'handling' => 2.5 ) );
		$this->assertSame( 6.5, $calc->cost( $this->carrier( array( 'shipping_handling' => 1 ) ), self::EUROPE, $this->cart() ) );
		$this->assertSame( 4.0, $calc->cost( $this->carrier(), self::EUROPE, $this->cart() ) );
		$this->assertSame( 5.5, $calc->cost( $this->carrier(), self::EUROPE, $this->cart( array( 'additional_shipping' => 1.5 ) ) ) );
	}

	public function testMaximumWeightOfCartAndOfEachProduct(): void {
		$calc    = new ShippingCalculator();
		$carrier = $this->carrier( array( 'max_weight' => 3 ) );
		$this->assertSame( 4.0, $calc->cost( $carrier, self::EUROPE, $this->cart( array( 'weight' => 3 ) ) ) );
		$this->assertNull( $calc->cost( $carrier, self::EUROPE, $this->cart( array( 'weight' => 3.1 ) ) ) );
	}

	public function testPackageSizeIsComparedSideBySideWhateverTheOrientation(): void {
		$calc    = new ShippingCalculator();
		$carrier = $this->carrier(
			array(
				'max_width'  => 30,
				'max_height' => 10,
				'max_depth'  => 50,
			)
		);
		// 10 wide, 50 high, 30 deep fits: the product is laid on its side.
		$fits = array(
			'width'  => 10,
			'height' => 50,
			'depth'  => 30,
			'weight' => 1,
		);
		$this->assertSame( 4.0, $calc->cost( $carrier, self::EUROPE, $this->cart( array( 'products' => array( $fits ) ) ) ) );
		$too_big = array( 'height' => 51 ) + $fits;
		$this->assertNull( $calc->cost( $carrier, self::EUROPE, $this->cart( array( 'products' => array( $too_big ) ) ) ) );
		$heavy = array( 'weight' => 4 ) + $fits;
		$this->assertNull( $calc->cost( $this->carrier( array( 'max_weight' => 3 ) ), self::EUROPE, $this->cart( array( 'products' => array( $heavy ) ) ) ) );
	}

	public function testCarriersForFiltersByGroupAndSortsByPrice(): void {
		$cheap     = $this->carrier(
			array(
				'id_carrier' => 5,
				'position'   => 2,
				'is_free'    => 1,
			)
		);
		$expensive = $this->carrier(
			array(
				'id_carrier' => 6,
				'position'   => 0,
			)
		);
		$members   = $this->carrier(
			array(
				'id_carrier' => 7,
				'groups'     => array( 9 ),
			)
		);
		$gone      = $this->carrier(
			array(
				'id_carrier' => 8,
				'active'     => 0,
			)
		);
		$carriers  = array( $expensive, $cheap, $members, $gone );

		$asc = ( new ShippingCalculator(
			array(
				'sort'  => ShippingCalculator::SORT_BY_PRICE,
				'order' => ShippingCalculator::ORDER_ASC,
			),
			$carriers
		) )->carriers_for( self::EUROPE, array( 3 ), $this->cart() );
		$this->assertSame( array( 5, 6 ), array_column( $asc, 'id_carrier' ) );
		$this->assertSame( array( 0.0, 4.0 ), array_column( $asc, 'price' ) );

		$desc = ( new ShippingCalculator(
			array(
				'sort'  => ShippingCalculator::SORT_BY_PRICE,
				'order' => ShippingCalculator::ORDER_DESC,
			),
			$carriers
		) )->carriers_for( self::EUROPE, array( 3, 9 ), $this->cart() );
		$this->assertSame( array( 6, 7, 5 ), array_column( $desc, 'id_carrier' ) );
	}

	public function testCarriersForSortsByPosition(): void {
		$first  = $this->carrier(
			array(
				'id_carrier' => 5,
				'position'   => 0,
				'is_free'    => 1,
			)
		);
		$second = $this->carrier(
			array(
				'id_carrier' => 6,
				'position'   => 1,
			)
		);
		$calc   = new ShippingCalculator( array( 'sort' => ShippingCalculator::SORT_BY_POSITION ), array( $second, $first ) );
		$this->assertSame( array( 5, 6 ), array_column( $calc->carriers_for( self::EUROPE, array( 1 ), $this->cart() ), 'id_carrier' ) );
	}
}
