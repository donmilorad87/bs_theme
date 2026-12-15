<?php
/**
 * Tests of Notify\ConsentRules and Notify\NotificationService: consent per channel kind, channel order with fallback,
 * logging (masked, no secrets), dead push subscriptions, retries with backoff.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Tests;

use BlazingSun\Store\Notify\ChannelInterface;
use BlazingSun\Store\Notify\ConsentRules;
use BlazingSun\Store\Notify\Message;
use BlazingSun\Store\Notify\NotificationService;
use BlazingSun\Store\Notify\Recipient;
use BlazingSun\Store\Notify\Result;
use PHPUnit\Framework\TestCase;

final class NotificationServiceTest extends TestCase {

	/** @var array<int,array<string,mixed>> */
	private array $logged = array();

	/** @var int[] */
	private array $gone = array();

	/** @var string[] */
	private array $tried = array();

	private function channel( string $id, string $kind, Result $result ): ChannelInterface {
		$tried = &$this->tried;

		return new class( $id, $kind, $result, $tried ) implements ChannelInterface {
			public function __construct( private string $id, private string $kind, private Result $result, private array &$tried ) {}
			public function id(): string {
				return $this->id;
			}
			public function label(): string {
				return $this->id;
			}
			public function kind(): string {
				return $this->kind;
			}
			public function fields(): array {
				return array();
			}
			public function is_configured(): bool {
				return true;
			}
			public function send( Message $message, Recipient $recipient ): Result {
				$this->tried[] = $this->id;
				return $this->result;
			}
		};
	}

	/**
	 * @param ChannelInterface[] $channels Channels.
	 * @param string[]           $refused  Kinds without consent.
	 */
	private function service( array $channels, array $refused = array() ): NotificationService {
		return new NotificationService(
			$channels,
			static fn( string $kind, Recipient $r ): bool => ! in_array( $kind, $refused, true ),
			function ( array $row ): int {
				$this->logged[] = $row;
				return count( $this->logged );
			},
			function ( array $ids ): void {
				$this->gone = array_merge( $this->gone, $ids );
			}
		);
	}

	private static function recipient(): Recipient {
		return new Recipient(
			3,
			'ana@example.com',
			'+381641234567',
			array(
				array(
					'id'   => 1,
					'type' => 'webpush',
				),
			)
		);
	}

	public function test_email_consent_rules(): void {
		$this->assertTrue( ConsentRules::allows( 'email', null, false, false ), 'GDPR off: a guest who typed the address may get reminders' );
		$this->assertTrue( ConsentRules::allows( 'email', null, true, true ), 'GDPR on: a registered customer (soft opt-in)' );
		$this->assertFalse( ConsentRules::allows( 'email', null, true, false ), 'GDPR on: a guest needs to tick the box' );
		$this->assertTrue( ConsentRules::allows( 'email', true, true, false ) );
		$this->assertFalse( ConsentRules::allows( 'email', false, false, true ), 'unsubscribed is final' );
	}

	public function test_sms_needs_an_explicit_yes_and_push_a_subscription(): void {
		$this->assertFalse( ConsentRules::allows( 'sms', null, false, true ) );
		$this->assertTrue( ConsentRules::allows( 'sms', true, true, false ) );
		$this->assertFalse( ConsentRules::allows( 'sms', false, false, true ) );
		$this->assertTrue( ConsentRules::allows( 'push', null, true, false ), 'the browser permission is the consent' );
		$this->assertFalse( ConsentRules::allows( 'push', false, false, true ) );
		$this->assertSame( ConsentRules::allows( 'email', null, true, false ), ConsentRules::allows( 'connector', null, true, false ), 'connectors follow email' );
	}

	public function test_first_kind_that_works_wins_and_the_rest_is_not_tried(): void {
		$service = $this->service(
			array(
				$this->channel( 'email', 'email', Result::sent( 'e1' ) ),
				$this->channel( 'webpush', 'push', Result::failed( 'down', true ) ),
				$this->channel( 'twilio', 'sms', Result::sent( 'SM1' ) ),
			)
		);
		$result  = $service->send(
			new Message( 'k' ),
			self::recipient(),
			array( 'push', 'sms', 'email' ),
			array(
				'type' => 'recovery_cart',
				'id'   => 9,
			)
		);
		$this->assertTrue( $result->ok() );
		$this->assertSame( 'twilio', $result->channel );
		$this->assertSame( array( 'webpush', 'twilio' ), $this->tried );
		$this->assertCount( 2, $this->logged );
		$this->assertSame( 'failed', $this->logged[0]['status'] );
		$this->assertNull( $this->logged[0]['retry_at'], 'no retry once another channel delivered' );
		$this->assertSame( 'sent', $this->logged[1]['status'] );
		$this->assertSame( '+3816*****567', $this->logged[1]['recipient'] );
		$this->assertSame( 'recovery_cart', $this->logged[1]['object_type'] );
		$this->assertSame( 9, $this->logged[1]['object_id'] );
		$this->assertNull( $this->logged[1]['payload'] );
	}

	public function test_kinds_without_consent_are_skipped_and_logged(): void {
		$service = $this->service(
			array(
				$this->channel( 'twilio', 'sms', Result::sent() ),
				$this->channel( 'email', 'email', Result::sent() ),
			),
			array( 'sms' )
		);
		$result  = $service->send( new Message( 'k' ), self::recipient(), array( 'sms', 'email' ) );
		$this->assertSame( 'email', $result->channel );
		$this->assertSame( array( 'email' ), $this->tried );
		$this->assertSame( 'skipped', $this->logged[0]['status'] );
		$this->assertSame( 'consent', $this->logged[0]['error'] );
	}

	public function test_two_sms_providers_the_second_is_a_fallback(): void {
		$service = $this->service(
			array(
				$this->channel( 'infobip', 'sms', Result::failed( 'HTTP 401', false ) ),
				$this->channel( 'twilio', 'sms', Result::sent() ),
			)
		);
		$this->assertSame( 'twilio', $service->send( new Message( 'k' ), self::recipient(), array( 'sms' ) )->channel );
	}

	public function test_a_retryable_failure_of_every_channel_is_scheduled_with_its_payload(): void {
		$service = $this->service( array( $this->channel( 'email', 'email', Result::failed( 'smtp down', true ) ) ) );
		$result  = $service->send( new Message( 'k', 'Subject' ), self::recipient(), array( 'email' ) );
		$this->assertFalse( $result->ok() );
		$row = $this->logged[0];
		$this->assertSame( 'retrying', $row['status'] );
		$this->assertSame( 1, $row['attempts'] );
		$this->assertGreaterThan( time(), $row['retry_at'] );
		$this->assertSame( 'Subject', $row['payload']['message']['subject'] );
		$this->assertSame( 'ana@example.com', $row['payload']['recipient']['email'] );
	}

	public function test_a_final_failure_keeps_its_payload_for_send_again(): void {
		$service = $this->service( array( $this->channel( 'twilio', 'sms', Result::failed( 'HTTP 401 bad key', false ) ) ) );
		$service->send( new Message( 'k', '', '', '', 'Hi' ), self::recipient(), array( 'sms' ) );
		$this->assertSame( 'failed', $this->logged[0]['status'] );
		$this->assertNull( $this->logged[0]['retry_at'] );
		$this->assertSame( 'Hi', $this->logged[0]['payload']['message']['sms'] );
	}

	public function test_backoff_grows_then_stops(): void {
		$this->assertSame( 1300, NotificationService::next_retry( 1, 1000 ) );
		$this->assertSame( 2800, NotificationService::next_retry( 2, 1000 ) );
		$this->assertSame( 8200, NotificationService::next_retry( 3, 1000 ) );
		$this->assertNull( NotificationService::next_retry( 4, 1000 ) );
	}

	public function test_retry_runs_the_same_channel_and_finishes_the_row(): void {
		$service = $this->service( array( $this->channel( 'email', 'email', Result::sent( 'ok' ) ) ) );
		$row     = array(
			'id'       => 5,
			'channel'  => 'email',
			'attempts' => 1,
			'payload'  => array(
				'message'   => ( new Message( 'k', 'S' ) )->to_array(),
				'recipient' => self::recipient()->to_array(),
			),
		);
		$this->assertTrue( $service->retry( $row )->ok() );
		$this->assertSame( 5, $this->logged[0]['id'] );
		$this->assertSame( 2, $this->logged[0]['attempts'] );
		$this->assertSame( 'sent', $this->logged[0]['status'] );
		$this->assertNull( $this->logged[0]['payload'], 'personal data is dropped once finished' );
	}

	public function test_retry_of_a_channel_that_was_switched_off_gives_up(): void {
		$service = $this->service( array() );
		$result  = $service->retry(
			array(
				'id'       => 5,
				'channel'  => 'twilio',
				'attempts' => 1,
				'payload'  => array(),
			)
		);
		$this->assertFalse( $result->ok() );
		$this->assertSame( 'failed', $this->logged[0]['status'] );
	}

	public function test_dead_push_subscriptions_are_reported(): void {
		$service = $this->service( array( $this->channel( 'webpush', 'push', Result::failed( 'gone', false, array( 1 ) ) ) ) );
		$service->send( new Message( 'k' ), self::recipient(), array( 'push' ) );
		$this->assertSame( array( 1 ), $this->gone );
	}

	public function test_send_all_reaches_every_connector(): void {
		$service = $this->service(
			array(
				$this->channel( 'bloomreach', 'connector', Result::sent() ),
				$this->channel( 'webhook', 'connector', Result::failed( 'HTTP 500', true ) ),
				$this->channel( 'email', 'email', Result::sent() ),
			)
		);
		$results = $service->send_all( new Message( 'k', '', '', '', '', '', '', '', '', 'cart_abandoned' ), self::recipient(), 'connector' );
		$this->assertSame( array( 'bloomreach', 'webhook' ), array_keys( $results ) );
		$this->assertSame( array( 'bloomreach', 'webhook' ), $this->tried );
		$this->assertSame( 'retrying', $this->logged[1]['status'] );
	}

	public function test_unknown_kinds_are_ignored(): void {
		$service = $this->service( array( $this->channel( 'email', 'email', Result::sent() ) ) );
		$this->assertSame( 'skipped', $service->send( new Message( 'k' ), self::recipient(), array( 'fax' ) )->status );
		$this->assertSame( array(), $this->tried );
	}
}
