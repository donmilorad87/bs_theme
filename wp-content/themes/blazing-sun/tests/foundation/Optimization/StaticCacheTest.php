<?php

declare(strict_types=1);

namespace BlazingSun\Tests\Foundation\Optimization;

use BlazingSun\Optimization\StaticCacheInstaller;
use PHPUnit\Framework\TestCase;

require_once dirname( __DIR__, 3 ) . '/includes/Optimization/static-cache-serve.php';

/**
 * The static HTML cache answers without WordPress, so its "who may get a
 * cached page" rules are the only protection against showing one visitor's
 * page to another.
 */
final class StaticCacheTest extends TestCase {

	private string $dir;

	protected function setUp(): void {
		$this->dir = sys_get_temp_dir() . '/bs-static-test-' . getmypid();
		foreach ( array( '', '/en/blog' ) as $page ) {
			if ( ! is_dir( $this->dir . $page ) ) {
				mkdir( $this->dir . $page, 0777, true );
			}
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- test fixture.
			file_put_contents( $this->dir . $page . '/index.html', '<html></html>' );
		}
	}

	private function lookup( string $uri, array $cookies = array(), string $method = 'GET' ): string {
		return bs_static_cache_lookup(
			array(
				'REQUEST_METHOD' => $method,
				'REQUEST_URI'    => $uri,
			),
			$cookies,
			$this->dir
		);
	}

	public function test_anonymous_visitor_gets_the_cached_page(): void {
		$this->assertSame( $this->dir . '/index.html', $this->lookup( '/' ) );
		$this->assertSame( $this->dir . '/en/blog/index.html', $this->lookup( '/en/blog/' ) );
		$this->assertSame( $this->dir . '/en/blog/index.html', $this->lookup( '/en/blog', array(), 'HEAD' ) );
		$this->assertSame( '', $this->lookup( '/not-cached-yet/' ) );
	}

	/** @dataProvider never_served */
	public function test_request_is_left_to_wordpress( string $uri, array $cookies, string $method ): void {
		$this->assertSame( '', $this->lookup( $uri, $cookies, $method ) );
	}

	/** @return array<string, array{string, array<string, string>, string}> */
	public static function never_served(): array {
		return array(
			'logged-in user'       => array( '/', array( 'wordpress_logged_in_abc' => 'x' ), 'GET' ),
			'password-post cookie' => array( '/', array( 'wp-postpass_abc' => 'x' ), 'GET' ),
			'commenter cookie'     => array( '/', array( 'comment_author_abc' => 'x' ), 'GET' ),
			'form post'            => array( '/', array(), 'POST' ),
			'query string'         => array( '/?s=term', array(), 'GET' ),
			'admin'                => array( '/wp-admin/', array(), 'GET' ),
			'rest api'             => array( '/wp-json/blazing-sun/v1/search', array(), 'GET' ),
			'path traversal'       => array( '/en/../../wp-config/', array(), 'GET' ),
			'encoded traversal'    => array( '/en/%2e%2e/%2e%2e/secret/', array(), 'GET' ),
			'file, not a page'     => array( '/sitemap.xml', array(), 'GET' ),
		);
	}

	public function test_page_paths(): void {
		$this->assertSame( 'sr/autor', bs_static_cache_relative_path( '/sr/autor/' ) );
		/* Stored under the decoded name, because web servers match the decoded path. */
		$this->assertSame( 'sr/аутор', bs_static_cache_relative_path( '/sr/%D0%B0%D1%83%D1%82%D0%BE%D1%80/' ) );
		$this->assertSame( '', bs_static_cache_relative_path( '/wp-login.php' ) );
	}

	public function test_htaccess_block_goes_first_is_not_duplicated_and_can_be_removed(): void {
		$wordpress = "# BEGIN WordPress\nRewriteRule . /index.php [L]\n# END WordPress\n";
		$rules     = StaticCacheInstaller::rules( '/wp-content/cache/bs-static' );

		$once  = StaticCacheInstaller::with_block( $wordpress, $rules );
		$twice = StaticCacheInstaller::with_block( $once, $rules );

		$this->assertSame( $once, $twice );
		$this->assertLessThan( strpos( $once, '# BEGIN WordPress' ), strpos( $once, '# BEGIN BS Static Cache' ) );
		$this->assertStringContainsString( '%{DOCUMENT_ROOT}/wp-content/cache/bs-static%{REQUEST_URI}/index.html -f', $once );
		$this->assertSame( $wordpress, StaticCacheInstaller::with_block( $twice, '' ) );
	}
}
