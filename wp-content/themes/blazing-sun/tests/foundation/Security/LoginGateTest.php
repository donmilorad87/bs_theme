<?php

declare(strict_types=1);

namespace BlazingSun\Tests\Foundation\Security;

use BlazingSun\Security\LoginGate;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

final class LoginGateTest extends TestCase {

	private const SLUG = 'my-secret-door';
	private const KEY  = 'test-key';
	private const NOW  = 1_800_000_000;

	/** @param array<string, mixed> $overrides */
	private function decide( array $overrides ): string {
		return LoginGate::decide(
			array_merge(
				array(
					'slug'         => self::SLUG,
					'path'         => 'some-page',
					'is_login'     => false,
					'is_admin'     => false,
					'logged_in'    => false,
					'action'       => '',
					'cookie_valid' => false,
				),
				$overrides,
			),
		);
	}

	public function test_slug_is_cleaned_and_lowercased(): void {
		$this->assertSame( 'my-secret-door', LoginGate::normalize_slug( ' /My-Secret-Door/ ' ) );
	}

	/** @dataProvider bad_slugs */
	public function test_bad_slugs_are_rejected( string $slug ): void {
		$this->expectException( InvalidArgumentException::class );
		LoginGate::normalize_slug( $slug );
	}

	/** @return array<string, array{string}> */
	public static function bad_slugs(): array {
		return array(
			'empty'       => array( '' ),
			'too short'   => array( 'door' ),
			'too long'    => array( str_repeat( 'a', 65 ) ),
			'has a slash' => array( 'secret/door-here' ),
			'has a dot'   => array( 'secret.door.php' ),
			'has a space' => array( 'secret door here' ),
			'wp prefix'   => array( 'wp-my-secret-door' ),
			'guessable'   => array( 'administrator' ),
			'guessable 2' => array( 'dashboard' ),
		);
	}

	public function test_generated_slug_is_valid_and_random(): void {
		$one = LoginGate::generate_slug();
		$two = LoginGate::generate_slug();

		$this->assertSame( $one, LoginGate::normalize_slug( $one ) );
		$this->assertNotSame( $one, $two );
		$this->assertGreaterThanOrEqual( 20, strlen( $one ) );
	}

	public function test_token_is_valid_until_it_expires(): void {
		$token = LoginGate::token( self::NOW + 60, self::SLUG, self::KEY );

		$this->assertTrue( LoginGate::is_valid_token( $token, self::NOW, self::SLUG, self::KEY ) );
		$this->assertFalse( LoginGate::is_valid_token( $token, self::NOW + 61, self::SLUG, self::KEY ) );
	}

	public function test_token_is_rejected_when_forged_or_for_another_slug_or_key(): void {
		$token = LoginGate::token( self::NOW + 60, self::SLUG, self::KEY );
		// Same signature, later expiry.
		$stretched = ( self::NOW + 9999 ) . substr( $token, (int) strpos( $token, '.' ) );

		$this->assertFalse( LoginGate::is_valid_token( $stretched, self::NOW, self::SLUG, self::KEY ) );
		$this->assertFalse( LoginGate::is_valid_token( $token, self::NOW, 'another-secret', self::KEY ) );
		$this->assertFalse( LoginGate::is_valid_token( $token, self::NOW, self::SLUG, 'other-key' ) );
		$this->assertFalse( LoginGate::is_valid_token( '', self::NOW, self::SLUG, self::KEY ) );
		$this->assertFalse( LoginGate::is_valid_token( 'garbage', self::NOW, self::SLUG, self::KEY ) );
		$this->assertFalse( LoginGate::is_valid_token( '.abc', self::NOW, self::SLUG, self::KEY ) );
	}

	public function test_secret_address_opens_the_gate(): void {
		$this->assertSame( LoginGate::OPEN, $this->decide( array( 'path' => self::SLUG ) ) );
		$this->assertSame( LoginGate::OPEN, $this->decide( array( 'path' => '/My-Secret-Door/' ) ) );
	}

	public function test_ordinary_pages_are_left_alone(): void {
		$this->assertSame( LoginGate::ALLOW, $this->decide( array() ) );
		$this->assertSame( LoginGate::ALLOW, $this->decide( array( 'path' => self::SLUG . '/more' ) ) );
	}

	public function test_login_and_admin_are_blocked_without_the_cookie(): void {
		$this->assertSame( LoginGate::BLOCK, $this->decide( array( 'is_login' => true ) ) );
		$this->assertSame( LoginGate::BLOCK, $this->decide( array( 'is_admin' => true ) ) );
		$this->assertSame(
			LoginGate::BLOCK,
			$this->decide(
				array(
					'is_login' => true,
					'action'   => 'lostpassword',
				)
			)
		);
		$this->assertSame(
			LoginGate::BLOCK,
			$this->decide(
				array(
					'is_login' => true,
					'action'   => 'register',
				)
			)
		);
	}

	public function test_login_and_admin_are_allowed_with_the_cookie_or_a_session(): void {
		$this->assertSame(
			LoginGate::ALLOW,
			$this->decide(
				array(
					'is_login'     => true,
					'cookie_valid' => true,
				)
			)
		);
		$this->assertSame(
			LoginGate::ALLOW,
			$this->decide(
				array(
					'is_admin'     => true,
					'cookie_valid' => true,
				)
			)
		);
		$this->assertSame(
			LoginGate::ALLOW,
			$this->decide(
				array(
					'is_admin'  => true,
					'logged_in' => true,
				)
			)
		);
		$this->assertSame(
			LoginGate::ALLOW,
			$this->decide(
				array(
					'is_login'  => true,
					'logged_in' => true,
					'action'    => 'logout',
				)
			)
		);
	}

	public function test_visitor_actions_on_the_login_file_keep_working(): void {
		// Password-protected posts and privacy-request confirmation links go through wp-login.php.
		$this->assertSame(
			LoginGate::ALLOW,
			$this->decide(
				array(
					'is_login' => true,
					'action'   => 'postpass',
				)
			)
		);
		$this->assertSame(
			LoginGate::ALLOW,
			$this->decide(
				array(
					'is_login' => true,
					'action'   => 'confirmaction',
				)
			)
		);
	}

	public function test_nothing_happens_without_a_slug(): void {
		$this->assertSame(
			LoginGate::ALLOW,
			$this->decide(
				array(
					'slug'     => '',
					'is_login' => true,
				)
			)
		);
		$this->assertSame(
			LoginGate::ALLOW,
			$this->decide(
				array(
					'slug' => '',
					'path' => '',
				)
			)
		);
	}
}
