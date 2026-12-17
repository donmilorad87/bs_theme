<?php
/**
 * Tests for the GDPR REST endpoints: consent record, profile data, account delete.
 *
 * @package BlazingSun\Tests\Auth
 */

namespace BlazingSun\Tests\Auth;

use BlazingSun\Gdpr\GdprSettings;
use BlazingSun\Gdpr\PersonalData;
use BlazingSun\Gdpr\ProfileDetails;
use BlazingSun\Gdpr\RequestService;
use BlazingSun\RestApi\Endpoints\GdprConsent;
use BlazingSun\RestApi\Endpoints\GdprRequest;
use BlazingSun\RestApi\Endpoints\GdprRequestVerify;
use BlazingSun\RestApi\Endpoints\ProfileAccept;
use BlazingSun\RestApi\Endpoints\ProfileData;
use BlazingSun\RestApi\Endpoints\ProfileDelete;
use BlazingSun\RestApi\Endpoints\ProfileDetailsUpdate;
use BlazingSun\RestApi\Endpoints\ProfileExport;
use BlazingSun\RestApi\Endpoints\ProfilePrivacy;
use BlazingSun\RestApi\Endpoints\ProfileRequest;
use BlazingSun\Tests\Foundation\Gdpr\FakeConsentLog;
use BlazingSun\Tests\Foundation\Gdpr\FakeMailer;
use BlazingSun\Tests\Foundation\Gdpr\FakePolicies;
use BlazingSun\Tests\Foundation\Gdpr\FakeRequestStore;

require_once dirname( __DIR__ ) . '/foundation/Gdpr/GdprFakes.php';

class GdprEndpointsTest extends AuthTestCase {

	private FakeConsentLog $consents;
	private FakePolicies $policies;
	private FakeRequestStore $store;
	private FakeMailer $mailer;
	private RequestService $requests;
	private PersonalData $personal_data;

	protected function setUp(): void {
		parent::setUp();
		$GLOBALS['bs_test_posts']     = array();
		$GLOBALS['bs_test_post_meta'] = array();
		$GLOBALS['bs_test_filters']   = array();

		$this->consents      = new FakeConsentLog();
		$this->policies      = new FakePolicies();
		$this->store         = new FakeRequestStore();
		$this->mailer        = new FakeMailer();
		$this->requests      = new RequestService( $this->store, $this->mailer );
		$this->personal_data = new PersonalData( $this->consents, $this->policies, $this->store );
		$GLOBALS['bs_test_filters']['wp_privacy_personal_data_exporters'] = array( array( $this->personal_data, 'register_exporter' ) );
		$GLOBALS['bs_test_filters']['wp_privacy_personal_data_erasers']   = array( array( $this->personal_data, 'register_eraser' ) );
	}

	/* ── consent ─────────────────────────────────────────────────── */

	public function test_consent_route_is_closed_while_gdpr_is_off(): void {
		( new GdprConsent( $this->consents, $this->policies ) )->register();
		$route = $GLOBALS['bs_test_rest_routes']['blazing-sun/v1/gdpr/consent'];

		$this->assertTrue( call_user_func( $route['permission_callback'] ), 'On by default.' );

		\update_option( GdprSettings::OPTION_ENABLED, '0' );
		$this->assertFalse( call_user_func( $route['permission_callback'] ) );
	}

	private function consent( array $params ): \WP_REST_Response {
		return ( new GdprConsent( $this->consents, $this->policies ) )->handle( $this->makeRequest( $params + array( 'action' => 'save' ) ) );
	}

