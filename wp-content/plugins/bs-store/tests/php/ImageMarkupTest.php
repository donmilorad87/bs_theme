<?php
/**
 * Tests for the store's image markup: picked file, width/height, srcset, WebP sources, placeholder.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Tests;

use BlazingSun\Store\Service\Images\ImageMarkup;
use PHPUnit\Framework\TestCase;

final class ImageMarkupTest extends TestCase {

	private const BASE = 'https://shop.test/wp-content/uploads/2026/12';

	/**
	 * Metadata of a 1000 × 1000 AVIF upload with WordPress sizes and store sizes (JPEG + a WebP copy).
	 *
	 * @param bool $store_sizes Include the store sizes.
	 * @return array<string,mixed>
	 */
	private function meta( bool $store_sizes = true ): array {
		$size  = static fn( string $file, int $w, int $h, string $mime, string $webp = '' ): array => array(
			'file'      => $file,
			'width'     => $w,
			'height'    => $h,
			'mime-type' => $mime,
		) + ( '' === $webp ? array() : array(
			'bs_store_source' => array(
				'file'      => $webp,
				'mime-type' => 'image/webp',
			),
		) );
		$sizes = array(
			'thumbnail' => $size( 'a-150x150.avif', 150, 150, 'image/avif' ),
			'medium'    => $size( 'a-300x300.avif', 300, 300, 'image/avif' ),
		);
		if ( $store_sizes ) {
			$sizes['bs-store-home']     = $size( 'a-250x250.jpg', 250, 250, 'image/jpeg', 'a-250x250.webp' );
			$sizes['bs-store-home-2x']  = $size( 'a-500x500.jpg', 500, 500, 'image/jpeg', 'a-500x500.webp' );
			$sizes['bs-store-cart']     = $size( 'a-80x80.jpg', 80, 80, 'image/jpeg', 'a-80x80.webp' );
			$sizes['bs-store-category'] = $size( 'a-217x217.jpg', 217, 217, 'image/jpeg' );
		}

		return array(
			'width'     => 1000,
			'height'    => 1000,
			'file'      => '2026/12/a.avif',
			'mime-type' => 'image/avif',
			'sizes'     => $sizes,
		);
	}

	public function testPicksTheStoreSizeWithItsDimensions(): void {
		$image = ImageMarkup::pick( $this->meta(), self::BASE, 'bs-store-home', array( 250, 250 ) );

		$this->assertNotNull( $image );
		$this->assertSame( self::BASE . '/a-250x250.jpg', $image['url'] );
		$this->assertSame( 250, $image['width'] );
		$this->assertSame( 250, $image['height'] );
		$this->assertSame( 'image/jpeg', $image['mime'] );
	}

	public function testSrcsetHoldsSameFormatSameShapeFilesOnly(): void {
		$image = ImageMarkup::pick( $this->meta(), self::BASE, 'bs-store-home', array( 250, 250 ) );

		$this->assertSame(
			self::BASE . '/a-80x80.jpg 80w, ' . self::BASE . '/a-217x217.jpg 217w, ' . self::BASE . '/a-250x250.jpg 250w, ' . self::BASE . '/a-500x500.jpg 500w',
			$image['srcset'],
			'AVIF WordPress sizes and the AVIF original are left out of the JPEG srcset'
		);
		$this->assertSame(
			self::BASE . '/a-80x80.webp 80w, ' . self::BASE . '/a-250x250.webp 250w, ' . self::BASE . '/a-500x500.webp 500w',
			$image['sources']['image/webp']
		);
	}

	public function testMissingStoreSizeFallsBackToTheSmallestFileThatCoversTheBox(): void {
		$image = ImageMarkup::pick( $this->meta( false ), self::BASE, 'bs-store-home', array( 250, 250 ) );

		$this->assertSame( self::BASE . '/a-300x300.avif', $image['url'], 'not regenerated yet: WordPress medium covers 250' );
		$this->assertSame( 250, $image['width'], 'shown at the type size, so the layout does not move' );
		$this->assertSame( 250, $image['height'] );
		$this->assertSame( array(), $image['sources'] );
	}

	public function testBoxLargerThanEveryFileUsesTheOriginalWithoutUpscaling(): void {
		$meta  = $this->meta( false );
		$image = ImageMarkup::pick( $meta, self::BASE, 'bs-store-thickbox', array( 1600, 1600 ) );

		$this->assertSame( self::BASE . '/a.avif', $image['url'] );
		$this->assertSame( 1000, $image['width'] );
	}

	public function testWideBoxFitsAPortraitImage(): void {
		$this->assertSame( array( 217, 217 ), ImageMarkup::fit( 1000, 1000, array( 870, 217 ) ) );
		$this->assertSame( array( 200, 400 ), ImageMarkup::fit( 500, 1000, array( 0, 400 ) ) );
		$this->assertSame( array( 300, 150 ), ImageMarkup::fit( 300, 150, array( 800, 800 ) ), 'never upscaled' );
		$this->assertSame( array( 0, 0 ), ImageMarkup::fit( 0, 0, array( 80, 80 ) ) );
	}

	public function testHtmlIsAPictureWithAWebpSourceAndASizedImg(): void {
		$image = ImageMarkup::pick( $this->meta(), self::BASE, 'bs-store-home', array( 250, 250 ) );
		$html  = ImageMarkup::html(
			$image,
			array(
				'alt'     => 'Candle "Amber"',
				'loading' => 'lazy',
			)
		);

		$this->assertStringStartsWith( '<picture><source type="image/webp" srcset="', $html );
		$this->assertStringContainsString( ' sizes="(max-width: 250px) 100vw, 250px"', $html );
		$this->assertStringContainsString( '<img src="' . self::BASE . '/a-250x250.jpg" width="250" height="250" alt="Candle &quot;Amber&quot;"', $html );
		$this->assertStringContainsString( ' loading="lazy" decoding="async"', $html );
		$this->assertStringEndsWith( '></picture>', $html );
	}

	public function testMainImageIsEagerWithHighPriorityAndNoPictureWithoutSources(): void {
		$image = ImageMarkup::pick( $this->meta(), self::BASE, 'bs-store-category', array( 870, 217 ) );
		$html  = ImageMarkup::html(
			$image,
			array(
				'alt'           => '',
				'loading'       => 'eager',
				'fetchpriority' => 'high',
				'class'         => 'bs-store-x',
			)
		);

		$this->assertStringStartsWith( '<img ', $html );
		$this->assertStringContainsString( 'loading="eager" decoding="async" fetchpriority="high" class="bs-store-x"', $html );
		$this->assertStringContainsString( 'width="217" height="217"', $html );
	}

	public function testPlaceholderKeepsTheBoxAndIsNeverABrokenImage(): void {
		$html = ImageMarkup::placeholder( 'https://shop.test/no-picture.svg', array( 250, 250 ), 'Candle' );

		$this->assertSame( '<img src="https://shop.test/no-picture.svg" width="250" height="250" alt="Candle" class="bs-store-image-placeholder" loading="lazy" decoding="async">', $html );
		$this->assertStringContainsString( 'width="125" height="125"', ImageMarkup::placeholder( 'x.svg', array( 0, 125 ), '' ), 'a 0 side copies the other' );
	}

	public function testMetadataWithoutFileGivesNothing(): void {
		$this->assertNull( ImageMarkup::pick( array(), self::BASE, 'bs-store-home', array( 250, 250 ) ) );
	}
}
