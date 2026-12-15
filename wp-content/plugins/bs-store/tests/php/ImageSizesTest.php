<?php
/**
 * Tests for the mapping of store image types to WordPress image sizes.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Tests;

use BlazingSun\Store\Service\Images\ImageSizes;
use PHPUnit\Framework\TestCase;

final class ImageSizesTest extends TestCase {

	/**
	 * Image type rows as the table holds them.
	 *
	 * @return array<int,array<string,int|string>>
	 */
	private function rows(): array {
		$row = static fn( int $id, string $name, int $w, int $h, array $on, int $alias_of = 0 ): array => array(
			'id_image_type'        => $id,
			'name'                 => $name,
			'width'                => $w,
			'height'               => $h,
			'products'             => (int) in_array( 'products', $on, true ),
			'categories'           => (int) in_array( 'categories', $on, true ),
			'manufacturers'        => (int) in_array( 'manufacturers', $on, true ),
			'suppliers'            => (int) in_array( 'suppliers', $on, true ),
			'stores'               => (int) in_array( 'stores', $on, true ),
			'id_image_type_parent' => $alias_of,
		);

		return array(
			$row( 1, 'cart', 80, 80, array( 'products' ) ),
			$row( 3, 'medium', 125, 125, array( 'products', 'categories', 'stores' ) ),
			$row( 7, 'category', 870, 217, array( 'categories' ) ),
			$row( 9, 'Mini Cart', 0, 0, array( 'products' ), 1 ),
		);
	}

	public function testEveryTypeBecomesAPrefixedSizeThatFitsWithoutCropping(): void {
		$sizes = ( new ImageSizes( $this->rows(), ImageSizes::METHOD_AUTO, false ) )->wp_sizes();

		$this->assertSame(
			array(
				'bs-store-cart'     => array( 80, 80, false ),
				'bs-store-medium'   => array( 125, 125, false ),
				'bs-store-category' => array( 870, 217, false ),
			),
			$sizes,
			'an alias gets no size of its own'
		);
	}

	public function testGenerationMethodDrivesOneSide(): void {
		$width  = ( new ImageSizes( $this->rows(), ImageSizes::METHOD_WIDTH, false ) )->wp_sizes();
		$height = ( new ImageSizes( $this->rows(), ImageSizes::METHOD_HEIGHT, false ) )->wp_sizes();

		$this->assertSame( array( 870, 0, false ), $width['bs-store-category'] );
		$this->assertSame( array( 0, 217, false ), $height['bs-store-category'] );
	}

	public function testHighResolutionAddsADoubleSize(): void {
		$sizes = ( new ImageSizes( $this->rows(), ImageSizes::METHOD_AUTO, true ) )->wp_sizes();

		$this->assertSame( array( 160, 160, false ), $sizes['bs-store-cart-2x'] );
		$this->assertCount( 6, $sizes );
	}

	public function testTypeNameResolvesToItsSizeAndAliasesToTheirParent(): void {
		$sizes = new ImageSizes( $this->rows(), ImageSizes::METHOD_AUTO, false );

		$this->assertSame( 'bs-store-medium', $sizes->size( 'medium' ) );
		$this->assertSame( 'bs-store-cart', $sizes->size( 'Mini Cart' ), 'alias' );
		$this->assertSame( array( 80, 80 ), $sizes->box( 'Mini Cart' ) );
		$this->assertNull( $sizes->size( 'thickbox' ), 'unknown type' );
		$this->assertNull( $sizes->box( 'thickbox' ) );
	}

	public function testSizesOfAnEntityAndOfOneType(): void {
		$sizes = new ImageSizes( $this->rows(), ImageSizes::METHOD_AUTO, true );

		$this->assertSame( array( 'bs-store-medium', 'bs-store-medium-2x', 'bs-store-category', 'bs-store-category-2x' ), $sizes->for_entity( 'categories' ) );
		$this->assertSame( array( 'bs-store-cart', 'bs-store-cart-2x' ), $sizes->for_entity( 'products', 1 ) );
		$this->assertSame( array(), $sizes->for_entity( 'suppliers' ) );
		$this->assertSame( array(), $sizes->for_entity( 'nonsense' ) );
		$this->assertSame( array( 'bs-store-cart', 'bs-store-cart-2x', 'bs-store-medium', 'bs-store-medium-2x', 'bs-store-category', 'bs-store-category-2x' ), $sizes->all() );
	}

	public function testNamesAreTurnedIntoSafeSizeNames(): void {
		$this->assertSame( 'bs-store-mini-cart', ImageSizes::size_name( 'Mini Cart' ) );
		$this->assertSame( 'bs-store-home_default', ImageSizes::size_name( 'home_default' ) );
	}

	public function testFallbackFormatOfAModernOriginalIsJpeg(): void {
		$this->assertSame( 'image/jpeg', ImageSizes::fallback_mime( 'image/avif' ) );
		$this->assertSame( 'image/jpeg', ImageSizes::fallback_mime( 'image/webp' ) );
		$this->assertSame( 'image/png', ImageSizes::fallback_mime( 'image/png' ), 'keeps transparency' );
		$this->assertSame( 'image/jpeg', ImageSizes::fallback_mime( 'image/jpeg' ) );
		$this->assertSame( 'image/webp', ImageSizes::mime( 'webp' ) );
		$this->assertSame( 'image/jpeg', ImageSizes::mime( 'jpg' ) );
		$this->assertSame( '', ImageSizes::mime( 'bmp' ) );
	}
}
