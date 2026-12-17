<?php

declare(strict_types=1);

namespace BlazingSun\Tests\Foundation\Gdpr;

use BlazingSun\Gdpr\BreachLog;
use BlazingSun\Gdpr\GdprSettings;
use BlazingSun\Gdpr\PersonalData;
use BlazingSun\Gdpr\Retention;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/GdprFakes.php';

final class RetentionTest extends TestCase {

	private FakeConsentLog $consents;
	private FakeRequestStore $requests;
	private FakeMailer $mailer;
	/** @var array<int,array<string,mixed>> */
	private array $breach_rows = array();
	/** @var array<int,object> */
	private array $users = array();
	/** @var array<int,int> */
	private array $erased = array();

	protected function setUp(): void {
		$GLOBALS['bs_test_options']   = array( 'admin_email' => 'admin@example.com' );
		$GLOBALS['bs_test_user_meta'] = array();
		$GLOBALS['bs_test_users']     = array();
		$this->consents               = new FakeConsentLog();
		$this->requests               = new FakeRequestStore();
		$this->mailer                 = new FakeMailer();
	}

	private function retention(): Retention {
		$test     = $this;
		$breaches = new class( $test ) extends BreachLog {
			public function __construct( private RetentionTest $test ) {}
			public function all(): array {
				return $this->test->breaches();
			}
		};
		$personal = new PersonalData( $this->consents, new FakePolicies(), $this->requests );

		return new class( $this->consents, $this->requests, $breaches, $personal, $this->mailer, $test ) extends Retention {
			public function __construct( $consents, $requests, $breaches, $personal, $mailer, private RetentionTest $test ) {
				parent::__construct( $consents, $requests, $breaches, $personal, $mailer );
			}
			protected function inactive_users( int $cutoff ): array {
				return $this->test->users();
			}
			protected function erase( int $user_id, string $email ): void {
				$this->test->erased( $user_id );
			}
		};
	}

	public function breaches(): array {
		return $this->breach_rows;
	}

	public function users(): array {
		return $this->users;
	}

	public function erased( int $user_id ): void {
		if ( in_array( $user_id, $this->failing_erasures, true ) ) {
			throw new \RuntimeException( "Duplicate entry 'gone@example.com' for key 'user_email' in UPDATE wp_users SET" );
		}
		$this->erased[] = $user_id;
	}

	/** @var array<int,int> Ids whose erasure throws. */
	private array $failing_erasures = array();


	/** @return array<int,object> Two subscribers, 13 months inactive, with the given warning time. */
	private function twoInactive( int $warned_at ): array {
		\update_option(
			GdprSettings::OPTION,
			array(
				'inactive_account_months' => 12,
				'inactive_warning_days'   => 30,
			)
		);
		$users = array();
		foreach ( array( 'gone', 'next' ) as $name ) {
			$id = \wp_insert_user(
				array(
					'user_login' => $name,
					'user_email' => "{$name}@example.com",
					'user_pass'  => 'x',
				)
			);
			if ( $warned_at > 0 ) {
				\update_user_meta( $id, Retention::WARNED_META, (string) $warned_at );
			}
			$users[] = (object) array(
				'ID'              => $id,
				'user_email'      => "{$name}@example.com",
				'user_registered' => self::ago( 13 * MONTH_IN_SECONDS ),
			);
		}
		$this->users = $users;

		return $users;
	}

	public function test_a_failed_warning_email_does_not_stop_the_run_and_is_retried_next_time(): void {
		list( $gone, $next )   = $this->twoInactive( 0 );
		$this->mailer->failing = array( 'gone@example.com' );

		$log = ErrorLog::during(
			function (): void {
				$this->assertSame( 1, $this->retention()->run()['warned'] );
			}
		);

		$this->assertSame( '', \get_user_meta( $gone->ID, Retention::WARNED_META, true ), 'Not marked: retried next run.' );
		$this->assertNotSame( '', \get_user_meta( $next->ID, Retention::WARNED_META, true ) );
		$this->assertStringContainsString( 'user ' . $gone->ID, $log );
		$this->assertStringNotContainsString( '@example.com', $log );

		$this->mailer->failing = array();
		$this->assertSame( 1, $this->retention()->run()['warned'], 'Retried.' );
	}

	public function test_a_failing_erasure_does_not_stop_the_run_and_logs_no_personal_data_or_sql(): void {
		list( $gone, $next )    = $this->twoInactive( time() - 31 * DAY_IN_SECONDS );
		$this->failing_erasures = array( $gone->ID );

		$log = ErrorLog::during(
			function (): void {
				$this->assertSame( 1, $this->retention()->run()['erased'] );
			}
		);

		$this->assertSame( array( $next->ID ), $this->erased );
		$this->assertStringContainsString( 'user ' . $gone->ID, $log );
		$this->assertStringNotContainsString( '@example.com', $log );
		$this->assertStringNotContainsString( 'UPDATE', $log );
	}

	private static function ago( int $seconds ): string {
		return gmdate( 'Y-m-d H:i:s', time() - $seconds );
	}

