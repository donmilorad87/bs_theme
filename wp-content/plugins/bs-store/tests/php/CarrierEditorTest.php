<?php
/**
 * Saving a carrier: a carrier that old orders use is copied instead of changed, and the ranges × zones grid is checked.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Tests;

use BlazingSun\Store\Model\Carrier;
use BlazingSun\Store\Service\CarrierEditor;
use BlazingSun\Store\Service\Configuration;
use PHPUnit\Framework\TestCase;
use wpdb;

final class CarrierEditorTest extends TestCase {

	private wpdb $db;
	private wpdb $config_db;

	protected function setUp(): void {
		$this->db = new wpdb();
		// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- the models read the global; the test swaps in its in-memory stand-in.
		$GLOBALS['wpdb'] = $this->db;
		$this->config_db = new wpdb();
	}

	private function editor(): CarrierEditor {
		return new CarrierEditor( new Configuration( $this->config_db ) );
	}

	private function saved_carrier(): Carrier {
		return new Carrier(
			array(
				'id_carrier'   => 3,
				'id_reference' => 1,
				'name'         => 'Post',
				'delay'        => '2 days',
				'position'     => 4,
				'active'       => 1,
			)
		);
	}

	/**
	 * @return array<int,array{0:string,1:mixed}>
	 */
	private function calls( string $method ): array {
		return array_values( array_filter( $this->db->calls, static fn( array $call ): bool => $method === $call[0] ) );
	}

	public function testAnUnusedCarrierIsChangedInPlace(): void {
		// No orders table yet.
		$this->db->results = array( null );
		$carrier           = $this->editor()->build( $this->saved_carrier(), array( 'name' => 'Express' ) );

		$this->assertSame( 3, $carrier->id() );
		$this->assertSame( 'Express', $carrier->get( 'name' ) );
		$this->assertSame( 1, $carrier->get( 'id_reference' ) );
		$this->assertSame( 4, $carrier->get( 'position' ) );
		$this->assertSame( '2 days', $carrier->get( 'delay' ), 'a column the form did not send keeps its value' );
	}

	public function testACarrierUsedByOrdersIsCopiedAndTheOldRowKeptForThem(): void {
		// The orders table exists and two orders use carrier 3.
		$this->db->results = array( 'wp_bs_store_orders', '2' );
		$current           = $this->saved_carrier();
		$carrier           = $this->editor()->build( $current, array( 'name' => 'Express' ) );

		$this->assertSame( 0, $carrier->id(), 'saved as a new row' );
		$this->assertSame( 1, $carrier->get( 'id_reference' ), 'same reference as the old row' );
		$this->assertSame( 4, $carrier->get( 'position' ) );

		$this->config_db->results = array(
			array(
				array(
					'name'          => 'BS_CARRIER_DEFAULT',
					'value'         => '3',
					'id_shop_group' => 0,
					'id_shop'       => 0,
				),
			),
		);
		$this->db->calls          = array();
		$this->assertTrue( $this->editor()->save( $current, $carrier, array(), array( 1 ), array( 3 ) ) );

		$inserts = $this->calls( 'insert' );
		$this->assertSame( 'wp_bs_store_carrier', $inserts[0][1][0] );
		$this->assertSame( 1, $inserts[0][1][1]['id_reference'] );
		$this->assertSame( 7, $carrier->id() );
		$this->assertContains( array( 'update', array( 'wp_bs_store_carrier', array( 'deleted' => 1 ), array( 'id_carrier' => 3 ) ) ), $this->db->calls );
		$this->assertStringContainsString( '"BS_CARRIER_DEFAULT","7"', (string) end( $this->config_db->calls )[1], 'the default carrier follows the copy' );
	}

	public function testANewCarrierGetsItsOwnIdAsReferenceAndTheLastPosition(): void {
		// Highest position so far: 2.
		$this->db->results = array( '2' );
		$carrier           = $this->editor()->build(
			null,
			array(
				'name'  => 'Courier',
				'delay' => 'Next day',
			)
		);
		$this->assertSame( 3, $carrier->get( 'position' ) );

		$this->assertTrue( $this->editor()->save( null, $carrier, array(), array(), array() ) );
		$this->assertSame( 7, $carrier->get( 'id_reference' ) );
		$updates = $this->calls( 'update' );
		$this->assertSame( 7, $updates[0][1][1]['id_reference'] );
	}

	public function testRangesAndPricesAreWrittenForTheBillingMethod(): void {
		$carrier = new Carrier(
			array(
				'id_carrier'      => 3,
				'name'            => 'Post',
				'delay'           => 'x',
				'shipping_method' => 2,
			)
		);
		$ranges  = array(
			array(
				'delimiter1' => 0.0,
				'delimiter2' => 50.0,
				'prices'     => array(
					1 => 5.0,
					3 => 9.0,
				),
			),
		);
		$this->assertTrue( $this->editor()->save( $carrier, $carrier, $ranges, array( 1, 3 ), array( 1 ) ) );

		$deleted = array_column( array_column( $this->calls( 'delete' ), 1 ), 0 );
		foreach ( array( 'wp_bs_store_range_price', 'wp_bs_store_range_weight', 'wp_bs_store_delivery', 'wp_bs_store_carrier_zone', 'wp_bs_store_carrier_group' ) as $table ) {
			$this->assertContains( $table, $deleted );
		}
		$rows = array_column( $this->calls( 'insert' ), 1 );
		$this->assertContains(
			array(
				'wp_bs_store_range_price',
				array(
					'id_carrier' => 3,
					'delimiter1' => 0.0,
					'delimiter2' => 50.0,
				),
			),
			$rows
		);
		$this->assertContains(
			array(
				'wp_bs_store_delivery',
				array(
					'id_carrier'      => 3,
					'id_range_price'  => 7,
					'id_range_weight' => 0,
					'id_zone'         => 3,
					'price'           => 9.0,
				),
			),
			$rows
		);
	}

	public function testAFreeCarrierKeepsNoPrices(): void {
		$carrier = new Carrier(
			array(
				'id_carrier' => 3,
				'name'       => 'Pickup',
				'delay'      => 'x',
				'is_free'    => 1,
			)
		);
		$ranges  = array(
			array(
				'delimiter1' => 0.0,
				'delimiter2' => 5.0,
				'prices'     => array( 1 => 5.0 ),
			),
		);
		$this->assertTrue( $this->editor()->save( $carrier, $carrier, $ranges, array( 1 ), array( 1 ) ) );
		$this->assertNotContains( 'wp_bs_store_delivery', array_column( array_column( $this->calls( 'insert' ), 1 ), 0 ) );
	}

	public function testGridIsReadIntoRanges(): void {
		$result = CarrierEditor::ranges(
			array( '0', '5', '' ),
			array( '5', '10,5', '' ),
			array(
				1 => array( '4', '6' ),
				3 => array( '9', '12' ),
				8 => array( '1', '1' ),
			),
			array( 1, 3 )
		);
		$this->assertSame( '', $result['error'] );
		$this->assertSame(
			array(
				array(
					'delimiter1' => 0.0,
					'delimiter2' => 5.0,
					'prices'     => array(
						1 => 4.0,
						3 => 9.0,
					),
				),
				array(
					'delimiter1' => 5.0,
					'delimiter2' => 10.5,
					'prices'     => array(
						1 => 6.0,
						3 => 12.0,
					),
				),
			),
			$result['ranges'],
			'blank columns and zones that are not ticked are left out'
		);
	}

	public function testGridErrors(): void {
		$this->assertSame( 'range_order', CarrierEditor::ranges( array( '5' ), array( '5' ), array( 1 => array( '1' ) ), array( 1 ) )['error'] );
		$this->assertSame( 'range_order', CarrierEditor::ranges( array( '-1' ), array( '5' ), array( 1 => array( '1' ) ), array( 1 ) )['error'] );
		$this->assertSame( 'range_overlap', CarrierEditor::ranges( array( '0', '4' ), array( '5', '10' ), array( 1 => array( '1', '2' ) ), array( 1 ) )['error'] );
		$this->assertSame( 'price_missing', CarrierEditor::ranges( array( '0' ), array( '5' ), array( 1 => array( '' ) ), array( 1 ) )['error'] );
		$this->assertSame( 'price_missing', CarrierEditor::ranges( array( '0' ), array( '5' ), array( 1 => array( '-2' ) ), array( 1 ) )['error'] );
		$this->assertSame( 'range_missing', CarrierEditor::ranges( array( '' ), array( '' ), array(), array( 1 ) )['error'] );
	}
}
