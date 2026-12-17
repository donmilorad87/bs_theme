<?php

declare(strict_types=1);

namespace BlazingSun\Tests\Foundation\Gdpr;

use BlazingSun\Gdpr\ConsentLog;
use BlazingSun\Gdpr\Policies;
use BlazingSun\Gdpr\ProcessingRegister;
use BlazingSun\Gdpr\RequestStore;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/GdprFakes.php';

/** A failed write leaves a trace without the SQL error text, which can quote the row (e-mails, IPs). */
final class DatabaseErrorLogTest extends TestCase {

	private mixed $previous_wpdb = null;

	protected function setUp(): void {
		$GLOBALS['bs_test_options'] = array();
		$this->previous_wpdb        = $GLOBALS['wpdb'] ?? null;
		// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- test double for a failing database, restored in tearDown().
		$GLOBALS['wpdb'] = new class() {
			public string $prefix     = 'wp_';
			public string $last_error = "Duplicate entry 'ana@example.com' for key 'email'";
			public int $insert_id     = 0;
			public function prepare( string $query, mixed ...$args ): string {
				return $query;
			}
			public function get_var( string $query ): ?string {
				return null;
			}
			public function insert( string $table, array $data ): bool {
				return false;
			}
			public function update( string $table, array $data, array $where ): bool {
				return false;
			}
		};
	}

	protected function tearDown(): void {
		$GLOBALS['wpdb'] = $this->previous_wpdb; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- restores the real one.
	}

	public function test_failing_inserts_and_updates_log_the_operation_and_table_but_no_email(): void {
		$log = ErrorLog::during(
			function (): void {
				$this->assertSame( 0, ( new RequestStore() )->insert( array( 'email' => 'ana@example.com' ) ) );
				$this->assertFalse( ( new RequestStore() )->update( 7, array( 'email' => 'ana@example.com' ) ) );
				$this->assertFalse(
					( new ConsentLog() )->record(
						array(
							'consent_id'     => '11111111-2222-3333-4444-555555555555',
							'user_id'        => 3,
							'action'         => 'save',
							'services'       => array(),
							'categories'     => array(),
							'version'        => 1,
							'policy_version' => null,
							'banner_hash'    => '',
							'locale'         => '',
							'page'           => '/',
							'ip'             => '192.0.2.1',
							'user_agent'     => 'x',
						)
					)
				);
				$this->assertSame(
					0,
					( new Policies() )->publish(
						array(
							'document'           => 'privacy',
							'title'              => 'ana@example.com',
							'summary'            => '',
							'url'                => '',
							'requires_reconsent' => false,
						)
					)
				);
				$this->assertFalse( ( new Policies() )->accept( 3, 'privacy', 1, '192.0.2.1', 'x' ) );
				$this->assertSame( 0, ( new ProcessingRegister() )->save( 5, array( 'name' => 'ana@example.com' ) ) );
			}
		);

		$this->assertStringNotContainsString( '@example.com', $log );
		$this->assertStringNotContainsString( 'Duplicate entry', $log );
		$this->assertStringContainsString( 'insert into wp_bs_gdpr_requests failed', $log );
		$this->assertStringContainsString( 'update of row 7 in wp_bs_gdpr_requests failed', $log );
		$this->assertStringContainsString( 'insert into wp_bs_gdpr_consents failed', $log );
		$this->assertStringContainsString( 'insert into wp_bs_gdpr_policies failed', $log );
		$this->assertStringContainsString( 'insert into wp_bs_gdpr_acceptances failed', $log );
		$this->assertStringContainsString( 'update of row 5 in wp_bs_gdpr_processing failed', $log );
	}
}
