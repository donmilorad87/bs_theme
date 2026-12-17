<?php

declare(strict_types=1);

namespace BlazingSun\Tests\Foundation\Gdpr;

use BlazingSun\Gdpr\Admin\GdprAdminController;
use BlazingSun\Gdpr\Admin\GdprAdminData;
use BlazingSun\Gdpr\Admin\GdprRecordsController;
use BlazingSun\Gdpr\PersonalData;
use BlazingSun\Gdpr\RequestService;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/GdprFakes.php';

// phpcs:disable WordPress.Security.NonceVerification.Missing -- the tests set up the posted form.

/** GDPR admin page: dashboard numbers, filters, recipients, and who may post its forms. */
final class AdminGdprTest extends TestCase {

	private FakeRequestStore $store;
	private FakeMailer $mailer;
	private RequestService $requests;

	protected function setUp(): void {
		$GLOBALS['bs_test_options']      = array( '_throw_on_redirect' => true );
		$GLOBALS['bs_test_users']        = array();
		$GLOBALS['bs_test_user_meta']    = array();
		$GLOBALS['bs_test_current_user'] = 0;
		$_POST                           = array();
		$_REQUEST                        = array();
		$this->store                     = new FakeRequestStore();
		$this->mailer                    = new FakeMailer();
		$this->requests                  = new RequestService( $this->store, $this->mailer );
	}

	private function controller(): GdprRecordsController {
		return new GdprRecordsController( $this->requests, new PersonalData( new FakeConsentLog(), new FakePolicies(), $this->store ), new FakePolicies(), null, null, $this->mailer );
	}

	private function loginAdmin(): void {
		$id = \wp_insert_user(
			array(
				'user_login' => 'boss',
				'user_email' => 'boss@example.com',
				'user_pass'  => 'x',
				'role'       => 'administrator',
			)
		);
		\wp_set_current_user( $id );
	}

	private static function at( int $offset ): string {
		return gmdate( 'Y-m-d H:i:s', time() + $offset );
	}

	public function test_dashboard_counts_open_overdue_soon_and_breaches_in_the_window(): void {
		$now      = time();
		$requests = array(
			array(
				'status'         => 'received',
				'due_at'         => self::at( -60 ),
				'extended_until' => null,
			),
			array(
				'status'         => 'in_progress',
				'due_at'         => self::at( 3 * DAY_IN_SECONDS ),
				'extended_until' => null,
			),
			array(
				'status'         => 'extended',
				'due_at'         => self::at( -DAY_IN_SECONDS ),
				'extended_until' => self::at( 40 * DAY_IN_SECONDS ),
			),
			array(
				'status'         => 'completed',
				'due_at'         => self::at( -60 ),
				'extended_until' => null,
			),
		);
		$breaches = array(
			array(
				'risk'                  => 'high',
				'status'                => 'open',
				'authority_notified_at' => null,
				'authority_deadline'    => self::at( 10 * HOUR_IN_SECONDS ),
			),
			array(
				'risk'                  => 'high',
				'status'                => 'open',
				'authority_notified_at' => self::at( -60 ),
				'authority_deadline'    => self::at( HOUR_IN_SECONDS ),
			),
		);

		$stats = GdprAdminData::dashboard( $requests, $breaches, $now );

		$this->assertSame( 3, $stats['open'] );
		$this->assertSame( 1, $stats['overdue'] );
		$this->assertSame( 1, $stats['due_soon'] );
		$this->assertCount( 1, $stats['breaches'] );
		$this->assertSame( 10.0, $stats['breaches'][0]['hours'] );
		$this->assertCount( 1, GdprAdminData::overdue_only( $requests, $now ) );
	}

	public function test_consent_filters_accept_only_valid_values_and_find_users_by_email(): void {
		$user = \wp_insert_user(
			array(
				'user_login' => 'ana',
				'user_email' => 'ana@example.com',
				'user_pass'  => 'x',
			)
		);

		$filters = GdprAdminData::consent_filters(
			array(
				'consent_id' => '11111111-2222-3333-4444-555555555555',
				'user'       => 'ana@example.com',
				'from'       => '2026-12-01',
				'to'         => "2026-12-31' OR 1=1",
			)
		);

		$this->assertSame( '11111111-2222-3333-4444-555555555555', $filters['consent_id'] );
		$this->assertSame( $user, $filters['user_id'] );
		$this->assertSame( '2026-12-01', $filters['from'] );
		$this->assertArrayNotHasKey( 'to', $filters );
		$this->assertSame( -1, GdprAdminData::consent_filters( array( 'user' => 'nobody@example.com' ) )['user_id'], 'An unknown user matches nothing, not everything.' );
		$this->assertSame( array(), GdprAdminData::consent_filters( array( 'consent_id' => 'x' ) ) );
	}

