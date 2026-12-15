<?php
/**
 * MaxMind Geolocation: .tar / .tar.gz archives as MaxMind ships them, GeoLite2 City files, the automatic download with
 * an account ID and licence key, the fixed FTP location, the admin preview cookie and the "your address" explanation.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Tests;

use BlazingSun\Store\Service\Configuration;
use BlazingSun\Store\Service\Geolocation\CountryDatabase;
use BlazingSun\Store\Service\Geolocation\CountryDetector;
use BlazingSun\Store\Service\Geolocation\IpAddress;
use BlazingSun\Store\Service\Geolocation\MaxMindDownload;
use BlazingSun\Store\Service\Geolocation\MmdbReader;
use BlazingSun\Store\Service\Geolocation\PreviewCookie;
use BlazingSun\Store\Service\Geolocation\TarReader;
use BlazingSun\Store\Tests\Fixtures\MmdbWriter;
use PHPUnit\Framework\TestCase;
use wpdb;

require_once __DIR__ . '/fixtures/MmdbWriter.php';
require_once __DIR__ . '/fixtures/geolocation-stubs.php';

// phpcs:disable WordPress.WP.AlternativeFunctions -- test fixtures written to the temporary folder.

final class GeolocationMaxMindTest extends TestCase {

	private const NETWORKS = array(
		'8.8.8.0/24'    => 'US',
		'109.92.0.0/16' => 'RS',
		'2001:db8::/32' => 'DE',
	);

	/** Temporary folder of this test. */
	private string $root = '';

	/** Store settings shared by every CountryDatabase of one test. */
	private Configuration $config;

	protected function setUp(): void {
		$this->root = sys_get_temp_dir() . '/bsgeo-mm-' . bin2hex( random_bytes( 4 ) );
		mkdir( $this->root );
		$this->config                  = new Configuration( new wpdb() );
		$GLOBALS['bs_store_test_http'] = array(
			'calls'     => array(),
			'responses' => array(),
		);
	}

	protected function tearDown(): void {
		$this->remove( $this->root );
	}

	private function remove( string $dir ): void {
		foreach ( (array) glob( $dir . '/{,.}[!.]*', GLOB_BRACE ) as $path ) {
			is_dir( (string) $path ) ? $this->remove( (string) $path ) : unlink( (string) $path );
		}
		if ( is_dir( $dir ) ) {
			rmdir( $dir );
		}
	}

	private function file( string $contents ): string {
		$path = $this->root . '/in-' . bin2hex( random_bytes( 4 ) );
		file_put_contents( $path, $contents );

		return $path;
	}

	private function store(): CountryDatabase {
		return new CountryDatabase( $this->config, $this->root . '/private/geoip' );
	}

	/**
	 * One ustar entry: 512-byte header + content padded to 512.
	 */
	private static function entry( string $name, string $content, string $type = '0' ): string {
		$header = str_pad( $name, 100, "\0" ) . "0000644\x000000000\x000000000\0"
			. sprintf( '%011o', strlen( $content ) ) . "\0" . sprintf( '%011o', 1764547200 ) . "\0"
			. '        ' . $type . str_repeat( "\0", 100 ) . "ustar\0" . '00' . str_repeat( "\0", 32 + 32 + 8 + 8 + 155 + 12 );
		$sum    = array_sum( array_map( 'ord', str_split( $header ) ) );
		$header = substr_replace( $header, sprintf( '%06o', $sum ) . "\0 ", 148, 8 );
		$pad    = ( 512 - strlen( $content ) % 512 ) % 512;

		return $header . $content . str_repeat( "\0", $pad );
	}

	/**
	 * A MaxMind-shaped archive: folder, COPYRIGHT, LICENSE, then the database.
	 */
	private static function maxmind_tar( string $mmdb, string $name = 'GeoLite2-City_20261205/GeoLite2-City.mmdb' ): string {
		return self::entry( 'GeoLite2-City_20261205/', '', '5' )
			. self::entry( 'GeoLite2-City_20261205/COPYRIGHT.txt', 'Database and Contents Copyright (c) 2026 MaxMind, Inc.' )
			. self::entry( 'GeoLite2-City_20261205/LICENSE.txt', str_repeat( 'Licence text. ', 100 ) )
			. self::entry( $name, $mmdb )
			. str_repeat( "\0", 1024 );
	}

	// Tar reader.

	public function test_tar_header_detection(): void {
		$this->assertTrue( TarReader::is_header( substr( self::entry( 'a.mmdb', 'x' ), 0, 512 ) ) );
		$this->assertFalse( TarReader::is_header( str_repeat( "\0", 512 ) ) );
		$this->assertFalse( TarReader::is_header( substr( str_pad( MmdbWriter::build( self::NETWORKS ), 512, "\0" ), 0, 512 ) ) );
		$broken = substr_replace( substr( self::entry( 'a.mmdb', 'x' ), 0, 512 ), 'b', 0, 1 );
		$this->assertFalse( TarReader::is_header( $broken ), 'checksum no longer matches' );
		$this->assertFalse( TarReader::is_header( 'short' ) );
	}

	public function test_tar_extracts_the_database_from_a_sub_folder_and_skips_other_entries(): void {
		$mmdb   = MmdbWriter::build( self::NETWORKS, 28, 'GeoLite2-City' );
		$target = $this->root . '/out.mmdb';

		$this->assertTrue( TarReader::extract( $this->file( self::maxmind_tar( $mmdb ) ), $target, 1 << 20 ) );
		$this->assertSame( $mmdb, file_get_contents( $target ) );
	}

	public function test_tar_ignores_the_path_inside_the_archive(): void {
		$target = $this->root . '/out.mmdb';

		$this->assertTrue( TarReader::extract( $this->file( self::maxmind_tar( 'data', '../../evil.mmdb' ) ), $target, 1 << 20 ) );
		$this->assertSame( 'data', file_get_contents( $target ) );
		$this->assertFileDoesNotExist( dirname( $this->root, 2 ) . '/evil.mmdb' );
	}

	public function test_tar_refuses_archives_without_database_truncated_or_too_large(): void {
		$target = $this->root . '/out.mmdb';
		$none   = self::entry( 'x/COPYRIGHT.txt', 'c' ) . str_repeat( "\0", 1024 );
		$full   = self::maxmind_tar( str_repeat( 'm', 5000 ) );

		$this->assertFalse( TarReader::extract( $this->file( $none ), $target, 1 << 20 ), 'no .mmdb entry' );
		$this->assertFalse( TarReader::extract( $this->file( substr( $full, 0, strlen( $full ) - 1024 - 3000 ) ), $target, 1 << 20 ), 'truncated' );
		$this->assertFalse( TarReader::extract( $this->file( substr( $full, 0, 700 ) ), $target, 1 << 20 ), 'cut inside the first entries' );
		$this->assertFalse( TarReader::extract( $this->file( $full ), $target, 4000 ), 'larger than allowed' );
		$this->assertFalse( TarReader::extract( $this->file( 'not a tar file' ), $target, 1 << 20 ) );
	}

	// Installing MaxMind files.

	public function test_install_accepts_a_maxmind_tar_gz_and_keeps_it_at_the_fixed_path(): void {
		$store = $this->store();

		$this->assertTrue( $store->install( $this->file( (string) gzencode( self::maxmind_tar( MmdbWriter::build( self::NETWORKS, 28, 'GeoLite2-City' ) ) ) ) ) );
		$this->assertSame( $this->root . '/private/geoip/' . CountryDatabase::MAXMIND_FILE, $store->path() );
		$this->assertSame( 'US', $store->reader()->country( '8.8.8.8' ) );
		$this->assertSame( 'RS', $store->reader()->country( '109.92.0.1' ) );
		$this->assertSame( 'DE', $store->reader()->country( '2001:db8::5' ) );
		$info = $store->info();
		$this->assertSame( 'GeoLite2-City', $info['type'] );
		$this->assertSame( 'maxmind', $info['vendor'] );
		$this->assertSame( 'Test database', $info['description'] );
		$this->assertSame( 1764547200, $info['built'] );
		$this->assertGreaterThan( 100, $info['nodes'] );
		$this->assertSame( $store->path(), $info['path'] );
		$this->assertSame( array( CountryDatabase::MAXMIND_FILE, 'index.php' ), $this->names() );
	}

	public function test_install_accepts_a_plain_tar_and_a_country_edition(): void {
		$store = $this->store();

		$this->assertTrue( $store->install( $this->file( self::maxmind_tar( MmdbWriter::build( self::NETWORKS, 24, 'GeoLite2-Country' ) ) ) ) );
		$this->assertSame( 'GeoLite2-Country', $store->info()['type'] );
		$this->assertSame( 'US', $store->reader()->country( '8.8.8.8' ) );
	}

	public function test_install_refuses_a_tar_without_country_data(): void {
		$store = $this->store();

		$this->assertFalse( $store->install( $this->file( self::maxmind_tar( MmdbWriter::build( self::NETWORKS, 24, 'GeoLite2-ASN' ) ) ) ) );
		$this->assertFalse( $store->install( $this->file( (string) gzencode( 'not an archive' ) ) ) );
		$this->assertSame( '', $store->path() );
		$this->assertSame( array( 'index.php' ), $this->names(), 'nothing left behind' );
	}

	public function test_dbip_and_maxmind_replace_each_other(): void {
		$store = $this->store();
		$this->assertTrue( $store->install( $this->file( MmdbWriter::build( self::NETWORKS ) ) ) );
		$this->assertMatchesRegularExpression( '#/country-[A-Za-z0-9]{20}\.mmdb$#', $store->path() );

		$this->assertTrue( $store->install( $this->file( MmdbWriter::build( self::NETWORKS, 24, 'GeoLite2-City' ) ) ) );
		$this->assertSame( array( CountryDatabase::MAXMIND_FILE, 'index.php' ), $this->names(), 'the DB-IP file is removed' );

		$this->assertTrue( $store->install( $this->file( MmdbWriter::build( self::NETWORKS ) ) ) );
		$this->assertSame( 'dbip', $store->info()['vendor'] );
		$this->assertFileDoesNotExist( $this->root . '/private/geoip/' . CountryDatabase::MAXMIND_FILE );
	}

	public function test_a_file_uploaded_by_ftp_is_picked_up_and_a_broken_one_is_ignored(): void {
		$store  = $this->store();
		$folder = $this->root . '/private/geoip';
		$this->assertTrue( $store->ensure_folder() );
		file_put_contents( $folder . '/' . CountryDatabase::MAXMIND_FILE, MmdbWriter::build( self::NETWORKS, 32, 'GeoLite2-City' ) );

		$this->assertSame( 'US', $this->store()->reader()->country( '8.8.8.8' ) );

		$this->assertTrue( $store->install( $this->file( MmdbWriter::build( self::NETWORKS ) ) ) );
		file_put_contents( $folder . '/' . CountryDatabase::MAXMIND_FILE, 'half an upload' );
		$fresh = $this->store();
		$this->assertSame( 'dbip', $fresh->info()['vendor'], 'falls back to the DB-IP file' );
	}

	/**
	 * Files in the database folder.
	 *
	 * @return string[]
	 */
	private function names(): array {
		$names = array_map( 'basename', (array) glob( $this->root . '/private/geoip/*' ) );
		sort( $names );

		return $names;
	}

	// MaxMind download.

	public function test_download_request(): void {
		$request = MaxMindDownload::request( '123456', 'abcDEF_123456_mmk', 'GeoLite2-City' );

		$this->assertSame( 'https://download.maxmind.com/geoip/databases/GeoLite2-City/download?suffix=tar.gz', $request['url'] );
		$this->assertSame( 'Basic MTIzNDU2OmFiY0RFRl8xMjM0NTZfbW1r', $request['args']['headers']['Authorization'] );
		$this->assertSame( 0, $request['args']['redirection'] );
		$this->assertTrue( $request['args']['stream'] );
		$this->assertGreaterThanOrEqual( 300, $request['args']['timeout'] );
		$this->assertSame( 'https://download.maxmind.com/geoip/databases/GeoLite2-Country/download?suffix=tar.gz', MaxMindDownload::request( '1', 'abcdefgh', 'GeoLite2-Country' )['url'] );

		$this->assertNull( MaxMindDownload::request( '', 'abcdefgh', 'GeoLite2-City' ) );
		$this->assertNull( MaxMindDownload::request( '12a', 'abcdefgh', 'GeoLite2-City' ) );
		$this->assertNull( MaxMindDownload::request( '1', 'bad key:x', 'GeoLite2-City' ) );
		$this->assertNull( MaxMindDownload::request( '1', 'abcdefgh', 'GeoLite2-ASN' ) );
		$this->assertNull( MaxMindDownload::request( '1', 'abcdefgh', '../etc' ) );
	}

	public function test_download_outcome(): void {
		$this->assertSame( 'done', MaxMindDownload::outcome( 200, '' ) );
		$this->assertSame( 'follow', MaxMindDownload::outcome( 302, 'https://mm-prod-geoip-databases.example.r2.cloudflarestorage.com/x?sig=1' ) );
		$this->assertSame( 'failed', MaxMindDownload::outcome( 302, 'http://insecure.example/x' ), 'never follow to plain http' );
		$this->assertSame( 'failed', MaxMindDownload::outcome( 302, '' ) );
		$this->assertSame( 'denied', MaxMindDownload::outcome( 401, '' ) );
		$this->assertSame( 'denied', MaxMindDownload::outcome( 403, '' ) );
		$this->assertSame( 'failed', MaxMindDownload::outcome( 500, '' ) );
	}

	public function test_download_follows_the_redirect_without_credentials_and_installs(): void {
		$archive                                    = (string) gzencode( self::maxmind_tar( MmdbWriter::build( self::NETWORKS, 28, 'GeoLite2-City' ) ) );
		$GLOBALS['bs_store_test_http']['responses'] = array(
			array(
				'response' => array( 'code' => 302 ),
				'headers'  => array( 'location' => 'https://r2.example.com/GeoLite2-City.tar.gz?sig=abc' ),
			),
			static function ( string $url, array $args ) use ( $archive ): array {
				file_put_contents( $args['filename'], $archive );
				return array(
					'response' => array( 'code' => 200 ),
					'headers'  => array(),
				);
			},
		);
		$store                                      = $this->store();

		$this->assertSame( '', $store->download_maxmind( '123456', 'abcdefgh_mmk', 'GeoLite2-City' ) );
		$this->assertSame( 'GeoLite2-City', $store->info()['type'] );
		$calls = $GLOBALS['bs_store_test_http']['calls'];
		$this->assertCount( 2, $calls );
		$this->assertStringStartsWith( 'https://download.maxmind.com/geoip/databases/GeoLite2-City/download', $calls[0][0] );
		$this->assertArrayHasKey( 'Authorization', $calls[0][1]['headers'] );
		$this->assertSame( 'https://r2.example.com/GeoLite2-City.tar.gz?sig=abc', $calls[1][0] );
		$this->assertArrayNotHasKey( 'headers', $calls[1][1], 'the licence key is not sent to the storage host' );
		$this->assertSame( $calls[0][1]['filename'], $calls[1][1]['filename'] );
		$this->assertFileDoesNotExist( $calls[0][1]['filename'], 'the temporary download is removed' );
	}

	public function test_download_reports_refused_credentials_and_failures(): void {
		$GLOBALS['bs_store_test_http']['responses'] = array(
			array(
				'response' => array( 'code' => 401 ),
				'headers'  => array(),
			),
			new \WP_Error( 'http_request_failed', 'timed out' ),
		);
		$store                                      = $this->store();

		$this->assertSame( 'denied', $store->download_maxmind( '123456', 'abcdefgh', 'GeoLite2-City' ) );
		$this->assertSame( 'failed', $store->download_maxmind( '123456', 'abcdefgh', 'GeoLite2-City' ) );
		$this->assertSame( 'credentials', $store->download_maxmind( '', '', 'GeoLite2-City' ) );
		$this->assertCount( 2, $GLOBALS['bs_store_test_http']['calls'], 'no request without credentials' );
		$this->assertSame( '', $store->path() );
	}

	// Preview cookie.

	public function test_preview_cookie(): void {
		$value = PreviewCookie::value( '8.8.8.8', 7, 2000, 'secret' );

		$this->assertSame( '8.8.8.8', PreviewCookie::read( $value, 7, 1999, 'secret' ) );
		$this->assertSame( '2001:db8::1', PreviewCookie::read( PreviewCookie::value( '2001:db8::1', 7, 2000, 'secret' ), 7, 1000, 'secret' ) );
		$this->assertNull( PreviewCookie::read( $value, 8, 1999, 'secret' ), 'another user' );
		$this->assertNull( PreviewCookie::read( $value, 7, 2000, 'secret' ), 'expired' );
		$this->assertNull( PreviewCookie::read( $value, 7, 1999, 'other secret' ) );
		$this->assertNull( PreviewCookie::read( str_replace( '8.8.8.8', '8.8.4.4', $value ), 7, 1999, 'secret' ), 'tampered' );
		$this->assertNull( PreviewCookie::read( '', 7, 1999, 'secret' ) );
		$this->assertNull( PreviewCookie::read( 'a|b|c|d|e', 7, 1999, 'secret' ) );
		$this->assertNull( PreviewCookie::read( $value, 0, 1999, 'secret' ), 'logged out' );
		$this->assertSame( '', PreviewCookie::value( 'not an ip', 7, 2000, 'secret' ) );
	}

	// Your address.

	public function test_address_kinds(): void {
		$expected = array(
			'127.0.0.1'     => 'loopback',
			'127.9.9.9'     => 'loopback',
			'::1'           => 'loopback',
			'10.1.2.3'      => 'private',
			'172.18.0.4'    => 'private',
			'192.168.0.109' => 'private',
			'fd00::5'       => 'private',
			'169.254.1.1'   => 'reserved',
			'8.8.8.8'       => 'public',
			'2a00:1450::1'  => 'public',
			''              => 'invalid',
			'1.2.3'         => 'invalid',
		);
		foreach ( $expected as $ip => $kind ) {
			$this->assertSame( $kind, IpAddress::kind( (string) $ip ), (string) $ip );
		}
	}

	public function test_explain_says_why_an_address_has_no_country(): void {
		$path = $this->file( MmdbWriter::build( self::NETWORKS, 24, 'GeoLite2-City' ) );
		$db   = MmdbReader::open( $path );

		$this->assertSame(
			array(
				'country' => 'US',
				'reason'  => 'found',
			),
			CountryDetector::explain( '8.8.8.8', $db )
		);
		$this->assertSame(
			array(
				'country' => 'RS',
				'reason'  => 'found',
			),
			CountryDetector::explain( '109.92.0.1', $db )
		);
		$this->assertSame(
			array(
				'country' => null,
				'reason'  => 'not_found',
			),
			CountryDetector::explain( '1.1.1.1', $db )
		);
		$this->assertSame(
			array(
				'country' => null,
				'reason'  => 'private',
			),
			CountryDetector::explain( '192.168.0.109', $db )
		);
		$this->assertSame(
			array(
				'country' => null,
				'reason'  => 'private',
			),
			CountryDetector::explain( 'fd00::1', $db )
		);
		$this->assertSame(
			array(
				'country' => null,
				'reason'  => 'loopback',
			),
			CountryDetector::explain( '::1', $db )
		);
		$this->assertSame(
			array(
				'country' => null,
				'reason'  => 'no_database',
			),
			CountryDetector::explain( '8.8.8.8', null )
		);
		$this->assertSame(
			array(
				'country' => null,
				'reason'  => 'invalid',
			),
			CountryDetector::explain( '', $db )
		);
	}
}
