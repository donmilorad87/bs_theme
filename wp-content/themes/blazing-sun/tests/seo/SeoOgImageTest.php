<?php
/**
 * Tests for SeoOgImage.
 *
 * Covers the get_image_url cascade: custom OG -> featured image -> auto-generated.
 * Tests invalidate() method for cache clearing.
 *
 * @package BlazingSun\Tests\Seo
 */

namespace BlazingSun\Tests\Seo;

use BlazingSun\Seo\SeoOgImage;

class SeoOgImageTest extends SeoTestCase {

	protected function setUp(): void {
		parent::setUp();

		/* Clean up any test OG images from prior runs */
		$dir = '/tmp/wp-stub-uploads/seo-og';
		if ( is_dir( $dir ) ) {
			$files = glob( $dir . '/og-*.png' );
			$max   = 50;
			$count = 0;

			if ( is_array( $files ) ) {
				foreach ( $files as $file ) {
					if ( $count >= $max ) {
						break; }
					++$count;
					if ( is_file( $file ) ) {
						unlink( $file );
					}
				}
			}
		}
	}

	/* ── get_image_url: invalid post ID ─────────────────────── */

	public function test_get_image_url_returns_empty_for_zero(): void {
		$result = SeoOgImage::get_image_url( 0 );
		$this->assertSame( '', $result );
	}

	public function test_get_image_url_returns_empty_for_negative(): void {
		$result = SeoOgImage::get_image_url( -1 );
		$this->assertSame( '', $result );
	}

	/* ── get_image_url: custom OG image has highest priority ── */

	public function test_get_image_url_returns_custom_og_image(): void {
		$this->createPost( 1, 'Test Page' );
		$this->setPostMeta( 1, 'bs_seo_og_image', 'https://example.com/custom-og.png' );

		$result = SeoOgImage::get_image_url( 1 );

		$this->assertEquals( 'https://example.com/custom-og.png', $result );
	}

	/* ── get_image_url: featured image is second priority ───── */

	public function test_get_image_url_returns_featured_image(): void {
		$this->createPost( 2, 'Featured Post' );
		$this->setPostMeta( 2, '_thumbnail_id', 100 );

		$result = SeoOgImage::get_image_url( 2 );

		$this->assertStringContainsString( 'thumb_2', $result );
	}

	/* ── get_image_url: custom OG takes precedence over featured ── */

	public function test_custom_og_takes_priority_over_featured(): void {
		$this->createPost( 3, 'Both Set' );
		$this->setPostMeta( 3, 'bs_seo_og_image', 'https://example.com/custom-priority.png' );
		$this->setPostMeta( 3, '_thumbnail_id', 200 );

		$result = SeoOgImage::get_image_url( 3 );

		$this->assertEquals( 'https://example.com/custom-priority.png', $result );
	}

	/* ── get_image_url: auto-generates when GD available ────── */

	public function test_get_image_url_auto_generates_with_gd(): void {
		if ( ! extension_loaded( 'gd' ) ) {
			$this->markTestSkipped( 'GD extension not available' );
		}

		$this->createPost( 4, 'Auto Generated' );

		$result = SeoOgImage::get_image_url( 4 );

		$this->assertNotEmpty( $result );
		$this->assertStringContainsString( 'seo-og', $result );
		$this->assertStringContainsString( 'og-4-', $result );
	}

	/* ── generate_image: creates file on disk ──────────────── */

	public function test_generate_image_creates_file(): void {
		if ( ! extension_loaded( 'gd' ) ) {
			$this->markTestSkipped( 'GD extension not available' );
		}

		$this->createPost( 5, 'Disk File Test' );

		$url = SeoOgImage::generate_image( 5 );

		$this->assertNotEmpty( $url );

		/* Verify file was actually created on disk */
		$expected_dir = '/tmp/wp-stub-uploads/seo-og';
		$files        = glob( $expected_dir . '/og-5-*.png' );
		$this->assertNotEmpty( $files, 'PNG file should be created on disk' );
	}

	/* ── generate_image: returns cached URL ────────────────── */

	public function test_generate_image_returns_cached(): void {
		if ( ! extension_loaded( 'gd' ) ) {
			$this->markTestSkipped( 'GD extension not available' );
		}

		$this->createPost( 6, 'Cached Image' );

		$first  = SeoOgImage::generate_image( 6 );
		$second = SeoOgImage::generate_image( 6 );

		$this->assertEquals( $first, $second, 'Second call should return cached URL' );
	}

	/* ── generate_image: null post returns empty ───────────── */

	public function test_generate_image_returns_empty_for_missing_post(): void {
		if ( ! extension_loaded( 'gd' ) ) {
			$this->markTestSkipped( 'GD extension not available' );
		}

		$result = SeoOgImage::generate_image( 999 );

		$this->assertSame( '', $result );
	}

	/* ── invalidate: removes cached files ─────────────────── */

	public function test_invalidate_removes_cached_files(): void {
		if ( ! extension_loaded( 'gd' ) ) {
			$this->markTestSkipped( 'GD extension not available' );
		}

		$this->createPost( 7, 'Invalidation Test' );

		/* Generate image first */
		SeoOgImage::generate_image( 7 );

		$dir          = '/tmp/wp-stub-uploads/seo-og';
		$files_before = glob( $dir . '/og-7-*.png' );
		$this->assertNotEmpty( $files_before, 'File should exist before invalidation' );

		/* Invalidate */
		SeoOgImage::invalidate( 7 );

		$files_after = glob( $dir . '/og-7-*.png' );
		$this->assertEmpty( $files_after, 'File should be removed after invalidation' );
	}

	/* ── invalidate: safe when directory missing ──────────── */

	public function test_invalidate_safe_when_dir_missing(): void {
		/* Should not throw even if directory doesn't exist */
		SeoOgImage::invalidate( 9999 );
		$this->assertTrue( true );
	}

	/* ── Constants ────────────────────────────────────────── */

	public function test_dimensions_constants(): void {
		$this->assertEquals( 1200, SeoOgImage::WIDTH );
		$this->assertEquals( 630, SeoOgImage::HEIGHT );
	}

	public function test_upload_dir_constant(): void {
		$this->assertEquals( 'seo-og', SeoOgImage::UPLOAD_DIR );
	}
}
