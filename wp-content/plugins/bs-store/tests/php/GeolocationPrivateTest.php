<?php
/**
 * Geolocation for visitors on a private network (BS_GEOLOCATION_PRIVATE: unknown | skip | public) and the lookup of
 * the network's public address (Service\Geolocation\PublicAddress).
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Tests;

use BlazingSun\Store\Service\Geolocation\GeolocationRules;
use BlazingSun\Store\Service\Geolocation\PublicAddress;
use PHPUnit\Framework\TestCase;
use WP_Error;

require_once __DIR__ . '/fixtures/geolocation-stubs.php';

final class GeolocationPrivateTest extends TestCase {

	private const NOW = 1800000000;

	protected function setUp(): void {
		$GLOBALS['bs_store_test_http'] = array(
			'calls'     => array(),
			'responses' => array(),
		);
	}

	private static function answer( string $body, int $code = 200 ): array {
		return array(
			'response' => array( 'code' => $code ),
			'headers'  => array(),
			'body'     => $body,
		);
	}

	private static function rules( string $private_mode, ?\Closure $public_country, int $na_behavior = GeolocationRules::BEHAVIOR_NO_ORDER ): GeolocationRules {
		return new GeolocationRules( array( 'RS' ), GeolocationRules::BEHAVIOR_NO_CATALOG, $na_behavior, array( '66.249.66' ), $private_mode, $public_country );
	}

	// decide() for private addresses.

	public function test_unknown_gives_the_country_not_found_behaviour_and_never_asks_for_the_public_address(): void {
		$asked = false;
		$rules = self::rules(
			GeolocationRules::PRIVATE_UNKNOWN,
			static function () use ( &$asked ): ?string {
				$asked = true;
				return 'RS';
			}
		);

		$this->assertSame( GeolocationRules::NO_ORDER, $rules->decide( '192.168.0.106', null ) );
		$this->assertFalse( $asked );
	}

	public function test_skip_never_limits_a_private_address(): void {
		$rules = self::rules( GeolocationRules::PRIVATE_SKIP, null, GeolocationRules::BEHAVIOR_NO_CATALOG );

		$this->assertSame( GeolocationRules::FULL, $rules->decide( '192.168.0.106', null ) );
		$this->assertSame( GeolocationRules::FULL, $rules->decide( 'fd00::5', null ) );
		// Public visitors keep their rules.
		$this->assertSame( GeolocationRules::NO_CATALOG, $rules->decide( '81.2.69.1', 'GB' ) );
	}

	public function test_public_uses_the_country_of_the_networks_public_address(): void {
		$this->assertSame( GeolocationRules::FULL, self::rules( GeolocationRules::PRIVATE_PUBLIC, static fn(): ?string => 'RS' )->decide( '192.168.0.106', null ) );
		$this->assertSame( GeolocationRules::NO_CATALOG, self::rules( GeolocationRules::PRIVATE_PUBLIC, static fn(): ?string => 'GB' )->decide( '10.0.0.2', null ) );
	}

	public function test_public_without_an_address_falls_back_to_country_not_found(): void {
		$this->assertSame( GeolocationRules::NO_ORDER, self::rules( GeolocationRules::PRIVATE_PUBLIC, static fn(): ?string => null )->decide( '192.168.0.106', null ) );
		$this->assertSame( GeolocationRules::NO_ORDER, self::rules( GeolocationRules::PRIVATE_PUBLIC, null )->decide( '192.168.0.106', null ) );
	}

	public function test_public_visitors_never_ask_for_the_public_address(): void {
		$asked = false;
		$rules = self::rules(
			GeolocationRules::PRIVATE_PUBLIC,
			static function () use ( &$asked ): ?string {
				$asked = true;
				return 'RS';
			}
		);

		$this->assertSame( GeolocationRules::NO_CATALOG, $rules->decide( '81.2.69.1', 'GB' ) );
		$this->assertSame( GeolocationRules::NO_ORDER, $rules->decide( '1.1.1.1', null ) );
		$this->assertSame( GeolocationRules::FULL, $rules->decide( '127.0.0.1', null ) );
		$this->assertFalse( $asked );
	}

	public function test_whitelist_still_wins_for_a_private_address(): void {
		$rules = new GeolocationRules( array( 'RS' ), 0, 0, array( '192.168.0' ), GeolocationRules::PRIVATE_UNKNOWN );

		$this->assertSame( GeolocationRules::FULL, $rules->decide( '192.168.0.106', null ) );
	}

	public function test_from_settings_reads_the_private_setting_and_refuses_unknown_values(): void {
		$this->assertSame( GeolocationRules::FULL, GeolocationRules::from_settings( 'RS', '0', '0', '', 'skip' )->decide( '10.1.1.1', null ) );
		$this->assertSame( GeolocationRules::NO_CATALOG, GeolocationRules::from_settings( 'RS', '0', '0', '', 'nonsense' )->decide( '10.1.1.1', null ) );
		$this->assertSame( GeolocationRules::NO_CATALOG, GeolocationRules::from_settings( 'RS', '0', '0', '' )->decide( '10.1.1.1', null ) );
		$this->assertSame( GeolocationRules::PRIVATE_UNKNOWN, GeolocationRules::private_mode( 'nonsense' ) );
		$this->assertSame( GeolocationRules::PRIVATE_PUBLIC, GeolocationRules::private_mode( 'public' ) );
	}

	// Public address lookup.

	public function test_lookup_takes_a_valid_public_ipv4_from_the_first_service(): void {
		$GLOBALS['bs_store_test_http']['responses'] = array( self::answer( "109.92.10.20\n" ) );
		$address                                    = new PublicAddress( array() );

		$this->assertSame( '109.92.10.20', $address->address( self::NOW ) );
		$this->assertSame( PublicAddress::SERVICES[0], $GLOBALS['bs_store_test_http']['calls'][0][0] );
		$this->assertSame( 3, $GLOBALS['bs_store_test_http']['calls'][0][1]['timeout'] );
		$this->assertCount( 1, $GLOBALS['bs_store_test_http']['calls'] );
		$this->assertSame(
			array(
				'ip'    => '109.92.10.20',
				'found' => self::NOW,
				'tried' => self::NOW,
			),
			$address->state()
		);
	}

	public function test_garbage_private_answer_and_errors_move_to_the_next_service(): void {
		$cases = array(
			'garbage'         => self::answer( '<html>busy</html>' ),
			'private address' => self::answer( '192.168.1.1' ),
			'http error'      => self::answer( '8.8.8.8', 503 ),
			'timeout'         => new WP_Error( 'http_request_failed', 'cURL error 28: Operation timed out' ),
		);
		foreach ( $cases as $name => $first ) {
			$GLOBALS['bs_store_test_http'] = array(
				'calls'     => array(),
				'responses' => array( $first, self::answer( '81.2.69.5' ) ),
			);

			$this->assertSame( '81.2.69.5', ( new PublicAddress( array() ) )->address( self::NOW ), $name );
			$this->assertSame( PublicAddress::SERVICES[1], $GLOBALS['bs_store_test_http']['calls'][1][0], $name );
		}
	}

	public function test_no_service_answers_gives_null_and_records_the_attempt(): void {
		$GLOBALS['bs_store_test_http']['responses'] = array( self::answer( 'nope' ), new WP_Error( 'http_request_failed', 'timeout' ) );
		$address                                    = new PublicAddress( array() );

		$this->assertNull( $address->address( self::NOW ) );
		$this->assertSame( self::NOW, $address->state()['tried'] );
		$this->assertCount( 2, $GLOBALS['bs_store_test_http']['calls'] );
	}

	public function test_cache_hit_makes_no_request(): void {
		$address = new PublicAddress(
			array(
				'ip'    => '109.92.10.20',
				'found' => self::NOW - 3600,
				'tried' => self::NOW - 3600,
			)
		);

		$this->assertSame( '109.92.10.20', $address->address( self::NOW ) );
		$this->assertSame( array(), $GLOBALS['bs_store_test_http']['calls'] );
	}

	public function test_old_address_is_refreshed_after_a_day(): void {
		$GLOBALS['bs_store_test_http']['responses'] = array( self::answer( '81.2.69.5' ) );
		$address                                    = new PublicAddress(
			array(
				'ip'    => '109.92.10.20',
				'found' => self::NOW - DAY_IN_SECONDS - 1,
				'tried' => self::NOW - DAY_IN_SECONDS - 1,
			)
		);

		$this->assertSame( '81.2.69.5', $address->address( self::NOW ) );
	}

	public function test_failed_refresh_is_retried_at_most_every_ten_minutes_and_keeps_the_old_address(): void {
		$state = array(
			'ip'    => '109.92.10.20',
			'found' => self::NOW - DAY_IN_SECONDS - 1,
			'tried' => self::NOW - 300,
		);

		$this->assertSame( '109.92.10.20', ( new PublicAddress( $state ) )->address( self::NOW ) );
		$this->assertSame( array(), $GLOBALS['bs_store_test_http']['calls'] );

		$empty = new PublicAddress( array( 'tried' => self::NOW - 300 ) );
		$this->assertNull( $empty->address( self::NOW ) );
		$this->assertSame( array(), $GLOBALS['bs_store_test_http']['calls'] );

		$GLOBALS['bs_store_test_http']['responses'] = array( new WP_Error( 'x', 'down' ), new WP_Error( 'x', 'down' ) );
		$this->assertSame( '109.92.10.20', ( new PublicAddress( array( 'tried' => self::NOW - 601 ) + $state ) )->address( self::NOW ) );
		$this->assertCount( 2, $GLOBALS['bs_store_test_http']['calls'] );
	}

	public function test_forced_lookup_ignores_cache_and_throttle(): void {
		$GLOBALS['bs_store_test_http']['responses'] = array( self::answer( '81.2.69.5' ) );
		$address                                    = new PublicAddress(
			array(
				'ip'    => '109.92.10.20',
				'found' => self::NOW - 10,
				'tried' => self::NOW - 10,
			)
		);

		$this->assertSame( '81.2.69.5', $address->address( self::NOW, true ) );
	}

	public function test_broken_stored_state_is_ignored(): void {
		$GLOBALS['bs_store_test_http']['responses'] = array( self::answer( '81.2.69.5' ) );
		$address                                    = new PublicAddress(
			array(
				'ip'    => 'not an ip',
				'found' => 'x',
			)
		);

		$this->assertSame( '81.2.69.5', $address->address( self::NOW ) );
	}
}
