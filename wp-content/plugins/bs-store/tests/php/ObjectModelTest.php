<?php
/**
 * Tests for the model base class, through the Country and Tax models.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Tests;

use BlazingSun\Store\Model\Country;
use BlazingSun\Store\Model\Tax;
use BlazingSun\Store\Model\TaxRulesGroup;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;
use wpdb;

final class ObjectModelTest extends TestCase {

	private wpdb $db;

	protected function setUp(): void {
		$this->db = new wpdb();
		// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- the models read the global; the test swaps in its in-memory stand-in.
		$GLOBALS['wpdb'] = $this->db;
	}

	private function country(): Country {
		return new Country(
			array(
				'id_zone'  => '7',
				'iso_code' => 'RS',
				'name'     => ' Serbia ',
				'active'   => 'on',
			)
		);
	}

	public function testValuesAreCastToTheColumnType(): void {
		$country = $this->country();

		$this->assertSame( 7, $country->get( 'id_zone' ) );
		$this->assertSame( 'Serbia', $country->get( 'name' ) );
		$this->assertSame( 1, $country->get( 'active' ) );
		$this->assertSame( 1, $country->get( 'need_zip_code' ), 'column default' );
		$this->assertSame( 21.5, ( new Tax( array( 'rate' => '21.5' ) ) )->get( 'rate' ) );
	}

	public function testUnknownFieldIsRefused(): void {
		$this->expectException( InvalidArgumentException::class );
		$this->country()->set( 'nope', 1 );
	}

	public function testValidationReportsRequiredTooLongAndInvalid(): void {
		$country = new Country(
			array(
				'iso_code'        => 'R2',
				'name'            => str_repeat( 'a', 65 ),
				'zip_code_format' => 'NN?',
			)
		);

		$this->assertSame(
			array(
				'id_zone'         => 'required',
				'iso_code'        => 'invalid',
				'zip_code_format' => 'invalid',
				'name'            => 'too_long',
			),
			$country->validate()
		);
		$this->assertSame( array(), $this->country()->validate() );
		$this->assertSame(
			array( 'name' => 'invalid' ),
			( new Tax(
				array(
					'name' => 'a=b',
					'rate' => 1,
				)
			) )->validate()
		);
	}

	public function testInvalidModelIsNotSaved(): void {
		$this->assertFalse( ( new Country() )->save() );
		$this->assertSame( array(), $this->db->calls );
	}

	public function testSaveInsertsThenUpdates(): void {
		$country = $this->country();

		$this->assertTrue( $country->save() );
		$this->assertSame( 7, $country->id() );
		$this->assertSame( 'insert', $this->db->calls[0][0] );
		$this->assertSame( 'wp_bs_store_country', $this->db->calls[0][1][0] );
		$this->assertSame( 'RS', $this->db->calls[0][1][1]['iso_code'] );
		$this->assertArrayNotHasKey( 'id_country', $this->db->calls[0][1][1] );

		$country->set( 'active', 0 );
		$this->assertTrue( $country->save() );
		$this->assertSame( 'update', $this->db->calls[1][0] );
		$this->assertSame( array( 'id_country' => 7 ), $this->db->calls[1][1][2] );
	}

	public function testDatesAreFilledIn(): void {
		$group = new TaxRulesGroup( array( 'name' => 'VAT' ) );
		$group->save();

		$this->assertSame( '2026-12-08 10:00:00', $this->db->calls[0][1][1]['date_add'] );
		$this->assertSame( '2026-12-08 10:00:00', $this->db->calls[0][1][1]['date_upd'] );
	}

	public function testFindHydratesARow(): void {
		$this->db->results[] = array(
			'id_country' => '190',
			'id_zone'    => '7',
			'iso_code'   => 'RS',
			'name'       => 'Serbia',
		);
		$country             = Country::find( 190 );

		$this->assertSame( 190, $country->id() );
		$this->assertSame( 'Serbia', $country->get( 'name' ) );
		$this->assertNull( Country::find( 5 ) );
	}

	public function testDeleteRemovesTheRowOrOnlyFlagsItWhenTheTableHasADeletedColumn(): void {
		$country = $this->country();
		$country->save();
		$country->delete();
		$this->assertSame( 'delete', $this->db->calls[1][0] );

		$tax = new Tax(
			array(
				'name' => 'VAT 20',
				'rate' => 20,
			)
		);
		$tax->save();
		$tax->delete();
		$this->assertSame( 'update', $this->db->calls[3][0] );
		$this->assertSame( 1, $this->db->calls[3][1][1]['deleted'] );
	}

	public function testPaginateOnlySortsByKnownColumnsAndHidesDeletedRows(): void {
		$this->db->results = array(
			'1',
			array(
				array(
					'id_tax' => '3',
					'name'   => 'VAT',
					'rate'   => '20',
				),
			),
		);
		$page              = Tax::paginate(
			array(
				'orderby' => 'rate; DROP TABLE x',
				'order'   => 'sideways',
				'search'  => 'VA',
			)
		);

		$this->assertSame( 1, $page['total'] );
		$this->assertSame( 3, $page['rows'][0]->id() );
		$sql = $this->db->calls[1][1];
		$this->assertStringNotContainsString( 'DROP', $sql );
		$this->assertStringContainsString( 'ORDER BY %i ASC', $sql );
		$this->assertStringContainsString( '`deleted` = 0', $sql );
		$this->assertStringContainsString( 'LIKE %s', $sql );
	}

	public function testPaginateFiltersOneColumnByPartOfItsTextAndIgnoresUnknownColumns(): void {
		$this->db->results = array( '0', array() );
		Tax::paginate(
			array(
				'like' => array(
					'name'         => '50%_off',
					'nope; DROP x' => 'y',
				),
			)
		);

		$sql = $this->db->calls[0][1];
		$this->assertStringContainsString( '%i LIKE %s', $sql );
		$this->assertStringContainsString( '"name","%50\\\\%\\\\_off%"', $sql, 'wildcards typed by the user are escaped' );
		$this->assertStringNotContainsString( 'DROP', $sql );
	}
}
