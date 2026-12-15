<?php
/**
 * Tests for the sitemap types added by plugins (filters bs_sitemap_types and bs_sitemap_urls).
 *
 * @package BlazingSun\Tests\Foundation
 */

declare(strict_types=1);

namespace BlazingSun\Tests\Foundation\Seo;

use BlazingSun\Seo\SitemapPages;
use PHPUnit\Framework\TestCase;

final class SitemapExtraTypesTest extends TestCase {

	protected function tearDown(): void {
		unset( $GLOBALS['bs_test_filters']['bs_sitemap_types'], $GLOBALS['bs_test_filters']['bs_sitemap_urls'] );
		parent::tearDown();
	}

	private function add_types( array $types ): void {
		$GLOBALS['bs_test_filters']['bs_sitemap_types'] = array( static fn(): array => $types );
	}

	public function test_no_plugin_adds_nothing(): void {
		$this->assertSame( array(), SitemapPages::extra_types() );
		$this->assertNull( SitemapPages::extra_urlset( 'store', 'en' ) );
	}

	public function test_only_simple_new_names_are_kept(): void {
		$this->add_types( array( 'store', 'store', 'page', 'Bad', 'x-y', 42, 'events' ) );
		$this->assertSame( array( 'store', 'events' ), SitemapPages::extra_types() );
	}

	public function test_urlset_lists_the_plugin_urls_escaped(): void {
		$this->add_types( array( 'store' ) );
		$GLOBALS['bs_test_filters']['bs_sitemap_urls'] = array(
			static fn(): array => array(
				array(
					'loc'     => 'https://x.test/shop/a?b=1"><x>',
					'lastmod' => '2026-01-02T03:04:05+00:00',
				),
				array( 'loc' => 'https://x.test/shop/b/' ),
				array( 'lastmod' => 'no loc' ),
				'junk',
			),
		);
		$xml = (string) SitemapPages::extra_urlset( 'store', 'en' );
		$this->assertStringContainsString( '<urlset', $xml );
		$this->assertSame( 2, substr_count( $xml, '<url>' ) );
		$this->assertStringNotContainsString( '<x>', $xml );
		$this->assertStringContainsString( '<lastmod>2026-01-02T03:04:05+00:00</lastmod>', $xml );
		$this->assertStringContainsString( '<loc>https://x.test/shop/b/</loc>', $xml );
		$this->assertNull( SitemapPages::extra_urlset( 'other', 'en' ) );
	}

	public function test_bad_lastmod_is_left_out(): void {
		$this->add_types( array( 'store' ) );
		$GLOBALS['bs_test_filters']['bs_sitemap_urls'] = array(
			static fn(): array => array(
				array(
					'loc'     => 'https://x.test/shop/',
					'lastmod' => '<script>',
				),
			),
		);
		$this->assertStringNotContainsString( 'lastmod', (string) SitemapPages::extra_urlset( 'store', 'en' ) );
	}
}