	public function test_consent_issues_a_signed_server_id_and_records_the_proof(): void {
		$this->policies->versions['privacy'] = 3;
		$_SERVER['HTTP_USER_AGENT']          = 'TestBrowser/1.0';
		$response                            = $this->consent(
			array(
				'services'    => array( 'statistics', 'bs_theme', 'necessary', 'made_up', array( 'x' ) ),
				'banner_hash' => str_repeat( 'a', 64 ),
				'page'        => '/blog/post/?utm=secret#x',
				'locale'      => 'sr_RS',
			)
		);
		unset( $_SERVER['HTTP_USER_AGENT'] );
		$data = $response->get_data();
		$row  = $this->consents->rows[0];

		$this->assertSame( 200, $response->get_status() );
		$this->assertMatchesRegularExpression( '/^[0-9a-f-]{36}$/', $data['consent_id'] );
		$this->assertEqualsWithDelta( time(), $data['issued_at'], 5 );
		$this->assertSame( GdprSettings::sign( $data['consent_id'], $data['consent_version'], $data['issued_at'], $data['keys'] ), $data['signature'] );
		$this->assertSame( array( 'statistics', 'bs_theme' ), $data['keys'], 'Unknown and necessary keys are dropped.' );
		$this->assertSame( array( 'bs_theme' ), $row['services'] );
		$this->assertSame( array( 'statistics' ), $row['categories'] );
		$this->assertSame( $data['consent_id'], $row['consent_id'] );
		$this->assertSame( 'save', $row['action'] );
		$this->assertSame( 3, $row['policy_version'] );
		$this->assertSame( str_repeat( 'a', 64 ), $row['banner_hash'] );
		$this->assertSame( '/blog/post/', $row['page'], 'Path only, no query.' );
		$this->assertSame( 'sr_RS', $row['locale'] );
		$this->assertSame( 'TestBrowser/1.0', $row['user_agent'] );
	}

	public function test_a_category_is_not_granted_when_only_some_of_its_services_are(): void {
		\update_option(
			GdprSettings::OPTION,
			array(
				'services' => array(
					array(
						'id'       => 'ga',
						'name'     => 'GA',
						'category' => 'statistics',
					),
					array(
						'id'       => 'hotjar',
						'name'     => 'Hotjar',
						'category' => 'statistics',
					),
				),
			)
		);

		$data = $this->consent( array( 'services' => array( 'statistics', 'ga' ) ) )->get_data();

		$this->assertSame( array( 'ga' ), $data['keys'] );
		$this->assertSame( array(), $data['categories'] );
	}

	public function test_reject_all_and_gpc_store_no_optional_keys(): void {
		$reject = $this->consent(
			array(
				'action'   => 'reject_all',
				'services' => array( 'statistics' ),
			)
		)->get_data();
		$gpc    = $this->consent(
			array(
				'action'   => 'gpc',
				'services' => array( 'statistics' ),
			)
		)->get_data();

		$this->assertSame( array(), $reject['keys'] );
		$this->assertSame( array(), $gpc['keys'] );
		$this->assertSame( 'gpc', $this->consents->rows[1]['action'] );
	}

	public function test_old_scripts_sending_keys_are_still_understood(): void {
		$data = $this->consent( array( 'keys' => array( 'statistics' ) ) )->get_data();

		$this->assertSame( array( 'statistics' ), $data['keys'] );
	}

	public function test_consent_with_unknown_action_or_too_large_body_is_rejected(): void {
		$this->assertSame( 400, $this->consent( array( 'action' => "x' OR 1=1" ) )->get_status() );

		$request = $this->makeRequest( array( 'action' => 'save' ) );
		$request->set_body( str_repeat( 'x', GdprConsent::MAX_BODY_BYTES + 1 ) );
		$this->assertSame( 413, ( new GdprConsent( $this->consents, $this->policies ) )->handle( $request )->get_status() );
		$this->assertSame( array(), $this->consents->rows );
	}

	public function test_consent_is_rate_limited_per_ip(): void {
		for ( $i = 0; $i < GdprConsent::MAX_ATTEMPTS; $i++ ) {
			$this->assertSame( 200, $this->consent( array() )->get_status() );
		}

		$this->assertSame( 429, $this->consent( array() )->get_status() );
	}

	public function test_consent_rate_limit_counts_an_ipv6_64_as_one_client(): void {
		for ( $i = 0; $i < GdprConsent::MAX_ATTEMPTS; $i++ ) {
			$_SERVER['REMOTE_ADDR'] = '2001:db8:1:2::' . dechex( $i + 1 );
			$this->assertSame( 200, $this->consent( array() )->get_status() );
		}

		$_SERVER['REMOTE_ADDR'] = '2001:db8:1:2:ffff:ffff:ffff:ffff';
		$this->assertSame( 429, $this->consent( array() )->get_status(), 'Same /64.' );
		$_SERVER['REMOTE_ADDR'] = '2001:db8:1:3::1';
		$this->assertSame( 200, $this->consent( array() )->get_status(), 'Another /64.' );
		$_SERVER['REMOTE_ADDR'] = '::ffff:192.0.2.1';
		$this->assertSame( 200, $this->consent( array() )->get_status(), 'IPv4-mapped addresses are single IPv4 clients.' );
	}