	public function test_breach_recipients_resolve_user_ids_drop_invalid_and_duplicates(): void {
		$user = \wp_insert_user(
			array(
				'user_login' => 'ana',
				'user_email' => 'Ana@Example.com',
				'user_pass'  => 'x',
			)
		);

		$this->assertSame(
			array( 'ana@example.com', 'bob@example.com' ),
			GdprAdminData::recipients( "{$user}\nbob@example.com, not-an-email; ana@example.com\n999" )
		);
		$this->assertCount( GdprAdminData::MAX_RECIPIENTS, GdprAdminData::recipients( implode( "\n", array_map( static fn( int $i ): string => "u{$i}@example.com", range( 1, 600 ) ) ) ) );
	}

	public function test_forms_refuse_users_without_manage_options(): void {
		$id = \wp_insert_user(
			array(
				'user_login' => 'sub',
				'user_email' => 'sub@example.com',
				'user_pass'  => 'x',
			)
		);
		\wp_set_current_user( $id );
		$_POST['_wpnonce'] = 'nonce-bs_admin_gdpr_request';
		$_REQUEST          = $_POST;

		$this->expectExceptionMessage( 'wp_die:403' );
		$this->controller()->request_action();
	}

	public function test_forms_refuse_a_missing_nonce(): void {
		$this->loginAdmin();

		$this->expectExceptionMessage( 'wp_die:403' );
		GdprAdminController::guard( 'bs_admin_gdpr_breach' );
	}

	public function test_admin_completes_a_request_and_is_sent_back_to_it(): void {
		$this->loginAdmin();
		$request  = $this->requests->create_for_user( 7, 'ana@example.com', 'Ana', 'objection', 'x' );
		$_POST    = array(
			'_wpnonce'   => 'nonce-bs_admin_gdpr_request',
			'request_id' => (string) $request['id'],
			'op'         => 'complete',
			'text'       => 'Done.',
		);
		$_REQUEST = $_POST;

		try {
			$this->controller()->request_action();
			$this->fail( 'Expected a redirect.' );
		} catch ( \RuntimeException $redirect ) {
			$this->assertStringContainsString( 'bs_request=' . $request['id'], $redirect->getMessage() );
			$this->assertStringContainsString( 'bs_saved=1', $redirect->getMessage() );
		}
		$this->assertSame( 'completed', $this->store->rows[ $request['id'] ]['status'] );
	}

	public function test_erasure_needs_the_confirmation_box(): void {
		$this->loginAdmin();
		$request  = $this->requests->create_for_user( 7, 'ana@example.com', 'Ana', 'objection', 'x' );
		$_POST    = array(
			'_wpnonce'   => 'nonce-bs_admin_gdpr_request_erase',
			'request_id' => (string) $request['id'],
		);
		$_REQUEST = $_POST;

		try {
			$this->controller()->request_erase();
			$this->fail( 'Expected a redirect.' );
		} catch ( \RuntimeException $redirect ) {
			$this->assertStringContainsString( 'bs_error=1', $redirect->getMessage() );
		}
		$this->assertNotContains( 'erased', array_column( $this->store->events( (int) $request['id'] ), 'event' ) );
	}

	/** @return array<int,string> Event names logged for the request after the admin posted $action. */
	private function postOnUnverified( string $action, string $nonce ): array {
		$this->loginAdmin();
		$request  = $this->requests->create_guest( 'access', 'victim@example.com', 'V', '', 'https://site.test/verify' );
		$_POST    = array(
			'_wpnonce'   => $nonce,
			'request_id' => (string) $request['id'],
			'confirm'    => '1',
		);
		$_REQUEST = $_POST;

		try {
			$this->controller()->$action();
			$this->fail( 'Expected a redirect.' );
		} catch ( \RuntimeException $redirect ) {
			$this->assertStringContainsString( 'bs_error=1', $redirect->getMessage() );
		}

		return array_column( $this->store->events( (int) $request['id'] ), 'event' );
	}

	public function test_export_refuses_a_request_whose_email_was_not_verified(): void {
		$this->assertNotContains( 'exported', $this->postOnUnverified( 'request_export', 'nonce-bs_admin_gdpr_request_export' ) );
	}

	public function test_erasure_refuses_a_request_whose_email_was_not_verified(): void {
		$this->assertNotContains( 'erased', $this->postOnUnverified( 'request_erase', 'nonce-bs_admin_gdpr_request_erase' ) );
	}
}
