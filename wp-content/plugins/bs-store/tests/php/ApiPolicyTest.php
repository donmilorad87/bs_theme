<?php
/**
 * Tests of Service\Api\ApiPolicy: the security decisions of the headless store API.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Tests;

use BlazingSun\Store\Service\Api\ApiPolicy;
use PHPUnit\Framework\TestCase;

final class ApiPolicyTest extends TestCase {

	/**
	 * Every combination of the nonce rule: [headless, browser cookies, nonce valid, expected].
	 *
	 * @return array<string,array{0:bool,1:bool,2:bool,3:bool}>
	 */
	public static function nonce_matrix(): array {
		return array(
			'off, no cookie, no nonce'      => array( false, false, false, false ),
			'off, no cookie, nonce'         => array( false, false, true, true ),
			'off, cookie, no nonce'         => array( false, true, false, false ),
			'off, cookie, nonce'            => array( false, true, true, true ),
			'on, header only, no nonce'     => array( true, false, false, true ),
			'on, header only, nonce'        => array( true, false, true, true ),
			'on, cookie, no nonce'          => array( true, true, false, false ),
			'on, cookie + header, no nonce' => array( true, true, false, false ),
			'on, cookie + header, nonce'    => array( true, true, true, true ),
		);
	}

	/**
	 * @dataProvider nonce_matrix
	 */
	public function test_change_allowed_matrix( bool $headless, bool $cookies, bool $nonce_ok, bool $expected ): void {
		$this->assertSame( $expected, ApiPolicy::change_allowed( $headless, $cookies, $nonce_ok ) );
	}

	public function test_cookie_mode(): void {
		$this->assertTrue( ApiPolicy::cookie_mode( false, false, false ), 'switch off: always the cookie' );
		$this->assertTrue( ApiPolicy::cookie_mode( true, true, false ), 'a browser cookie' );
		$this->assertTrue( ApiPolicy::cookie_mode( true, false, true ), 'the storefront script sends the nonce' );
		$this->assertFalse( ApiPolicy::cookie_mode( true, false, false ), 'app: no cookie, no nonce' );
	}

	public function test_cart_value_uses_header_only_in_header_mode(): void {
		$this->assertSame( '5:abc', ApiPolicy::cart_value( true, '5:abc', '9:zzz' ) );
		$this->assertSame( '9:zzz', ApiPolicy::cart_value( false, '', '9:zzz' ) );
		$this->assertSame( '', ApiPolicy::cart_value( false, '5:abc', '' ), 'the cookie is ignored in header mode' );
	}

	public function test_bearer(): void {
		$this->assertTrue( ApiPolicy::is_bearer( 'Bearer abc.def.ghi' ) );
		$this->assertFalse( ApiPolicy::is_bearer( 'bearer' ) );
		$this->assertFalse( ApiPolicy::is_bearer( 'Basic abc' ) );
		$this->assertFalse( ApiPolicy::is_bearer( '' ) );
	}

	public function test_list_splits_lines_and_commas(): void {
		$this->assertSame( array( 'https://a.test', 'https://b.test' ), ApiPolicy::split_list( " https://a.test\n\nhttps://b.test, https://a.test " ) );
		$this->assertSame( array(), ApiPolicy::split_list( '' ) );
	}

	public function test_normalise_origin(): void {
		$this->assertSame( 'https://app.example.com', ApiPolicy::normalise_origin( 'HTTPS://App.Example.com/' ) );
		$this->assertSame( 'http://localhost:3000', ApiPolicy::normalise_origin( 'http://localhost:3000' ) );
		$this->assertSame( '', ApiPolicy::normalise_origin( 'null' ) );
		$this->assertSame( '', ApiPolicy::normalise_origin( 'ftp://x.test' ) );
		$this->assertSame( '', ApiPolicy::normalise_origin( 'https://x.test/path' ), 'an origin has no path' );
		$this->assertSame( '', ApiPolicy::normalise_origin( 'https://user@x.test' ) );
	}

	public function test_origin_allowed(): void {
		$allowed = array( 'https://app.example.com', 'http://localhost:3000/' );
		$this->assertTrue( ApiPolicy::origin_allowed( 'https://app.example.com', $allowed ) );
		$this->assertTrue( ApiPolicy::origin_allowed( 'http://localhost:3000', $allowed ) );
		$this->assertFalse( ApiPolicy::origin_allowed( 'https://app.example.com.evil.test', $allowed ) );
		$this->assertFalse( ApiPolicy::origin_allowed( 'http://app.example.com', $allowed ), 'scheme counts' );
		$this->assertFalse( ApiPolicy::origin_allowed( 'http://localhost:3001', $allowed ), 'port counts' );
		$this->assertFalse( ApiPolicy::origin_allowed( 'null', array( 'null' ) ) );
		$this->assertFalse( ApiPolicy::origin_allowed( 'https://any.test', array( '*' ) ), 'no wildcard' );
		$this->assertFalse( ApiPolicy::origin_allowed( 'https://app.example.com', array() ), 'empty list: same origin only' );
	}

	public function test_return_url_allowed_needs_a_listed_prefix_on_a_boundary(): void {
		$prefixes = array( 'myshop://checkout', 'https://app.example.com/return/', 'https://web.example.com' );
		$this->assertTrue( ApiPolicy::return_url_allowed( 'myshop://checkout', $prefixes ) );
		$this->assertTrue( ApiPolicy::return_url_allowed( 'myshop://checkout/done?x=1', $prefixes ) );
		$this->assertTrue( ApiPolicy::return_url_allowed( 'https://app.example.com/return/stripe', $prefixes ) );
		$this->assertTrue( ApiPolicy::return_url_allowed( 'https://web.example.com/thanks', $prefixes ) );
		$this->assertFalse( ApiPolicy::return_url_allowed( 'https://web.example.com.evil.test/', $prefixes ), 'host continues past the prefix' );
		$this->assertFalse( ApiPolicy::return_url_allowed( 'https://web.example.com@evil.test/', $prefixes ) );
		$this->assertFalse( ApiPolicy::return_url_allowed( 'myshop://checkoutevil', $prefixes ) );
		$this->assertFalse( ApiPolicy::return_url_allowed( 'https://evil.test/?u=https://web.example.com', $prefixes ) );
		$this->assertFalse( ApiPolicy::return_url_allowed( "https://web.example.com/\nLocation: x", $prefixes ), 'control characters' );
		$this->assertFalse( ApiPolicy::return_url_allowed( 'https://web.example.com\\@evil.test', $prefixes ), 'backslash' );
		$this->assertFalse( ApiPolicy::return_url_allowed( 'javascript:alert(1)', array( 'javascript:' ) ), 'script schemes never' );
		$this->assertFalse( ApiPolicy::return_url_allowed( 'https://web.example.com', array() ), 'empty list allows nothing' );
		$this->assertFalse( ApiPolicy::return_url_allowed( '', $prefixes ) );
	}

	public function test_setting_checks(): void {
		$this->assertTrue( ApiPolicy::origins_valid( '' ) );
		$this->assertTrue( ApiPolicy::origins_valid( "https://a.test\nhttp://localhost:3000" ) );
		$this->assertFalse( ApiPolicy::origins_valid( '*' ) );
		$this->assertFalse( ApiPolicy::origins_valid( 'https://a.test/path' ) );
		$this->assertTrue( ApiPolicy::return_prefixes_valid( "myshop://checkout\nhttps://app.test/return/" ) );
		$this->assertFalse( ApiPolicy::return_prefixes_valid( 'javascript:' ) );
		$this->assertFalse( ApiPolicy::return_prefixes_valid( 'https:' ), 'http(s) needs a host' );
		$this->assertFalse( ApiPolicy::return_prefixes_valid( '/relative' ) );
	}

	public function test_paging_bounds(): void {
		$this->assertSame( array( 1, 20 ), ApiPolicy::paging( 0, 20 ) );
		$this->assertSame( array( 3, 100 ), ApiPolicy::paging( 3, 500 ) );
		$this->assertSame( array( 1, 1 ), ApiPolicy::paging( -4, 0 ) );
		$this->assertSame( 0, ApiPolicy::total_pages( 0, 20 ) );
		$this->assertSame( 3, ApiPolicy::total_pages( 41, 20 ) );
	}

	public function test_missing_lists_every_open_point(): void {
		$facts = array(
			'has_items'     => true,
			'stock_errors'  => 0,
			'below_minimum' => false,
			'has_customer'  => false,
			'addresses_ok'  => false,
			'is_virtual'    => false,
			'carrier_ok'    => false,
			'tos_required'  => true,
		);
		$this->assertSame( array( 'customer', 'address', 'carrier', 'tos' ), ApiPolicy::missing( $facts ) );
		$this->assertSame( array( 'empty' ), ApiPolicy::missing( array( 'has_items' => false ) + $facts + array( 'has_customer' => true ) ) );
		$ready = array(
			'has_customer' => true,
			'addresses_ok' => true,
			'is_virtual'   => true,
			'tos_required' => false,
		) + $facts;
		$this->assertSame( array(), ApiPolicy::missing( $ready ) );
	}
}
