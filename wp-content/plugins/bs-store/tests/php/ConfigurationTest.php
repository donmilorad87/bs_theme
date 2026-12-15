<?php
/**
 * Tests for Configuration: the value of a shop wins over its group, the group over the global value.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Tests;

use BlazingSun\Store\Service\Configuration;
use PHPUnit\Framework\TestCase;
use wpdb;

final class ConfigurationTest extends TestCase {

	private function rows(): array {
		return array(
			array(
				'name'          => 'A',
				'value'         => 'global',
				'id_shop_group' => '0',
				'id_shop'       => '0',
			),
			array(
				'name'          => 'B',
				'value'         => 'global',
				'id_shop_group' => '0',
				'id_shop'       => '0',
			),
			array(
				'name'          => 'B',
				'value'         => 'group',
				'id_shop_group' => '1',
				'id_shop'       => '0',
			),
			array(
				'name'          => 'C',
				'value'         => 'shop',
				'id_shop_group' => '1',
				'id_shop'       => '2',
			),
			array(
				'name'          => 'C',
				'value'         => 'group',
				'id_shop_group' => '1',
				'id_shop'       => '0',
			),
			array(
				'name'          => 'C',
				'value'         => 'global',
				'id_shop_group' => '0',
				'id_shop'       => '0',
			),
		);
	}

	public function testMostSpecificValueWins(): void {
		$db            = new wpdb();
		$db->results[] = $this->rows();
		$config        = new Configuration( $db, 2, 1 );

		$this->assertSame( 'global', $config->get( 'A' ) );
		$this->assertSame( 'group', $config->get( 'B' ) );
		$this->assertSame( 'shop', $config->get( 'C' ) );
		$this->assertSame( 'fallback', $config->get( 'MISSING', 'fallback' ) );
		$this->assertCount( 1, $db->calls, 'all values are read with one query' );
	}

	public function testSetWritesTheRowAndIsVisibleAtOnce(): void {
		$db            = new wpdb();
		$db->results[] = array();
		$config        = new Configuration( $db );

		$this->assertTrue( $config->set( 'BS_COUNTRY_DEFAULT', '190' ) );
		$this->assertSame( '190', $config->get( 'BS_COUNTRY_DEFAULT' ) );
		$this->assertStringContainsString( 'ON DUPLICATE KEY UPDATE', $db->calls[1][1] );
	}

	public function testNamesAreRestrictedToUpperCaseKeys(): void {
		$db     = new wpdb();
		$config = new Configuration( $db );

		$this->assertFalse( $config->set( 'bad name', '1' ) );
		$this->assertFalse( $config->set( 'bs_lower', '1' ) );
		$this->assertSame( array(), $db->calls );
		// Route patterns keep the thirty bees spelling with the route in lower case.
		$this->assertTrue( $config->set( 'BS_ROUTE_product_rule', '{rewrite}' ) );
	}
}
