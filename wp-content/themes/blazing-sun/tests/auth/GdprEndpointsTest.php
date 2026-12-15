<?php
/**
 * Tests for the GDPR REST endpoints: consent record, profile data, account delete.
 *
 * @package BlazingSun\Tests\Auth
 */

namespace BlazingSun\Tests\Auth;

use BlazingSun\Gdpr\ConsentLog;
use BlazingSun\Gdpr\GdprSettings;
use BlazingSun\Gdpr\PersonalData;
use BlazingSun\RestApi\Endpoints\GdprConsent;
use BlazingSun\RestApi\Endpoints\ProfileData;
use BlazingSun\RestApi\Endpoints\ProfileDelete;

class GdprEndpointsTest extends AuthTestCase {

	private const UUID = '11111111-2222-3333-4444-555555555555';

	private ConsentLog $consents;
	private PersonalData $personal_data;

	protected function setUp(): void {
		parent::setUp();
		$GLOBALS['bs_test_posts']     = array();
		$GLOBALS['bs_test_post_meta'] = array();
		$GLOBALS['bs_test_filters']   = array();

		$this->consents = new class() extends ConsentLog {
			/** @var array<int,array<string,mixed>> */
			public array $rows = array();

			public function record( string $consent_id, int $user_id, array $keys, int $version, string $ip ): bool {
				$this->rows[] = compact( 'consent_id', 'user_id', 'keys', 'version', 'ip' );
				return true;
			}

			public function prune( int $months ): void {}

			public function for_user( int $user_id ): array {
				return array();
			}

			public function delete_for_user( int $user_id ): int {
				return 0;
			}
		};

		$this->personal_data = new PersonalData( $this->consents );
		$GLOBALS['bs_test_filters']['wp_privacy_personal_data_exporters'] = array( array( $this->personal_data, 'register_exporter' ) );
		$GLOBALS['bs_test_filters']['wp_privacy_personal_data_erasers']   = array( array( $this->personal_data, 'register_eraser' ) );
	}

	/* ── consent ─────────────────────────────────────────────────── */

	public function test_consent_route_is_closed_while_gdpr_is_off(): void {
		( new GdprConsent( $this->consents ) )->register();
		$route = $GLOBALS['bs_test_rest_routes']['blazing-sun/v1/gdpr/consent'];

		$this->assertFalse( call_user_func( $route['permission_callback'] ) );

		\update_option( GdprSettings::OPTION_ENABLED, '1' );
		$this->assertTrue( call_user_func( $route['permission_callback'] ) );
	}

	public function test_consent_is_recorded_with_known_keys_only(): void {
		$response = ( new GdprConsent( $this->consents ) )->handle(
			$this->makeRequest(
				array(
					'consent_id' => self::UUID,
					'keys'       => array( 'statistics', 'necessary', 'made_up', array( 'x' ) ),
				)
			)
		);

		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( array( 'statistics' ), $this->consents->rows[0]['keys'] );
		$this->assertSame( self::UUID, $this->consents->rows[0]['consent_id'] );
	}

	public function test_consent_with_a_bad_id_is_rejected(): void {
		$response = ( new GdprConsent( $this->consents ) )->handle( $this->makeRequest( array( 'consent_id' => "x' OR 1=1" ) ) );

		$this->assertSame( 400, $response->get_status() );
		$this->assertSame( array(), $this->consents->rows );
	}

	public function test_consent_is_rate_limited_per_ip(): void {
		$endpoint = new GdprConsent( $this->consents );
		$request  = $this->makeRequest( array( 'consent_id' => self::UUID ) );

		for ( $i = 0; $i < GdprConsent::MAX_ATTEMPTS; $i++ ) {
			$this->assertSame( 200, $endpoint->handle( $request )->get_status() );
		}

		$this->assertSame( 429, $endpoint->handle( $request )->get_status() );
	}

	/* ── profile data ────────────────────────────────────────────── */

	public function test_profile_data_returns_the_users_groups(): void {
		$user = $this->registerUser( 'ana', 'ana@example.com' );
		$this->loginAs( $user->ID );

		$response = ( new ProfileData( $this->personal_data ) )->handle( $this->makeRequest( array(), 'GET' ) );
		$data     = $response->get_data();

		$this->assertSame( 200, $response->get_status() );
		$this->assertContains( 'Account', array_column( $data['data']['groups'], 'label' ) );
	}

	/* ── delete account ──────────────────────────────────────────── */

	public function test_delete_with_wrong_password_keeps_the_account(): void {
		$user = $this->registerUser( 'ana', 'ana@example.com', 'Test1234!' );
		$this->loginAs( $user->ID );

		$response = ( new ProfileDelete( $this->personal_data ) )->handle( $this->makeRequest( array( 'password' => 'nope' ) ) );

		$this->assertSame( 400, $response->get_status() );
		$this->assertNotFalse( \get_user_by( 'id', $user->ID ) );
	}

	public function test_delete_locks_after_repeated_wrong_passwords(): void {
		$user = $this->registerUser( 'ana', 'ana@example.com', 'Test1234!' );
		$this->loginAs( $user->ID );
		$endpoint = new ProfileDelete( $this->personal_data );

		for ( $i = 0; $i < ProfileDelete::MAX_ATTEMPTS; $i++ ) {
			$endpoint->handle( $this->makeRequest( array( 'password' => 'nope' ) ) );
		}
		$response = $endpoint->handle( $this->makeRequest( array( 'password' => 'Test1234!' ) ) );

		$this->assertSame( 429, $response->get_status() );
		$this->assertNotFalse( \get_user_by( 'id', $user->ID ) );
	}

	public function test_staff_accounts_cannot_delete_themselves(): void {
		$user = $this->registerUser( 'boss', 'boss@example.com', 'Test1234!', true, 'administrator' );
		$this->loginAs( $user->ID );

		$response = ( new ProfileDelete( $this->personal_data ) )->handle( $this->makeRequest( array( 'password' => 'Test1234!' ) ) );

		$this->assertSame( 403, $response->get_status() );
		$this->assertNotFalse( \get_user_by( 'id', $user->ID ) );
	}

	public function test_delete_removes_the_account_its_messages_and_the_session(): void {
		$user                       = $this->registerUser( 'ana', 'ana@example.com', 'Test1234!' );
		$GLOBALS['bs_test_posts'][] = (object) array(
			'ID'          => 10,
			'post_type'   => \BlazingSun\Cpt\ContactMessageCpt::POST_TYPE,
			'post_status' => 'publish',
		);
		\update_post_meta( 10, '_bs_msg_user_id', $user->ID );
		$this->loginAs( $user->ID );

		$response = ( new ProfileDelete( $this->personal_data ) )->handle( $this->makeRequest( array( 'password' => 'Test1234!' ) ) );

		$this->assertSame( 200, $response->get_status() );
		$this->assertTrue( $response->get_data()['success'] );
		$this->assertFalse( \get_user_by( 'id', $user->ID ) );
		$this->assertSame( array(), $GLOBALS['bs_test_posts'] );
		$this->assertSame( 0, \get_current_user_id() );
	}
}
