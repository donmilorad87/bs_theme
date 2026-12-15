<?php
/**
 * Tests for StoreImages: missing files never print a broken image, API types carry their dimensions.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Tests;

use BlazingSun\Store\Service\Images\ImageSizes;
use BlazingSun\Store\Service\Images\StoreImages;
use PHPUnit\Framework\TestCase;

final class StoreImagesTest extends TestCase {

	private string $file = '';

	protected function setUp(): void {
		$this->file = (string) tempnam( sys_get_temp_dir(), 'bsimg' );
		$meta       = array(
			'width'  => 400,
			'height' => 400,
			'file'   => '2026/12/real.jpg',
			'sizes'  => array(
				'bs-store-home' => array(
					'file'      => 'real-250x250.jpg',
					'width'     => 250,
					'height'    => 250,
					'mime-type' => 'image/jpeg',
				),
			),
		);

		$GLOBALS['bs_store_test_attachments'] = array(
			10 => array(
				'mime' => 'image/jpeg',
				'path' => $this->file,
				'meta' => $meta,
			),
			// The imported Candle combination image: in the media library, file gone from disk.
			11 => array(
				'mime' => 'image/avif',
				'path' => '/nowhere/uploads/2026/12/2.avif',
				'meta' => array( 'file' => '2026/12/2.avif' ) + $meta,
			),
		);
	}

	protected function tearDown(): void {
		unset( $GLOBALS['bs_store_test_attachments'] );
		if ( is_file( $this->file ) ) {
			unlink( $this->file );
		}
	}

	private function images( bool $lazy = true ): StoreImages {
		$types = array(
			array(
				'id_image_type' => 4,
				'name'          => 'home',
				'width'         => 250,
				'height'        => 250,
				'products'      => 1,
			),
		);

		return new StoreImages( new ImageSizes( $types, ImageSizes::METHOD_AUTO, false ), $lazy, 'https://shop.test/no-picture.svg' );
	}

	public function testExistingImageIsPrintedInItsTypeAndLazyByDefault(): void {
		$html = $this->images()->html( 10, 'home', 'Candle' );

		$this->assertStringContainsString( 'src="https://shop.test/wp-content/uploads/2026/12/real-250x250.jpg" width="250" height="250" alt="Candle"', $html );
		$this->assertStringContainsString( 'loading="lazy"', $html );
		$this->assertStringNotContainsString( 'loading=', $this->images( false )->html( 10, 'home', '' ), 'lazy loading switched off' );
	}

	public function testMissingFileShowsThePlaceholderInTheTypeSize(): void {
		$images = $this->images();

		$this->assertTrue( $images->is_missing( 11 ) );
		$this->assertFalse( $images->is_missing( 10 ) );
		$this->assertFalse( $images->is_missing( 0 ), 'no image is not a missing image' );
		$this->assertStringContainsString( 'no-picture.svg" width="250" height="250" alt="Candle"', $images->html( 11, 'home', 'Candle' ) );
		$this->assertStringContainsString( 'no-picture.svg', $images->html( 0, 'home', '' ) );
		$this->assertNull( $images->src( 11, 'home' ) );
	}

	public function testApiListsEveryTypeWithDimensions(): void {
		$types = $this->images()->all_types( 10 );

		$this->assertSame(
			array(
				'home' => array(
					'url'    => 'https://shop.test/wp-content/uploads/2026/12/real-250x250.jpg',
					'width'  => 250,
					'height' => 250,
					'mime'   => 'image/jpeg',
				),
			),
			$types
		);
		$this->assertSame( array(), $this->images()->all_types( 11 ) );
	}
}
