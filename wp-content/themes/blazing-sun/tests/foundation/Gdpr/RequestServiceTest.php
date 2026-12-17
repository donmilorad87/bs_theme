<?php

declare(strict_types=1);

namespace BlazingSun\Tests\Foundation\Gdpr;

use BlazingSun\Gdpr\RequestService;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/GdprFakes.php';

final class RequestServiceTest extends TestCase {

	private FakeRequestStore $store;
	private FakeMailer $mailer;
	private RequestService $service;

	protected function setUp(): void {
		$GLOBALS['bs_test_options'] = array( 'admin_email' => 'admin@example.com' );
		$this->store                = new FakeRequestStore();
		$this->mailer               = new FakeMailer();
		$this->service              = new RequestService( $this->store, $this->mailer );
	}

	private function guestToken(): string {
		$this->service->create_guest( 'access', 'ana@example.com', 'Ana', 'Please send my data', 'https://site.test/verify' );
		parse_str( (string) wp_parse_url( $this->mailer->sent[0]['values']['link'], PHP_URL_QUERY ), $query );
		return (string) $query['token'];
	}

	public function test_guest_request_is_unverified_and_stores_only_a_hash_of_the_token(): void {
		$token = $this->guestToken();
		$row   = $this->store->rows[1];

		$this->assertSame( 'unverified', $row['status'] );
		$this->assertSame( hash( 'sha256', $token ), $row['verify_token_hash'] );
		$this->assertNull( $row['due_at'] );
		$this->assertSame( array( 'gdpr_request_verify' ), $this->mailer->events() );
		$this->assertSame( 'ana@example.com', $this->mailer->sent[0]['to'] );
	}

	public function test_verification_starts_the_30_day_clock_notifies_both_sides_and_works_once(): void {
		$token   = $this->guestToken();
		$request = $this->service->verify( $token );

		$this->assertNotNull( $request );
		$this->assertSame( 'received', $request['status'] );
		$this->assertSame( 30 * DAY_IN_SECONDS, strtotime( $request['due_at'] ) - strtotime( $request['received_at'] ) );
		$this->assertNull( $this->store->rows[1]['verify_token_hash'] );
		$this->assertSame( array( 'gdpr_request_verify', 'gdpr_request_received', 'gdpr_request_admin' ), $this->mailer->events() );
		$this->assertSame( 'admin@example.com', $this->mailer->sent[2]['to'] );
		$this->assertNull( $this->service->verify( $token ), 'Single use.' );
	}

	public function test_of_two_concurrent_verifications_only_the_one_that_changed_the_row_acts(): void {
		$token = $this->guestToken();
		// The second click read the row before the first one changed it.
		$this->store->stale = $this->store->rows[1];
		$this->assertNotNull( $this->service->verify( $token ) );

		$this->assertNull( $this->service->verify( $token ), 'The conditional update changes no row.' );
		$this->assertSame( array( 'gdpr_request_verify', 'gdpr_request_received', 'gdpr_request_admin' ), $this->mailer->events(), 'Mails sent once.' );
		$this->assertSame( array( 'created', 'verified' ), array_column( $this->store->events( 1 ), 'event' ) );
	}

	public function test_an_expired_or_malformed_token_does_not_verify(): void {
		$token                              = $this->guestToken();
		$this->store->rows[1]['created_at'] = gmdate( 'Y-m-d H:i:s', time() - 49 * HOUR_IN_SECONDS );

		$this->assertNull( $this->service->verify( $token ) );
		$this->assertNull( $this->service->verify( "' OR 1=1" ) );
		$this->assertSame( 'unverified', $this->store->rows[1]['status'] );
	}

	public function test_unknown_type_or_bad_email_is_refused(): void {
		$this->assertNull( $this->service->create_guest( 'hack', 'ana@example.com', '', '', 'x' ) );
		$this->assertNull( $this->service->create_guest( 'access', 'not-an-email', '', '', 'x' ) );
		$this->assertSame( array(), $this->store->rows );
	}

