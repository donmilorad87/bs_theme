<?php
/**
 * Tests of Service\Api\ApiSerializer: the API hands out exactly the listed keys, never internal columns.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Tests;

use BlazingSun\Store\Service\Api\ApiSerializer;
use PHPUnit\Framework\TestCase;

final class ApiSerializerTest extends TestCase {

	/** Columns that must never reach a client. */
	private const SECRET = array( 'wholesale_price', 'supplier_reference', 'id_supplier', 'note', 'secure_key', 'id_customer', 'cost' );

	private function serializer(): ApiSerializer {
		return new ApiSerializer(
			static fn( int $id, string $alt ): ?array => $id > 0 ? array(
				'id'    => $id,
				'alt'   => $alt,
				'sizes' => array(),
			) : null
		);
	}

	private static function price(): array {
		return array(
			'show_price'          => true,
			'price'               => 12.5,
			'price_formatted'     => '12,50 €',
			'old_price_formatted' => '15,00 €',
			'reduction'           => '-2,50 €',
		);
	}

	private static function card(): array {
		return array(
			'id'               => 4,
			'name'             => 'Mug',
			'url'              => 'https://shop.test/p/mug',
			'image'            => 9,
			'is_new'           => true,
			'on_sale'          => false,
			'has_combinations' => false,
			'minimal_quantity' => 1,
			'availability'     => array(
				'state'     => 'in_stock',
				'text'      => 'In stock',
				'orderable' => true,
			),
			'can_add'          => true,
			'wholesale_price'  => 3.0,
			'secure_key'       => 'x',
		) + self::price();
	}

	public function test_card_has_exactly_the_public_keys(): void {
		$card = $this->serializer()->card(
			self::card(),
			array(
				'slug'         => 'mug',
				'regular'      => 15.0,
				'tax_included' => true,
			)
		);
		$this->assertSame( ApiSerializer::CARD_KEYS, array_keys( $card ) );
		$this->assertSame( array( 'show', 'amount', 'formatted', 'regular_amount', 'regular_formatted', 'reduction', 'tax_included' ), array_keys( $card['price'] ) );
		$this->assertSame( 12.5, $card['price']['amount'] );
		$this->assertSame( 15.0, $card['price']['regular_amount'] );
		$this->assertSame( 9, $card['image']['id'] );
		$this->assertNoSecrets( $card );
	}

	public function test_hidden_price_gives_no_amounts(): void {
		$raw  = array(
			'show_price'          => false,
			'price'               => 0.0,
			'price_formatted'     => '',
			'old_price_formatted' => '',
			'reduction'           => '',
		) + self::card();
		$card = $this->serializer()->card(
			$raw,
			array(
				'slug'         => 'mug',
				'regular'      => 15.0,
				'tax_included' => true,
			)
		);
		$this->assertFalse( $card['price']['show'] );
		$this->assertNull( $card['price']['amount'] );
		$this->assertNull( $card['price']['regular_amount'] );
	}

	public function test_product_detail_has_exactly_the_public_keys(): void {
		$view    = array(
			'id'                  => 4,
			'title'               => 'Mug',
			'reference'           => 'MUG-1',
			'condition'           => array(
				'value' => 'new',
				'label' => 'New',
			),
			'description_short'   => '<p>Short</p>',
			'description'         => '<p>Long</p>',
			'images'              => array(
				array(
					'id_image'      => 1,
					'id_attachment' => 9,
					'position'      => 1,
					'cover'         => 1,
					'legend'        => 'Front',
				),
			),
			'availability'        => self::card()['availability'],
			'minimal_quantity'    => 1,
			'default_combination' => 0,
			'online_only'         => false,
			'on_sale'             => false,
			'can_buy'             => true,
			'customizable'        => 0,
			'customization'       => array(
				array(
					'id_customization_field' => 2,
					'type'                   => 1,
					'required'               => 1,
					'name'                   => 'Engraving',
				),
			),
			'quantity_discounts'  => array(),
			'features'            => array(),
			'attachments'         => array(),
			'pack'                => array(),
			'groups'              => array(),
			'picker'              => array(
				'default'      => 0,
				'combinations' => array(
					array(
						'id'               => 11,
						'attributes'       => array( 3 ),
						'reference'        => 'MUG-1-R',
						'price'            => '13,00 €',
						'old_price'        => '',
						'reduction'        => '',
						'images'           => array( 9 ),
						'availability'     => self::card()['availability'],
						'minimal_quantity' => 1,
						'wholesale_price'  => 2.0,
					),
				),
			),
			'manufacturer'        => null,
			'canonical'           => 'https://shop.test/p/mug',
			'breadcrumb'          => array(),
			'meta_title'          => 'Mug',
			'meta_description'    => 'A mug',
			'wholesale_price'     => 3.0,
			'supplier_reference'  => 'SUP-9',
		) + self::price();
		$product = $this->serializer()->product(
			$view,
			array(
				'slug'         => 'mug',
				'regular'      => 15.0,
				'tax_included' => true,
				'combinations' => array(
					11 => array(
						'amount'  => 13.0,
						'regular' => 13.0,
					),
				),
				'accessories'  => array(),
			)
		);
		$this->assertSame( ApiSerializer::PRODUCT_KEYS, array_keys( $product ) );
		$this->assertSame( array( 'id', 'attributes', 'reference', 'price', 'images', 'availability', 'minimal_quantity' ), array_keys( $product['combinations'][0] ) );
		$this->assertSame( 13.0, $product['combinations'][0]['price']['amount'] );
		$this->assertSame( array( 'id', 'type', 'required', 'name' ), array_keys( $product['customization_fields'][0] ) );
		$this->assertSame( 'text', $product['customization_fields'][0]['type'] );
		$this->assertSame( 'Front', $product['images'][0]['alt'] );
		$this->assertNoSecrets( $product );
	}

	public function test_category_keys(): void {
		$row = array(
			'id_category'      => 5,
			'id_parent'        => 2,
			'name'             => 'Cups',
			'description'      => 'All cups',
			'link_rewrite'     => 'cups',
			'id_image'         => 0,
			'meta_title'       => '',
			'meta_description' => '',
			'level_depth'      => 2,
			'position'         => 1,
			'active'           => 1,
			'nleft'            => 3,
		);
		$out = $this->serializer()->category( $row, 'https://shop.test/c/cups', 2 );
		$this->assertSame( ApiSerializer::CATEGORY_KEYS, array_keys( $out ) );
		$this->assertNull( $out['image'] );
	}

	public function test_brand_keys_without_and_with_detail(): void {
		$row  = array(
			'id_manufacturer'   => 3,
			'name'              => 'Acme',
			'short_description' => 'Short',
			'description'       => 'Long',
			'id_image'          => 0,
			'meta_title'        => '',
			'meta_description'  => '',
			'active'            => 1,
			'date_add'          => '2026-01-01',
		);
		$list = $this->serializer()->brand( $row, 'manufacturer', 'https://shop.test/b/acme', false );
		$full = $this->serializer()->brand( $row, 'manufacturer', 'https://shop.test/b/acme', true );
		$this->assertSame( array( 'id', 'name', 'slug', 'url', 'image', 'short_description' ), array_keys( $list ) );
		$this->assertSame( array( 'id', 'name', 'slug', 'url', 'image', 'short_description', 'description', 'seo' ), array_keys( $full ) );
	}

	public function test_address_keys_never_carry_the_owner(): void {
		$row = array(
			'id_address'   => 8,
			'id_customer'  => 77,
			'alias'        => 'Home',
			'firstname'    => 'Ana',
			'lastname'     => 'B',
			'company'      => '',
			'vat_number'   => '',
			'address1'     => 'Main 1',
			'address2'     => '',
			'postcode'     => '11000',
			'city'         => 'Belgrade',
			'id_country'   => 1,
			'id_state'     => 0,
			'dni'          => '',
			'phone'        => '1',
			'phone_mobile' => '',
			'other'        => '',
			'deleted'      => 0,
		);
		$out = $this->serializer()->address( $row, array( 'Ana B', 'Main 1' ) );
		$this->assertSame( array_merge( array( 'id' ), ApiSerializer::ADDRESS_FIELDS, array( 'lines' ) ), array_keys( $out ) );
		$this->assertArrayNotHasKey( 'id_customer', $out );
		$this->assertSame( 1, $out['id_country'] );
	}

	/**
	 * Fails when any secret key appears anywhere in the data.
	 *
	 * @param array<mixed> $data Data.
	 */
	private function assertNoSecrets( array $data ): void {
		$json = (string) json_encode( $data );
		foreach ( self::SECRET as $key ) {
			$this->assertStringNotContainsString( '"' . $key . '"', $json, $key . ' leaked' );
		}
	}
}
