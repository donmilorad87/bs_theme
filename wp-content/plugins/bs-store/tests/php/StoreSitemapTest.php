<?php
/**
 * Tests of the pure parts of Service\StoreSitemap.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Tests;

use BlazingSun\Store\Service\StoreSitemap;
use PHPUnit\Framework\TestCase;

final class StoreSitemapTest extends TestCase {

	public function test_lastmod_is_w3c_and_zero_dates_are_dropped(): void {
		$zone = new \DateTimeZone( '+01:00' );
		$this->assertSame( '2026-03-04T05:06:07+01:00', StoreSitemap::lastmod( '2026-03-04 05:06:07', $zone ) );
		$this->assertSame( '', StoreSitemap::lastmod( '0000-00-00 00:00:00', $zone ) );
		$this->assertSame( '', StoreSitemap::lastmod( '', $zone ) );
		$this->assertSame( '', StoreSitemap::lastmod( 'garbage', $zone ) );
	}

	public function test_urls_move_to_another_language_root(): void {
		$urls = array(
			array( 'loc' => 'https://x.test/shop/' ),
			array(
				'loc'     => 'https://x.test/shop/boot/',
				'lastmod' => '2026-01-01T00:00:00+00:00',
			),
			array( 'loc' => 'https://elsewhere.test/shop/' ),
		);
		$this->assertSame(
			array(
				array( 'loc' => 'https://x.test/en/shop/' ),
				array(
					'loc'     => 'https://x.test/en/shop/boot/',
					'lastmod' => '2026-01-01T00:00:00+00:00',
				),
			),
			StoreSitemap::localize( $urls, 'https://x.test/', 'https://x.test/en/' )
		);
		$this->assertSame( array_slice( $urls, 0, 2 ), StoreSitemap::localize( $urls, 'https://x.test/', 'https://x.test/' ) );
	}
}