	public function test_old_consents_closed_and_unverified_requests_are_deleted(): void {
		$this->consents->record( array( 'consent_id' => 'old' ) + array( 'created_at' => self::ago( 25 * MONTH_IN_SECONDS ) ) );
		$this->consents->rows[0]['created_at'] = self::ago( 25 * MONTH_IN_SECONDS );
		$this->consents->record( array( 'consent_id' => 'new' ) );
		$this->requests->insert(
			array(
				'status'     => 'completed',
				'updated_at' => self::ago( 37 * MONTH_IN_SECONDS ),
				'type'       => 'access',
			)
		);
		$this->requests->insert(
			array(
				'status'     => 'completed',
				'updated_at' => self::ago( DAY_IN_SECONDS ),
				'type'       => 'access',
			)
		);
		$this->requests->insert(
			array(
				'status'     => 'unverified',
				'updated_at' => self::ago( 8 * DAY_IN_SECONDS ),
				'type'       => 'access',
			)
		);
		$this->requests->insert(
			array(
				'status'     => 'received',
				'updated_at' => self::ago( 40 * MONTH_IN_SECONDS ),
				'type'       => 'access',
				'due_at'     => gmdate( 'Y-m-d H:i:s', time() + DAY_IN_SECONDS ),
			)
		);

		$summary = $this->retention()->run();

		$this->assertSame( 1, $summary['consents'] );
		$this->assertSame( array( 'new' ), array_column( $this->consents->rows, 'consent_id' ) );
		$this->assertSame( 1, $summary['closed_requests'] );
		$this->assertSame( 1, $summary['unverified_requests'] );
		$this->assertSame( array( 2, 4 ), array_keys( $this->requests->rows ), 'Recent closed and open requests stay.' );
		$this->assertSame( $summary, \get_option( Retention::LAST_RUN_OPTION ) );
		$this->assertFalse( Retention::due() );
	}

	public function test_digest_lists_overdue_requests_and_breaches_near_the_72_hour_deadline(): void {
		$this->requests->insert(
			array(
				'uuid'       => 'r-1',
				'status'     => 'received',
				'type'       => 'access',
				'updated_at' => self::ago( 0 ),
				'due_at'     => self::ago( 60 ),
			)
		);
		$this->breach_rows = array(
			array(
				'title'                 => 'Laptop lost',
				'risk'                  => 'high',
				'status'                => 'open',
				'authority_notified_at' => null,
				'authority_deadline'    => gmdate( 'Y-m-d H:i:s', time() + 10 * HOUR_IN_SECONDS ),
			),
			array(
				'title'                 => 'Far away',
				'risk'                  => 'low',
				'status'                => 'open',
				'authority_notified_at' => null,
				'authority_deadline'    => gmdate( 'Y-m-d H:i:s', time() + 60 * HOUR_IN_SECONDS ),
			),
		);

		$summary = $this->retention()->run();

		$this->assertSame( 2, $summary['digest'] );
		$this->assertSame( array( 'gdpr_overdue_digest' ), $this->mailer->events() );
		$this->assertStringContainsString( 'r-1', $this->mailer->sent[0]['values']['summary'] );
		$this->assertStringContainsString( 'Laptop lost', $this->mailer->sent[0]['values']['summary'] );
	}

	public function test_inactive_accounts_are_warned_first_then_erased(): void {
		\update_option(
			GdprSettings::OPTION,
			array(
				'inactive_account_months' => 12,
				'inactive_warning_days'   => 30,
			)
		);
		$user        = \wp_insert_user(
			array(
				'user_login' => 'old',
				'user_email' => 'old@example.com',
				'user_pass'  => 'x',
			)
		);
		$this->users = array(
			(object) array(
				'ID'              => $user,
				'user_email'      => 'old@example.com',
				'user_registered' => self::ago( 13 * MONTH_IN_SECONDS ),
			),
		);

		$first = $this->retention()->run();
		$this->assertSame( 1, $first['warned'] );
		$this->assertSame( 0, $first['erased'] );
		$this->assertSame( array( 'gdpr_inactive_warning' ), $this->mailer->events() );

		$this->assertSame( 0, $this->retention()->run()['warned'], 'Warned once.' );

		\update_user_meta( $user, Retention::WARNED_META, (string) ( time() - 31 * DAY_IN_SECONDS ) );
		$this->assertSame( 1, $this->retention()->run()['erased'] );
		$this->assertSame( array( $user ), $this->erased );
	}

	public function test_signing_in_after_the_warning_keeps_the_account(): void {
		\update_option( GdprSettings::OPTION, array( 'inactive_account_months' => 12 ) );
		$user = \wp_insert_user(
			array(
				'user_login' => 'back',
				'user_email' => 'back@example.com',
				'user_pass'  => 'x',
			)
		);
		\update_user_meta( $user, Retention::WARNED_META, (string) ( time() - 40 * DAY_IN_SECONDS ) );
		\update_user_meta( $user, Retention::LAST_LOGIN_META, (string) ( time() - DAY_IN_SECONDS ) );
		$this->users = array(
			(object) array(
				'ID'              => $user,
				'user_email'      => 'back@example.com',
				'user_registered' => self::ago( 20 * MONTH_IN_SECONDS ),
			),
		);

		$summary = $this->retention()->run();

		$this->assertSame( 0, $summary['erased'] );
		$this->assertSame( 0, $summary['warned'] );
	}

	public function test_inactive_cleanup_is_off_by_default(): void {
		$this->users = array(
			(object) array(
				'ID'              => 5,
				'user_email'      => 'x@example.com',
				'user_registered' => self::ago( 99 * MONTH_IN_SECONDS ),
			),
		);

		$summary = $this->retention()->run();

		$this->assertSame( 0, $summary['warned'] + $summary['erased'] );
	}
}
