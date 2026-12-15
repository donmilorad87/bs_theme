<?php
/**
 * What sellers type: the shop profile and the product form.
 *
 * @package BlazingSun\StoreMarketplace
 */

declare(strict_types=1);

namespace BlazingSun\StoreMarketplace\Tests;

use BlazingSun\StoreMarketplace\Service\ProductInput;
use BlazingSun\StoreMarketplace\Service\SellerInput;
use PHPUnit\Framework\TestCase;

final class InputTest extends TestCase {

	private static function profile( array $override = array() ): array {
		return $override + array(
			'shop_name'      => 'Café Mira',
			'slug'           => '',
			'description'    => '<p>Coffee</p><script>x</script>',
			'email'          => 'mira@example.com',
			'phone'          => '+381 11 123',
			'address'        => 'Main 1',
			'city'           => 'Novi Sad',
			'postcode'       => '21000',
			'id_country'     => '7',
			'payout_method'  => 'bank',
			'payout_details' => "RS35 1234\nBank",
		);
	}

	public function testAValidProfile(): void {
		$read = SellerInput::profile( self::profile(), array( 7 => 'Serbia' ) );
		$this->assertSame( array(), $read['errors'] );
		$this->assertSame( 'cafe-mira', $read['values']['slug'], 'the address comes from the name when none is typed' );
		$this->assertSame( 7, $read['values']['id_country'] );
		$this->assertStringNotContainsString( '<script>', $read['values']['description'] );
	}

	public function testProfileErrors(): void {
		$read = SellerInput::profile(
			self::profile(
				array(
					'shop_name'     => '',
					'email'         => 'nope',
					'id_country'    => '99',
					'payout_method' => 'cash',
					'slug'          => 'orders',
				)
			),
			array( 7 => 'Serbia' )
		);
		foreach ( array( 'shop_name', 'email', 'id_country', 'payout_method', 'slug' ) as $field ) {
			$this->assertArrayHasKey( $field, $read['errors'], $field );
		}
	}

	public function testPaypalPayoutsNeedAnEmail(): void {
		$read = SellerInput::profile(
			self::profile(
				array(
					'payout_method'  => 'paypal',
					'payout_details' => 'not an email',
				)
			),
			array()
		);
		$this->assertArrayHasKey( 'payout_details', $read['errors'] );
		$this->assertArrayHasKey( 'id_country', $read['errors'], 'a country not in the list is refused' );
	}

	public function testANameWithoutLatinLettersNeedsATypedAddress(): void {
		$read = SellerInput::profile( self::profile( array( 'shop_name' => 'Ћирилица' ) ), array( 7 => 'Serbia' ) );
		$this->assertArrayHasKey( 'slug', $read['errors'] );
	}

	private static function context(): array {
		return array(
			'categories' => array(
				3 => 'Coffee',
				4 => 'Tea',
			),
			'taxes'      => array( 1 => 'VAT 20%' ),
			'types'      => 'standard',
			'groups'     => array(
				10 => 1,
				11 => 1,
				20 => 2,
			),
		);
	}

	private static function product( array $override = array() ): array {
		return $override + array(
			'name'               => 'Blend 250 g',
			'description_short'  => 'Short',
			'description'        => '<p>Long</p>',
			'id_category'        => '3',
			'price'              => '12,50',
			'id_tax_rules_group' => '1',
			'quantity'           => '7',
			'active'             => '1',
			'type'               => 'standard',
		);
	}

	public function testAValidSimpleProduct(): void {
		$read = ProductInput::parse( self::product(), self::context() );
		$this->assertSame( array(), $read['errors'] );
		$this->assertSame( 12.5, $read['values']['price'] );
		$this->assertSame( 7, $read['values']['quantity'] );
		$this->assertSame( 1, $read['values']['active'] );
		$this->assertNull( $read['combination'] );
	}

	public function testProductErrors(): void {
		$read = ProductInput::parse(
			self::product(
				array(
					'name'               => '<b>x</b>;',
					'id_category'        => '9',
					'price'              => '-1',
					'id_tax_rules_group' => '5',
					'quantity'           => '1.5',
					'type'               => 'virtual',
				)
			),
			self::context()
		);
		foreach ( array( 'name', 'id_category', 'price', 'id_tax_rules_group', 'quantity', 'type' ) as $field ) {
			$this->assertArrayHasKey( $field, $read['errors'], $field );
		}
	}

	public function testANewCombinationTakesOneValuePerGroup(): void {
		$read = ProductInput::parse(
			self::product(
				array(
					'combination_attributes' => array(
						'1' => '11',
						'2' => '20',
					),
					'combination_price'      => '-2.5',
					'combination_quantity'   => '4',
				)
			),
			self::context()
		);
		$this->assertSame( array(), $read['errors'] );
		$this->assertSame(
			array(
				'attributes' => array( 11, 20 ),
				'price'      => -2.5,
				'quantity'   => 4,
			),
			$read['combination']
		);
	}

	public function testAnUnknownAttributeValueIsRefused(): void {
		$read = ProductInput::parse( self::product( array( 'combination_attributes' => array( '1' => '99' ) ) ), self::context() );
		$this->assertArrayHasKey( 'combination_attributes', $read['errors'] );
		$read = ProductInput::parse( self::product( array( 'combination_attributes' => array( '2' => '10' ) ) ), self::context() );
		$this->assertArrayHasKey( 'combination_attributes', $read['errors'], 'a value must belong to the group it is posted for' );
	}

	public function testExistingCombinationQuantitiesAndRemovals(): void {
		$read = ProductInput::parse(
			self::product(
				array(
					'combination_qty'    => array(
						'31' => '5',
						'32' => 'x',
					),
					'combination_delete' => array( '33', 'abc' ),
				)
			),
			self::context()
		);
		$this->assertSame( array( 31 => 5 ), $read['combinations'] );
		$this->assertSame( array( 33 ), $read['delete'] );
		$this->assertArrayHasKey( 'combination_qty', $read['errors'] );
	}
}