	public function test_consent_is_refused_and_not_recorded_without_a_signing_secret(): void {
		$GLOBALS['bs_test_filters']['salt'] = array( static fn(): string => '' );

		$this->assertSame( 500, $this->consent( array( 'services' => array( 'statistics' ) ) )->get_status() );
		$this->assertSame( array(), $this->consents->rows );
	}

	/* ── guest requests ──────────────────────────────────────────── */

	public function test_guest_request_is_saved_unverified_and_rate_limited(): void {
		$endpoint = new GdprRequest( $this->requests );
		$request  = fn( string $email ) => $endpoint->handle(
			$this->makeRequest(
				array(
					'type'    => 'access',
					'email'   => $email,
					'name'    => 'Ana',
					'details' => 'Please',
				)
			)
		);

		$this->assertSame( 200, $request( 'ana@example.com' )->get_status() );
		$this->assertSame( 'unverified', $this->store->rows[1]['status'] );
		$this->assertSame(
			400,
			$endpoint->handle(
				$this->makeRequest(
					array(
						'type'  => 'hack',
						'email' => 'ana@example.com',
					)
				)
			)->get_status()
		);

		$request( 'ana@example.com' );
		$request( 'ana@example.com' );
		$this->assertSame( 429, $request( 'ana@example.com' )->get_status() );
	}

	public function test_guest_request_rate_limit_counts_an_ipv6_64_as_one_client(): void {
		$endpoint = new GdprRequest( $this->requests );
		for ( $i = 1; $i <= GdprRequest::MAX_ATTEMPTS + 1; $i++ ) {
			$_SERVER['REMOTE_ADDR'] = '2001:db8:7:7::' . $i;
			$status                 = $endpoint->handle(
				$this->makeRequest(
					array(
						'type'  => 'access',
						'email' => "u{$i}@example.com",
					)
				)
			)->get_status();
		}

		$this->assertSame( 429, $status );
	}

	public function test_verification_link_confirms_once_and_redirects(): void {
		( new GdprRequest( $this->requests ) )->handle(
			$this->makeRequest(
				array(
					'type'  => 'erasure',
					'email' => 'ana@example.com',
				)
			)
		);
		parse_str( (string) wp_parse_url( $this->mailer->sent[0]['values']['link'], PHP_URL_QUERY ), $query );
		$verify = new GdprRequestVerify( $this->requests );

		$first  = $verify->handle( $this->makeRequest( array( 'token' => $query['token'] ), 'GET' ) );
		$second = $verify->handle( $this->makeRequest( array( 'token' => $query['token'] ), 'GET' ) );

		$this->assertSame( 302, $first->get_status() );
		$this->assertStringContainsString( 'bs_request=verified', $first->get_headers()['Location'] );
		$this->assertStringContainsString( 'bs_request=invalid', $second->get_headers()['Location'] );
		$this->assertSame( 'received', $this->store->rows[1]['status'] );
	}

	/* ── profile privacy zone ────────────────────────────────────── */

	public function test_profile_details_are_saved_and_listed_with_requests_and_acceptances(): void {
		$user = $this->registerUser( 'ana', 'ana@example.com' );
		$this->loginAs( $user->ID );
		$this->policies->versions = array(
			'terms'   => 2,
			'privacy' => 1,
		);

		$saved = ( new ProfileDetailsUpdate() )->handle(
			$this->makeRequest(
				array(
					'full_name'        => 'Ana Anić',
					'address'          => "Street 1\nCity",
					'marketing_opt_in' => true,
				)
			)
		);
		( new ProfileRequest( $this->requests ) )->handle(
			$this->makeRequest(
				array(
					'type'    => 'objection',
					'details' => 'No profiling',
				)
			)
		);
		$overview = ( new ProfilePrivacy( $this->consents, $this->policies, $this->store ) )->handle( $this->makeRequest( array(), 'GET' ) )->get_data()['data'];

		$this->assertSame( 200, $saved->get_status() );
		$this->assertSame( "Street 1\nCity", $overview['details']['address'] );
		$this->assertTrue( $overview['details']['marketing_opt_in'] );
		$this->assertNotSame( '', $overview['details']['marketing_opt_in_at'] );
		$this->assertSame( 'received', $overview['requests'][0]['status'] );
		$this->assertNotSame( '', $overview['requests'][0]['due'] );
		$this->assertSame( array( 'terms', 'privacy' ), $overview['missing'] );

		$accepted = ( new ProfileAccept( $this->policies ) )->handle( $this->makeRequest( array( 'accept' => true ) ) );
		$this->assertSame( array(), $accepted->get_data()['data']['missing'] );
	}

