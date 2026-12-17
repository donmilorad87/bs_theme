<?php

declare(strict_types=1);

namespace BlazingSun\Tests\Foundation\Gdpr;

use BlazingSun\Gdpr\GdprMailer;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/GdprFakes.php';

/** A GDPR email that throws must not break the action that sends it (erasure, retention run). */
final class GdprMailerTest extends TestCase {

	public function test_a_throwing_mailer_returns_false_and_logs_the_event_without_the_address(): void {
		$mailer = new class() extends GdprMailer {
			protected function deliver( string $to, string $event, string $subject, string $title, array $paragraphs, array $values ): bool {
				throw new \RuntimeException( 'SMTP refused gone@example.com' );
			}
		};
		$sent   = null;
		$log    = ErrorLog::during(
			function () use ( $mailer, &$sent ): void {
				$sent = $mailer->account_deleted( 'gone@example.com' );
			}
		);

		$this->assertFalse( $sent );
		$this->assertStringContainsString( 'gdpr_account_deleted', $log );
		$this->assertStringNotContainsString( '@example.com', $log );
	}
}
