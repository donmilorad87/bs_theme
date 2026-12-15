<?php
/**
 * Tests for WebserviceAuth: reading the key from a request and deciding whether it may call a resource.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Tests;

use BlazingSun\Store\Model\Zone;
use BlazingSun\Store\Service\WebserviceAuth;
use BlazingSun\Store\Service\WebserviceResources;
use PHPUnit\Framework\TestCase;
use wpdb;

final class WebserviceAuthTest extends TestCase {

	private const KEY = 'ABCDEF0123456789ABCDEF0123456789';

	private wpdb $db;

	protected function setUp(): void {
		$this->db = new wpdb();
		// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- the models read the global; the test swaps in its in-memory stand-in.
		$GLOBALS['wpdb'] = $this->db;
	}

	public function testKeyIsReadFromBasicUserNameOrOwnHeader(): void {
		// phpcs:disable WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- HTTP Basic is base64 by definition.
		$this->assertSame( self::KEY, WebserviceAuth::key_from_headers( 'Basic ' . base64_encode( self::KEY . ':' ), '' ) );
		$this->assertSame( self::KEY, WebserviceAuth::key_from_headers( 'basic ' . base64_encode( self::KEY ), '' ) );
		$this->assertSame( self::KEY, WebserviceAuth::key_from_headers( '', ' ' . self::KEY . ' ' ) );
		$this->assertSame( self::KEY, WebserviceAuth::key_from_headers( 'Basic ' . base64_encode( self::KEY . ':x' ), 'OTHER' ), 'Basic wins' );
		// phpcs:enable
		$this->assertSame( '', WebserviceAuth::key_from_headers( 'Bearer abc', '' ) );
		$this->assertSame( '', WebserviceAuth::key_from_headers( 'Basic %%%', '' ) );
		$this->assertSame( '', WebserviceAuth::key_from_headers( '', '' ) );
	}

	public function testGeneratedKeysAreLongRandomAndHashed(): void {
		$key = WebserviceAuth::generate_key();

		$this->assertMatchesRegularExpression( '/^[A-Z0-9]{32}$/', $key );
		$this->assertNotSame( $key, WebserviceAuth::generate_key() );
		$this->assertSame( hash( 'sha256', $key ), WebserviceAuth::hash_key( $key ) );
	}

	private function account( int $active = 1 ): array {
		return array(
			'active'      => $active,
			'permissions' => array( 'zones' => array( 'GET', 'PUT' ) ),
		);
	}

	public function testDecision(): void {
		$this->assertSame( 'disabled', WebserviceAuth::decide( false, self::KEY, $this->account(), 'zones', 'GET' ) );
		$this->assertSame( 'no_key', WebserviceAuth::decide( true, '', null, 'zones', 'GET' ) );
		$this->assertSame( 'bad_key', WebserviceAuth::decide( true, self::KEY, null, 'zones', 'GET' ) );
		$this->assertSame( 'bad_key', WebserviceAuth::decide( true, self::KEY, $this->account( 0 ), 'zones', 'GET' ) );
		$this->assertSame( 'forbidden', WebserviceAuth::decide( true, self::KEY, $this->account(), 'zones', 'DELETE' ) );
		$this->assertSame( 'forbidden', WebserviceAuth::decide( true, self::KEY, $this->account(), 'countries', 'GET' ) );
		$this->assertSame( '', WebserviceAuth::decide( true, self::KEY, $this->account(), 'zones', 'get' ) );
		$this->assertSame( '', WebserviceAuth::decide( true, self::KEY, $this->account(), 'zones', 'HEAD' ), 'HEAD is a GET' );
		$this->assertSame( '', WebserviceAuth::decide( true, self::KEY, $this->account(), 'zones', 'PUT' ) );
	}

	public function testAccountIsFoundByTheHashOfItsKey(): void {
		$this->db->results = array(
			1,
			array(
				array(
					'id_webservice_account' => '5',
					'key_hash'              => WebserviceAuth::hash_key( self::KEY ),
					'active'                => '1',
				),
			),
			2,
			array(
				array(
					'id_webservice_account' => '5',
					'resource'              => 'zones',
					'method'                => 'GET',
				),
				array(
					'id_webservice_account' => '5',
					'resource'              => 'zones',
					'method'                => 'POST',
				),
			),
		);

		$account = WebserviceAuth::account( self::KEY );

		$this->assertSame(
			array(
				'active'      => 1,
				'permissions' => array( 'zones' => array( 'GET', 'POST' ) ),
			),
			$account
		);
		$this->assertStringContainsString( WebserviceAuth::hash_key( self::KEY ), $this->db->calls[0][1] );
	}

	public function testUnknownOrMismatchedKeyHasNoAccount(): void {
		$this->assertNull( WebserviceAuth::account( '' ) );
		$this->assertSame( array(), $this->db->calls, 'no query for an empty key' );

		$this->db->results = array(
			1,
			array(
				array(
					'id_webservice_account' => '5',
					'key_hash'              => str_repeat( 'a', 64 ),
					'active'                => '1',
				),
			),
		);
		$this->assertNull( WebserviceAuth::account( self::KEY ) );
	}

	public function testResourceMapServesOnlyItsModels(): void {
		$this->assertSame( Zone::class, WebserviceResources::model( 'zones' ) );
		$this->assertNull( WebserviceResources::model( 'webservice_accounts' ) );
		$this->assertNull( WebserviceResources::model( 'configuration' ) );
		$this->assertNotContains( 'webservice_accounts', WebserviceResources::names() );
	}
}