	public function test_profile_request_types_are_limited_to_what_cannot_be_self_served(): void {
		$user = $this->registerUser( 'ana', 'ana@example.com' );
		$this->loginAs( $user->ID );
		$endpoint = new ProfileRequest( $this->requests );

		$this->assertSame(
			400,
			$endpoint->handle(
				$this->makeRequest(
					array(
						'type'    => 'erasure',
						'details' => 'x',
					)
				)
			)->get_status()
		);
		$this->assertSame(
			400,
			$endpoint->handle(
				$this->makeRequest(
					array(
						'type'    => 'objection',
						'details' => '  ',
					)
				)
			)->get_status()
		);
		$this->assertSame( array(), $this->store->rows );
	}

	public function test_profile_export_is_a_zip_with_json_and_html(): void {
		$user = $this->registerUser( 'ana', 'ana@example.com' );
		$this->loginAs( $user->ID );
		ProfileDetails::save( $user->ID, array( 'phone' => '123' ) );

		$data = ( new ProfileExport( $this->personal_data ) )->handle( $this->makeRequest( array(), 'GET' ) )->get_data()['data'];
		$zip  = base64_decode( $data['zip'] ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- the endpoint answers with base64.

		$this->assertStringEndsWith( '.zip', $data['filename'] );
		$this->assertStringStartsWith( "PK\x03\x04", $zip );
		$this->assertStringContainsString( 'data.json', $zip );
		$this->assertStringContainsString( 'data.html', $zip );
		$this->assertStringContainsString( '"schema": "gdpr-export/1"', $zip );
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

		$response = ( new ProfileDelete( $this->personal_data, $this->mailer ) )->handle(
			$this->makeRequest(
				array(
					'password' => 'nope',
					'confirm'  => true,
				)
			)
		);

		$this->assertSame( 400, $response->get_status() );
		$this->assertNotFalse( \get_user_by( 'id', $user->ID ) );
	}

	public function test_delete_locks_after_repeated_wrong_passwords(): void {
		$user = $this->registerUser( 'ana', 'ana@example.com', 'Test1234!' );
		$this->loginAs( $user->ID );
		$endpoint = new ProfileDelete( $this->personal_data, $this->mailer );

		for ( $i = 0; $i < ProfileDelete::MAX_ATTEMPTS; $i++ ) {
			$endpoint->handle(
				$this->makeRequest(
					array(
						'password' => 'nope',
						'confirm'  => true,
					)
				)
			);
		}
		$response = $endpoint->handle(
			$this->makeRequest(
				array(
					'password' => 'Test1234!',
					'confirm'  => true,
				)
			)
		);

		$this->assertSame( 429, $response->get_status() );
		$this->assertNotFalse( \get_user_by( 'id', $user->ID ) );
	}

	public function test_staff_accounts_cannot_delete_themselves(): void {
		$user = $this->registerUser( 'boss', 'boss@example.com', 'Test1234!', true, 'administrator' );
		$this->loginAs( $user->ID );

		$response = ( new ProfileDelete( $this->personal_data, $this->mailer ) )->handle(
			$this->makeRequest(
				array(
					'password' => 'Test1234!',
					'confirm'  => true,
				)
			)
		);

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

		$endpoint = new ProfileDelete( $this->personal_data, $this->mailer );

		$this->assertSame( 400, $endpoint->handle( $this->makeRequest( array( 'password' => 'Test1234!' ) ) )->get_status(), 'The confirmation box is required.' );
		$response = $endpoint->handle(
			$this->makeRequest(
				array(
					'password' => 'Test1234!',
					'confirm'  => true,
				)
			)
		);

		$this->assertSame( 200, $response->get_status() );
		$this->assertTrue( $response->get_data()['success'] );
		$this->assertFalse( \get_user_by( 'id', $user->ID ) );
		$this->assertSame( array(), $GLOBALS['bs_test_posts'] );
		$this->assertSame( 0, \get_current_user_id() );
		$this->assertSame( array( 'gdpr_account_deleted' ), $this->mailer->events() );
	}
}