	public function test_user_request_is_received_at_once(): void {
		$request = $this->service->create_for_user( 7, 'ana@example.com', 'Ana', 'objection', 'Stop newsletters' );

		$this->assertSame( 'received', $request['status'] );
		$this->assertSame( 7, $request['user_id'] );
		$this->assertNotNull( $request['due_at'] );
	}

	public function test_lifecycle_start_note_extend_complete_with_timeline(): void {
		$request = $this->service->create_for_user( 7, 'ana@example.com', 'Ana', 'rectification', 'Fix my address' );
		$id      = (int) $request['id'];

		$this->assertSame( '', $this->service->act( $id, 1, 'start', '' ) );
		$this->assertSame( 'in_progress', $this->store->rows[ $id ]['status'] );
		$this->assertNotSame( '', $this->service->act( $id, 1, 'note', '' ), 'A note needs text.' );
		$this->assertSame( '', $this->service->act( $id, 1, 'note', 'Called the user' ) );

		$this->assertSame( '', $this->service->act( $id, 1, 'extend', 'Complex request', 60 ) );
		$row = $this->store->rows[ $id ];
		$this->assertSame( 'extended', $row['status'] );
		$this->assertSame( 90 * DAY_IN_SECONDS, strtotime( $row['extended_until'] ) - strtotime( $row['received_at'] ) );
		$this->assertNotSame( '', $this->service->act( $id, 1, 'extend', 'Again', 1 ), 'Only one extension.' );

		$this->assertNotSame( '', $this->service->act( $id, 1, 'complete', '' ), 'A response is required.' );
		$this->assertSame( '', $this->service->act( $id, 1, 'complete', 'Address corrected.' ) );
		$this->assertSame( 'completed', $this->store->rows[ $id ]['status'] );
		$this->assertNotSame( '', $this->service->act( $id, 1, 'start', '' ), 'A closed request cannot be reopened.' );

		$this->assertSame( array( 'created', 'start', 'note', 'extend', 'complete' ), array_column( $this->store->events( $id ), 'event' ) );
		$this->assertContains( 'gdpr_request_extended', $this->mailer->events() );
		$this->assertContains( 'gdpr_request_completed', $this->mailer->events() );
	}

	public function test_extension_beyond_90_days_or_60_days_is_refused(): void {
		$id = (int) $this->service->create_for_user( 7, 'ana@example.com', '', 'other', 'x' )['id'];

		$this->assertNotSame( '', $this->service->act( $id, 1, 'extend', 'Too long', 61 ) );
		$this->assertNotSame( '', $this->service->act( $id, 1, 'extend', 'Zero', 0 ) );
		$this->assertSame( 'received', $this->store->rows[ $id ]['status'] );
	}

	public function test_reject_needs_a_response_and_emails_the_subject(): void {
		$id = (int) $this->service->create_for_user( 7, 'ana@example.com', '', 'objection', 'x' )['id'];

		$this->assertSame( '', $this->service->act( $id, 1, 'reject', 'Legal obligation to keep invoices.' ) );
		$this->assertSame( 'rejected', $this->store->rows[ $id ]['status'] );
		$this->assertSame( 'gdpr_request_rejected', end( $this->mailer->sent )['event'] );
	}

	public function test_overdue_uses_the_extended_date_when_there_is_one(): void {
		$now     = time();
		$request = array(
			'status'         => 'received',
			'due_at'         => gmdate( 'Y-m-d H:i:s', $now - 60 ),
			'extended_until' => null,
		);

		$this->assertTrue( RequestService::is_overdue( $request, $now ) );

		$request['status']         = 'extended';
		$request['extended_until'] = gmdate( 'Y-m-d H:i:s', $now + 3600 );
		$this->assertFalse( RequestService::is_overdue( $request, $now ) );

		$request['status']         = 'completed';
		$request['extended_until'] = null;
		$this->assertFalse( RequestService::is_overdue( $request, $now ), 'Closed requests are never overdue.' );
	}
}
