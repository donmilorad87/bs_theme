<?php
/**
 * Geolocation: IP parsing and whitelist entries, the country source order, the per-visitor decision
 * (thirty bees FrontController::geolocationManagement()), and the MMDB reader against databases made by
 * fixtures/MmdbWriter.php.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Tests;

use BlazingSun\Store\Service\Configuration;
use BlazingSun\Store\Service\Geolocation\CountryDatabase;
use BlazingSun\Store\Service\Geolocation\CountryDetector;
use BlazingSun\Store\Service\Geolocation\GeolocationRules;
use BlazingSun\Store\Service\Geolocation\IpAddress;
use BlazingSun\Store\Service\Geolocation\MmdbReader;
use BlazingSun\Store\Tests\Fixtures\MmdbWriter;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use wpdb;

require_once __DIR__ . '/fixtures/MmdbWriter.php';
require_once __DIR__ . '/fixtures/geolocation-stubs.php';

final class GeolocationTest extends TestCase {

	private const NETWORKS = array(
		'8.8.8.0/24'     => 'US',
		'81.2.69.0/24'   => 'GB',
		'109.92.0.0/16'  => 'RS',
		'2001:db8::/32'  => 'DE',
		'2a02:2770::/32' => 'NL',
	);

	/** Files written by the test. @var string[] */
	private array $files = array();

	protected function tearDown(): void {
		foreach ( $this->files as $file ) {
			@unlink( $file ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.unlink_unlink -- test clean-up.
		}
	}

	private function database( int $record_size = 24, string $contents = '' ): string {
		$file          = (string) tempnam( sys_get_temp_dir(), 'bsgeo' );
		$this->files[] = $file;
		file_put_contents( $file, '' === $contents ? MmdbWriter::build( self::NETWORKS, $record_size ) : $contents ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- test fixture.

		return $file;
	}

	// IP addresses.

	public function test_binary_accepts_v4_and_v6_and_rejects_garbage(): void {
		$this->assertSame( "\x08\x08\x08\x08", IpAddress::binary( '8.8.8.8' ) );
		$this->assertSame( 16, strlen( (string) IpAddress::binary( '2001:db8::1' ) ) );
		$this->assertNull( IpAddress::binary( '' ) );
		$this->assertNull( IpAddress::binary( '8.8.8' ) );
		$this->assertNull( IpAddress::binary( '256.1.1.1' ) );
		$this->assertNull( IpAddress::binary( '1.2.3.4, 5.6.7.8' ) );
		$this->assertNull( IpAddress::binary( 'gggg::1' ) );
	}

	public function test_address_kinds(): void {
		$kinds = array(
			'127.0.0.1'       => 'loopback',
			'::1'             => 'loopback',
			'10.1.2.3'        => 'private',
			'192.168.0.106'   => 'private',
			'172.18.0.4'      => 'private',
			'fd00::5'         => 'private',
			''                => 'invalid',
			'nonsense'        => 'invalid',
			'8.8.8.8'         => 'public',
			'2001:4860::8888' => 'public',
		);
		foreach ( $kinds as $ip => $kind ) {
			$this->assertSame( $kind, IpAddress::kind( (string) $ip ), (string) $ip );
		}
	}

	public function test_whitelist_entries_are_validated(): void {
		foreach ( array( '127', '66.249.64', '64.68.90.1', '10.0.0.0/8', '2001:db8::/32', '2001:db8::1', '8.8.8.8/32' ) as $entry ) {
			$this->assertTrue( IpAddress::valid_entry( $entry ), $entry );
		}
		foreach ( array( '', '.*', '1.2.3.4.5', '300.1', '1.2.3.4/33', '2001:db8::/129', 'abc', '1..2', '1.2.', '2001:db8:', '8.8.8.8/' ) as $entry ) {
			$this->assertFalse( IpAddress::valid_entry( $entry ), $entry );
		}
	}

	public function test_prefix_matches_whole_octets_only(): void {
		$this->assertTrue( IpAddress::matches( '66.249.64.12', '66.249.64' ) );
		$this->assertTrue( IpAddress::matches( '127.0.0.1', '127' ) );
		$this->assertTrue( IpAddress::matches( '64.68.90.1', '64.68.90.1' ) );
		// thirty bees' string prefix let 64.68.90.1 also match 64.68.90.100–199; a full address is exact here.
		$this->assertFalse( IpAddress::matches( '64.68.90.150', '64.68.90.1' ) );
		$this->assertFalse( IpAddress::matches( '66.249.640.1', '66.249.64' ) );
		$this->assertFalse( IpAddress::matches( '2001:db8::1', '66.249.64' ) );
	}

	public function test_cidr_and_v6_matching(): void {
		$this->assertTrue( IpAddress::matches( '10.200.3.4', '10.0.0.0/8' ) );
		$this->assertFalse( IpAddress::matches( '11.0.0.1', '10.0.0.0/8' ) );
		$this->assertTrue( IpAddress::matches( '203.0.113.77', '203.0.113.64/26' ) );
		$this->assertFalse( IpAddress::matches( '203.0.113.63', '203.0.113.64/26' ) );
		$this->assertTrue( IpAddress::matches( '2001:db8:abcd::7', '2001:db8::/32' ) );
		$this->assertFalse( IpAddress::matches( '2001:db9::7', '2001:db8::/32' ) );
		$this->assertTrue( IpAddress::matches( '2001:DB8::1', '2001:db8::1' ) );
		$this->assertTrue( IpAddress::matches( '9.9.9.9', '0.0.0.0/0' ) );
		$this->assertFalse( IpAddress::matches( '8.8.8.8', '2001:db8::/32' ) );
	}

	public function test_list_parsing_splits_valid_and_invalid(): void {
		$list = IpAddress::parse_list( " 66.249.64 \n\nbad entry\r\n2001:db8::/32,127;1.2.3.999" );

		$this->assertSame( array( '66.249.64', '2001:db8::/32', '127' ), $list['valid'] );
		$this->assertSame( array( 'bad entry', '1.2.3.999' ), $list['invalid'] );
	}

	// Decision table.

	/**
	 * @return array<string,array{0:string,1:?string,2:int,3:int,4:string}>
	 */
	public static function decisions(): array {
		return array(
			'allowed country'                    => array( '8.8.8.8', 'US', 0, -1, GeolocationRules::FULL ),
			'allowed country, lower case'        => array( '8.8.8.8', 'us', 0, -1, GeolocationRules::FULL ),
			'restricted, no catalogue'           => array( '81.2.69.1', 'GB', 0, -1, GeolocationRules::NO_CATALOG ),
			'restricted, no order'               => array( '81.2.69.1', 'GB', 1, -1, GeolocationRules::NO_ORDER ),
			'restricted, may order'              => array( '81.2.69.1', 'GB', -1, 0, GeolocationRules::FULL ),
			'unknown, all features'              => array( '1.1.1.1', null, 0, -1, GeolocationRules::FULL ),
			'unknown, no catalogue'              => array( '1.1.1.1', null, 1, 0, GeolocationRules::NO_CATALOG ),
			'unknown, no order'                  => array( '1.1.1.1', null, 0, 1, GeolocationRules::NO_ORDER ),
			'localhost skips'                    => array( '127.0.0.1', 'GB', 0, 0, GeolocationRules::FULL ),
			'v6 localhost skips'                 => array( '::1', null, 0, 0, GeolocationRules::FULL ),
			// A private network address has no country: it gets the "country cannot be found" behaviour, as in thirty bees.
			'private network, unknown no order'  => array( '192.168.0.106', null, 0, 1, GeolocationRules::NO_ORDER ),
			'private network, unknown no cat.'   => array( '10.1.2.3', null, 1, 0, GeolocationRules::NO_CATALOG ),
			'private network, unknown all'       => array( '172.18.0.4', null, 0, -1, GeolocationRules::FULL ),
			'whitelisted prefix wins'            => array( '66.249.66.1', 'GB', 0, 0, GeolocationRules::FULL ),
			'whitelisted prefix, unknown'        => array( '66.249.66.1', null, 0, 0, GeolocationRules::FULL ),
			'whitelisted v6 CIDR wins'           => array( '2001:db8::9', 'GB', 0, 0, GeolocationRules::FULL ),
			'not whitelisted v6'                 => array( '2a02:2770::1', 'NL', 0, 0, GeolocationRules::NO_CATALOG ),
			'restricted v6 no order'             => array( '2a02:2770::1', 'NL', 1, 0, GeolocationRules::NO_ORDER ),
			'unknown behaviour value means full' => array( '81.2.69.1', 'GB', 7, 7, GeolocationRules::FULL ),
		);
	}

	#[DataProvider( 'decisions' )]
	public function test_decision( string $ip, ?string $country, int $behavior, int $na_behavior, string $expected ): void {
		$rules = new GeolocationRules( array( 'US', 'RS', 'DE' ), $behavior, $na_behavior, array( '66.249.66', '2001:db8::/32' ) );

		$this->assertSame( $expected, $rules->decide( $ip, $country ) );
	}

	public function test_rules_from_settings(): void {
		$rules = GeolocationRules::from_settings( 'us,RS, de', '1', '-1', "66.249.66\n2001:db8::/32" );

		$this->assertSame( GeolocationRules::FULL, $rules->decide( '8.8.8.8', 'US' ) );
		$this->assertSame( GeolocationRules::NO_ORDER, $rules->decide( '81.2.69.1', 'GB' ) );
		$this->assertSame( GeolocationRules::FULL, $rules->decide( '66.249.66.3', 'GB' ) );
		$this->assertTrue( $rules->allows( 'de' ) );
		$this->assertFalse( $rules->allows( 'GB' ) );
	}

	// Country source.

	public function test_cloudflare_header_is_used_only_when_trusted(): void {
		$reader = MmdbReader::open( $this->database() );

		$this->assertSame(
			array(
				'country' => 'US',
				'source'  => 'database',
			),
			( new CountryDetector( $reader, false ) )->detect( '8.8.8.8', 'FR' )
		);
		$this->assertSame(
			array(
				'country' => 'FR',
				'source'  => 'cloudflare',
			),
			( new CountryDetector( $reader, true ) )->detect( '8.8.8.8', 'fr' )
		);
		// Cloudflare's "unknown" (XX) and Tor (T1) fall back to the database.
		$this->assertSame(
			array(
				'country' => 'US',
				'source'  => 'database',
			),
			( new CountryDetector( $reader, true ) )->detect( '8.8.8.8', 'XX' )
		);
		$this->assertSame(
			array(
				'country' => null,
				'source'  => 'cloudflare',
			),
			( new CountryDetector( null, true ) )->detect( '8.8.8.8', 'T1' )
		);
		$this->assertSame(
			array(
				'country' => null,
				'source'  => 'database',
			),
			( new CountryDetector( $reader, false ) )->detect( '1.1.1.1', '' )
		);
	}

	public function test_no_source_means_not_available(): void {
		$this->assertFalse( ( new CountryDetector( null, false ) )->available() );
		$this->assertTrue( ( new CountryDetector( null, true ) )->available() );
		$this->assertSame(
			array(
				'country' => null,
				'source'  => 'none',
			),
			( new CountryDetector( null, false ) )->detect( '8.8.8.8', 'US' )
		);
	}

	// MMDB reader.

	public function test_reader_finds_v4_and_v6_countries_for_every_record_size(): void {
		foreach ( array( 24, 28, 32 ) as $size ) {
			$reader = MmdbReader::open( $this->database( $size ) );

			$this->assertNotNull( $reader, (string) $size );
			$this->assertSame( 'US', $reader->country( '8.8.8.8' ), (string) $size );
			$this->assertSame( 'US', $reader->country( '8.8.8.255' ) );
			$this->assertSame( 'GB', $reader->country( '81.2.69.160' ) );
			$this->assertSame( 'RS', $reader->country( '109.92.200.1' ) );
			$this->assertSame( 'DE', $reader->country( '2001:db8:1::1' ) );
			$this->assertSame( 'NL', $reader->country( '2a02:2770:0:1::9' ) );
			$this->assertNull( $reader->country( '8.8.9.1' ) );
			$this->assertNull( $reader->country( '1.1.1.1' ) );
			$this->assertNull( $reader->country( '2001:db9::1' ) );
			$this->assertNull( $reader->country( 'not an ip' ) );
		}
	}

	public function test_reader_metadata(): void {
		$meta = MmdbReader::open( $this->database() )->metadata();

		$this->assertSame( 'DBIP-Country-Lite', $meta['database_type'] );
		$this->assertSame( 1764547200, $meta['build_epoch'] );
		$this->assertSame( 6, $meta['ip_version'] );
		$this->assertSame( 24, $meta['record_size'] );
		$this->assertGreaterThan( 100, $meta['node_count'] );
		$this->assertSame( 'Test database', $meta['description'] );
	}

	public function test_reader_rejects_files_that_are_not_databases(): void {
		$this->assertNull( MmdbReader::open( '/no/such/file.mmdb' ) );
		$this->assertNull( MmdbReader::open( $this->database( 24, str_repeat( 'x', 2000 ) ) ) );
		// Marker present, but the tree size in the metadata is larger than the file.
		$broken = str_replace( 'node_count', 'node_countX', MmdbWriter::build( self::NETWORKS ) );
		$this->assertNull( MmdbReader::open( $this->database( 24, $broken ) ) );
	}

	// Installing a file.

	public function test_install_unpacks_gzip_replaces_the_old_file_and_refuses_other_files(): void {
		$root   = sys_get_temp_dir() . '/bsgeo-' . bin2hex( random_bytes( 4 ) );
		$folder = $root . '/private/geoip';
		$db     = new wpdb();
		$config = new Configuration( $db );
		$store  = new CountryDatabase( $config, $folder );

		$this->assertSame( '', $store->path() );
		$this->assertNull( $store->info() );

		$this->assertTrue( $store->install( $this->database( 24, (string) gzencode( MmdbWriter::build( self::NETWORKS ) ) ) ) );
		$first = $store->path();
		$this->assertMatchesRegularExpression( '#/country-[A-Za-z0-9]{20}\.mmdb$#', $first );
		$this->assertSame( 'US', $store->reader()->country( '8.8.8.8' ) );
		$this->assertSame( 'dbip', $store->info()['vendor'] );
		$this->assertFileExists( $folder . '/index.php' );
		$this->assertFileExists( dirname( $folder ) . '/.htaccess' );

		$this->assertTrue( $store->install( $this->database( 28, MmdbWriter::build( self::NETWORKS, 28, 'GeoLite2-Country' ) ) ) );
		$this->assertFileDoesNotExist( $first, 'the previous file is deleted' );
		$this->assertSame( 'maxmind', $store->info()['vendor'] );

		$this->assertFalse( $store->install( $this->database( 24, MmdbWriter::build( self::NETWORKS, 24, 'GeoLite2-ASN' ) ) ), 'no country data' );
		$this->assertFalse( $store->install( $this->database( 24, 'not a database at all' ) ) );
		$this->assertCount( 1, glob( $folder . '/*.mmdb' ), 'refused files are not left behind' );

		array_map( 'unlink', array_merge( (array) glob( $folder . '/*' ), array( dirname( $folder ) . '/.htaccess', dirname( $folder ) . '/index.php' ) ) );
		rmdir( $folder );
		rmdir( dirname( $folder ) );
		rmdir( $root );
	}

	public function test_override_changes_a_value_for_this_request_without_saving(): void {
		$db            = new wpdb();
		$db->results[] = array(
			array(
				'name'          => 'BS_COUNTRY_DEFAULT',
				'value'         => '8',
				'id_shop_group' => '0',
				'id_shop'       => '0',
			),
		);
		$config        = new Configuration( $db );
		$config->override( 'BS_COUNTRY_DEFAULT', '21' );

		$this->assertSame( '21', $config->get( 'BS_COUNTRY_DEFAULT' ) );
		$this->assertSame( array( 'get_results' ), array_column( $db->calls, 0 ), 'read once, nothing written' );
	}
}
