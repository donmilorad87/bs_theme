<?php
/**
 * Tests for the thirty bees / PrestaShop 1.6 import: entity order, foreign keys, _lang/_shop folding,
 * settings names, image paths, id map and undo bookkeeping.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Tests;

use BlazingSun\Store\Service\Migration\ConfigMap;
use BlazingSun\Store\Service\Migration\IdMap;
use BlazingSun\Store\Service\Migration\ImagePath;
use BlazingSun\Store\Service\Migration\Plan;
use BlazingSun\Store\Service\Migration\RowMapper;
use BlazingSun\Store\Service\Migration\Undo;
use PHPUnit\Framework\TestCase;

final class ShopImportTest extends TestCase {

	public function test_every_reference_points_to_an_earlier_step_or_is_deferred(): void {
		$steps = array_keys( Plan::steps() );
		foreach ( array( 'zone', 'country', 'currency', 'category', 'product', 'product_attribute', 'carrier', 'customer', 'address', 'cart', 'orders', 'order_detail', 'configuration' ) as $table ) {
			$this->assertContains( $table, $steps );
		}
		$this->assertLessThan( Plan::index( 'country' ), Plan::index( 'zone' ) );
		$this->assertLessThan( Plan::index( 'product' ), Plan::index( 'category' ) );
		$this->assertLessThan( Plan::index( 'product_attribute' ), Plan::index( 'product' ) );
		$this->assertLessThan( Plan::index( 'address' ), Plan::index( 'customer' ) );
		$this->assertLessThan( Plan::index( 'orders' ), Plan::index( 'cart' ) );
		$this->assertLessThan( Plan::index( 'order_detail' ), Plan::index( 'orders' ) );
		$this->assertLessThan( Plan::index( 'product_carrier' ), Plan::index( 'carrier' ) );
		$this->assertSame( count( $steps ) - 1, Plan::index( 'configuration' ) );
		$this->assertSame( -1, Plan::index( 'employee' ) );
	}

	public function test_reference_columns_name_their_entity(): void {
		$this->assertSame( 'category', Plan::references( 'product', 'id_category_default' ) );
		$this->assertSame( 'product_attribute', Plan::references( 'order_detail', 'product_attribute_id' ) );
		$this->assertSame( 'address', Plan::references( 'orders', 'id_address_delivery' ) );
		$this->assertSame( 'orders', Plan::references( 'order_detail', 'id_order' ) );
		$this->assertSame( 'order_state', Plan::references( 'orders', 'current_state' ) );
		$this->assertSame( 'category', Plan::references( 'category', 'id_parent' ) );
		$this->assertSame( 'order_return_state', Plan::references( 'order_return', 'state' ) );
		$this->assertSame( 'carrier', Plan::references( 'product_carrier', 'id_carrier_reference' ) );
		$this->assertNull( Plan::references( 'product', 'id_product' ), 'Own primary key is not a reference.' );
		$this->assertNull( Plan::references( 'orders', 'id_order' ) );
		$this->assertNull( Plan::references( 'product', 'price' ) );
		$this->assertSame( 'id_order', Plan::pk_of( 'orders' ) );
		$this->assertSame( 'id_product_rule', Plan::pk_of( 'cart_rule_product_rule' ) );
		$this->assertSame( 'id_zone', Plan::pk_of( 'zone' ) );
	}

	public function test_fold_takes_language_and_shop_values_over_the_main_row(): void {
		$main = array(
			'id_product' => '3',
			'price'      => '10.000000',
			'active'     => '0',
			'id_lang'    => '9',
		);
		$lang = array(
			'id_product' => '3',
			'id_lang'    => '1',
			'id_shop'    => '1',
			'name'       => 'Coffee',
		);
		$shop = array(
			'id_product' => '3',
			'id_shop'    => '1',
			'price'      => '18.000000',
			'active'     => '1',
		);
		$row  = RowMapper::fold( $main, $lang, $shop );
		$this->assertSame( '18.000000', $row['price'] );
		$this->assertSame( '1', $row['active'] );
		$this->assertSame( 'Coffee', $row['name'] );
		$this->assertSame( '3', $row['id_product'] );
		$this->assertSame( $main, RowMapper::fold( $main, null, null ) );
	}

	public function test_shape_keeps_our_columns_drops_secrets_and_cleans_values(): void {
		$row = RowMapper::shape(
			'customer',
			array(
				'id_customer' => '1',
				'id_lang'     => '1',
				'passwd'      => 'hash',
				'firstname'   => ' John <b>x</b> ',
				'id_shop'     => '4',
				'note'        => "line 1\nline 2",
				'unknown'     => 'x',
				'website'     => 'a:1:{i:0;s:1:"x";}',
			),
			array( 'id_customer', 'firstname', 'id_shop', 'note', 'passwd', 'website' )
		);
		$this->assertSame( array( 'id_customer', 'firstname', 'id_shop', 'note', 'website' ), array_keys( $row['row'] ) );
		$this->assertSame( 'John x', $row['row']['firstname'] );
		$this->assertSame( 1, $row['row']['id_shop'], 'Every row goes to shop 1.' );
		$this->assertStringContainsString( "\n", $row['row']['note'] );
		$this->assertSame( '', $row['row']['website'], 'PHP serialized values are never kept.' );
		$this->assertCount( 1, $row['problems'] );
		$html = RowMapper::shape( 'product', array( 'description' => '<p>Hi<script>x</script></p>' ), array( 'description' ) );
		$this->assertSame( '<p>Hi</p>', $html['row']['description'] );
	}

	public function test_rewrite_maps_known_ids_defers_later_ones_and_reports_missing(): void {
		$map    = new IdMap(
			null,
			'src',
			array(
				'category' => array( '3' => '30' ),
				'orders'   => array( '5' => '50' ),
			)
		);
		$result = RowMapper::rewrite(
			'product',
			array(
				'id_product'              => '7',
				'id_category_default'     => '3',
				'id_manufacturer'         => '9',
				'cache_default_attribute' => '12',
				'id_supplier'             => '0',
				'id_employee'             => '4',
			),
			$map
		);
		$this->assertSame( '30', $result['row']['id_category_default'] );
		$this->assertSame( 0, $result['row']['id_manufacturer'] );
		$this->assertSame( '0', $result['row']['id_supplier'] );
		$this->assertSame( 0, $result['row']['id_employee'] );
		$this->assertSame( '7', $result['row']['id_product'], 'The own key is written by the writer.' );
		$this->assertSame( array( 'cache_default_attribute' => array( 'product_attribute', '12' ) ), $result['deferred'] );
		$this->assertCount( 1, $result['problems'] );
		$this->assertFalse( $result['skip'] );

		$link = RowMapper::rewrite(
			'category_product',
			array(
				'id_category' => '8',
				'id_product'  => '1',
			),
			$map
		);
		$this->assertTrue( $link['skip'], 'A link row whose target was not imported is left out.' );
	}

	public function test_rewrite_of_typed_values(): void {
		$map = new IdMap(
			null,
			'src',
			array(
				'category'      => array( '4' => '40' ),
				'feature_value' => array( '2' => '20' ),
			)
		);
		$row = RowMapper::rewrite(
			'cart_rule_product_rule_value',
			array(
				'id_product_rule' => '0',
				'id_item'         => '4',
				'_type'           => 'categories',
			),
			$map
		)['row'];
		$this->assertSame( '40', $row['id_item'] );
		$this->assertArrayNotHasKey( '_type', $row );
		$row = RowMapper::rewrite(
			'specific_price_rule_condition',
			array(
				'id_specific_price_rule_condition' => '1',
				'type'                             => 'feature',
				'value'                            => '2',
			),
			$map
		)['row'];
		$this->assertSame( '20', $row['value'] );
	}

	public function test_dry_run_rewrite_reports_nothing_missing(): void {
		$result = RowMapper::rewrite(
			'product',
			array(
				'id_product'          => '7',
				'id_category_default' => '3',
			),
			new IdMap( null, 'src' ),
			true
		);
		$this->assertSame( array(), $result['problems'] );
		$this->assertSame( array(), $result['deferred'] );
	}

	public function test_configuration_names_and_values(): void {
		$map    = new IdMap(
			null,
			'src',
			array(
				'currency'    => array( '1' => '2' ),
				'order_state' => array( '2' => '2' ),
			)
		);
		$ours   = array( 'BS_CURRENCY_DEFAULT', 'BS_SHOP_NAME', 'BS_OS_PREPARATION', 'BS_COUNTRY_DEFAULT', 'BS_ORDER_PROCESS_TYPE', 'BS_SMTP_PASSWD', 'BS_PASSWD_TIME_FRONT' );
		$result = ConfigMap::convert(
			array(
				'PS_CURRENCY_DEFAULT'   => '1',
				'PS_SHOP_NAME'          => 'Bees',
				'PS_OS_PREPARATION'     => '2',
				'PS_COUNTRY_DEFAULT'    => '190',
				'PS_ORDER_PROCESS_TYPE' => 'a:1:{i:0;i:1;}',
				'PS_SMTP_PASSWD'        => 'secret',
				'PS_PASSWD_TIME_FRONT'  => '360',
				'PS_ONLY_THERE'         => '1',
				'TB_SOMETHING'          => '1',
			),
			$ours,
			$map
		);
		$this->assertSame(
			array(
				'BS_CURRENCY_DEFAULT'  => '2',
				'BS_OS_PREPARATION'    => '2',
				'BS_PASSWD_TIME_FRONT' => '360',
			),
			$result['values']
		);
		$dry = ConfigMap::convert( array( 'PS_COUNTRY_DEFAULT' => '190' ), $ours, $map, true );
		$this->assertSame( array( 'BS_COUNTRY_DEFAULT' => '190' ), $dry['values'], 'A dry run does not check ids.' );
		$this->assertSame( array( 'PS_SHOP_NAME', 'PS_COUNTRY_DEFAULT', 'PS_ORDER_PROCESS_TYPE', 'PS_SMTP_PASSWD', 'PS_ONLY_THERE', 'TB_SOMETHING' ), array_keys( $result['skipped'] ), 'The site name is the WordPress site\'s own.' );
	}

	public function test_configuration_scope_prefers_shop_then_group_then_global(): void {
		$rows = array(
			array(
				'id_configuration' => '1',
				'name'             => 'PS_A',
				'value'            => 'global',
				'id_shop'          => null,
				'id_shop_group'    => null,
			),
			array(
				'id_configuration' => '2',
				'name'             => 'PS_A',
				'value'            => 'shop',
				'id_shop'          => '1',
				'id_shop_group'    => '1',
			),
			array(
				'id_configuration' => '3',
				'name'             => 'PS_B',
				'value'            => 'group',
				'id_shop'          => null,
				'id_shop_group'    => '1',
			),
			array(
				'id_configuration' => '4',
				'name'             => 'PS_C',
				'value'            => 'other shop',
				'id_shop'          => '2',
				'id_shop_group'    => '1',
			),
		);
		$this->assertSame(
			array(
				'PS_A' => 'shop',
				'PS_B' => 'translated',
			),
			ConfigMap::values( $rows, array( '3' => 'translated' ) )
		);
	}

	public function test_image_paths(): void {
		$this->assertSame( 'img/p/1/2/12.jpg', ImagePath::product( 12 ) );
		$this->assertSame( 'img/p/7/7.jpg', ImagePath::product( 7 ) );
		$this->assertSame( 'img/c/3.jpg', ImagePath::of( 'category', 3 ) );
		$this->assertSame( 'img/m/1.jpg', ImagePath::of( 'manufacturer', 1 ) );
		$this->assertSame( 'img/su/1.jpg', ImagePath::of( 'supplier', 1 ) );
		$this->assertSame( 'img/st/2.jpg', ImagePath::of( 'store', 2 ) );
		$this->assertSame( 'img/s/2.jpg', ImagePath::of( 'carrier', 2 ) );
		$this->assertSame( 'download/abc123', ImagePath::download( 'abc123' ) );
		$this->assertSame( '', ImagePath::download( '../config/settings.inc.php' ) );
		$this->assertSame( '', ImagePath::of( 'product', 1 ) );
	}

	public function test_id_map_remembers_in_memory(): void {
		$map = new IdMap( null, 'src' );
		$this->assertNull( $map->get( 'product', '1' ) );
		$this->assertTrue( $map->add( 'product', '1', '10', true ) );
		$this->assertSame( '10', $map->get( 'product', '1' ) );
		$this->assertNull( $map->get( 'category', '1' ) );
	}

	public function test_undo_actions(): void {
		$this->assertSame(
			array( 'delete', 'product', array( 'id_product' => 10 ) ),
			Undo::action(
				array(
					'entity'   => 'product',
					'new_id'   => '10',
					'created'  => '1',
					'previous' => null,
				)
			)
		);
		$this->assertSame(
			array(
				'delete',
				'category_product',
				array(
					'id_category' => 3,
					'id_product'  => 10,
				),
			),
			Undo::action(
				array(
					'entity'   => 'category_product',
					'new_id'   => '{"id_category":3,"id_product":10}',
					'created'  => '1',
					'previous' => null,
				)
			)
		);
		$this->assertSame(
			array( 'user', '', array( 'ID' => 12 ) ),
			Undo::action(
				array(
					'entity'   => 'wp_user',
					'new_id'   => '12',
					'created'  => '1',
					'previous' => null,
				)
			)
		);
		$this->assertSame(
			array( 'media', '', array( 'ID' => 99 ) ),
			Undo::action(
				array(
					'entity'   => 'media',
					'new_id'   => '99',
					'created'  => '1',
					'previous' => null,
				)
			)
		);
		$restore = Undo::action(
			array(
				'entity'   => 'country',
				'new_id'   => '8',
				'created'  => '0',
				'previous' => '{"id_country":8,"active":"0"}',
			)
		);
		$this->assertSame(
			array(
				'restore',
				'country',
				array(
					'id_country' => 8,
					'active'     => '0',
				),
			),
			$restore
		);
		$this->assertSame(
			array( 'none', '', array() ),
			Undo::action(
				array(
					'entity'   => 'country',
					'new_id'   => '8',
					'created'  => '0',
					'previous' => null,
				)
			)
		);
		$this->assertSame(
			array( 'none', '', array() ),
			Undo::action(
				array(
					'entity'   => 'not a table',
					'new_id'   => '8',
					'created'  => '1',
					'previous' => null,
				)
			)
		);
	}

	public function test_carrier_named_zero_takes_the_site_name(): void {
		// thirty bees shows the shop name for a carrier named "0"; we store the site's name instead.
		$shaped = RowMapper::shape( 'carrier', array( 'name' => '0' ), array( 'name' ) );
		$this->assertSame( get_bloginfo( 'name' ), $shaped['row']['name'] );
		$this->assertSame( '0', RowMapper::shape( 'product', array( 'name' => '0' ), array( 'name' ) )['row']['name'], 'only carriers' );
		$this->assertSame( 'DHL', RowMapper::shape( 'carrier', array( 'name' => 'DHL' ), array( 'name' ) )['row']['name'] );
	}

	public function test_orders_carts_and_customers_get_a_fresh_secure_key(): void {
		foreach ( array( 'orders', 'cart', 'customer' ) as $table ) {
			$shaped = RowMapper::shape( $table, array( 'secure_key' => 'b44a6d9efd7a0076a0fbce6b15eaf3b1' ), array( 'secure_key' ) );
			$key    = (string) $shaped['row']['secure_key'];
			$this->assertMatchesRegularExpression( '/^[A-Za-z0-9]{32}$/', $key, $table );
			$this->assertNotSame( 'b44a6d9efd7a0076a0fbce6b15eaf3b1', $key, $table . ': the old shop key is never reused' );
		}
		$this->assertArrayNotHasKey( 'secure_key', RowMapper::shape( 'product', array( 'secure_key' => 'x' ), array( 'name' ) )['row'] );
	}
}
