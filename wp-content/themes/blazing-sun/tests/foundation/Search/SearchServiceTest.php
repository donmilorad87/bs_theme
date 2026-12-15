<?php
/**
 * Engine choice at run time: Elasticsearch when it answers, MySQL when it
 * does not; MySQL is always written; failed Elasticsearch writes are queued.
 *
 * @package BlazingSun
 */

declare(strict_types=1);

namespace BlazingSun\Tests\Foundation\Search;

use BlazingSun\Search\Engine\MysqlBackend;
use BlazingSun\Search\Engine\SearchBackendInterface;
use BlazingSun\Search\SearchService;
use PHPUnit\Framework\TestCase;

final class SearchServiceTest extends TestCase {

	private string $log_file = '';

	protected function setUp(): void {
		$GLOBALS['bs_test_options']   = array();
		$GLOBALS['bs_test_posts']     = array();
		$GLOBALS['bs_test_post_meta'] = array();
		$GLOBALS['bs_test_cron']      = array();
		$this->log_file               = (string) tempnam( sys_get_temp_dir(), 'bs-search-log' );
		ini_set( 'error_log', $this->log_file ); // phpcs:ignore WordPress.PHP.IniSet.Risky -- capture error_log() output in the test.
	}

	protected function tearDown(): void {
		ini_restore( 'error_log' ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.runtime_configuration_ini_restore -- undo the capture from setUp().
		if ( is_file( $this->log_file ) ) {
			unlink( $this->log_file );
		}
	}

	public function test_elasticsearch_answers_when_it_works(): void {
		$mysql  = $this->mysql();
		$remote = $this->remote();

		$results = ( new SearchService( $mysql, $remote ) )->search( 'kafa', 10 );

		$this->assertSame( array( 'es' ), $results );
		$this->assertSame( 1, $remote->calls['search'] );
		$this->assertSame( 0, $mysql->calls['search'] );
	}

	public function test_failure_falls_back_to_mysql_logs_once_and_skips_elasticsearch_for_a_while(): void {
		$mysql          = $this->mysql();
		$remote         = $this->remote();
		$remote->broken = true;
		$service        = new SearchService( $mysql, $remote );

		$this->assertSame( array( 'mysql' ), $service->search( 'kafa', 10 ) );
		$this->assertSame( array( 'mysql' ), $service->search( 'kafa', 10 ) );

		$this->assertSame( 1, $remote->calls['search'], 'second search does not wait for a dead server' );
		$this->assertSame( 2, $mysql->calls['search'] );
		$this->assertSame( 1, substr_count( (string) file_get_contents( $this->log_file ), 'Elasticsearch' ) );
	}

	public function test_without_elasticsearch_only_mysql_is_used(): void {
		$mysql = $this->mysql();

		$this->assertSame( array( 'mysql' ), ( new SearchService( $mysql, null ) )->search( 'kafa', 10 ) );
		$this->assertSame( '', (string) file_get_contents( $this->log_file ) );
	}

	public function test_short_queries_return_nothing(): void {
		$mysql = $this->mysql();

		$this->assertSame( array(), ( new SearchService( $mysql, null ) )->search( ' k ', 10 ) );
		$this->assertSame( 0, $mysql->calls['search'] );
	}

	public function test_search_uses_mysql_while_the_elasticsearch_index_is_being_rebuilt(): void {
		update_option(
			SearchService::REBUILD_OPTION,
			array(
				'after_id' => 10,
				'updated'  => time(),
			)
		);
		$remote = $this->remote();

		$this->assertSame( array( 'mysql' ), ( new SearchService( $this->mysql(), $remote ) )->search( 'kafa', 10 ) );
		$this->assertSame( 0, $remote->calls['search'] );
	}

	public function test_saving_writes_mysql_always_and_queues_a_failed_elasticsearch_write(): void {
		$this->publish( 21 );
		$mysql          = $this->mysql();
		$remote         = $this->remote();
		$remote->broken = true;

		( new SearchService( $mysql, $remote ) )->index_post( 21 );

		$this->assertSame( 1, $mysql->calls['index'] );
		$this->assertSame( array( 21 => 'index' ), get_option( SearchService::QUEUE_OPTION ) );
		$this->assertArrayHasKey( SearchService::RETRY_HOOK, $GLOBALS['bs_test_cron'] );
	}

	public function test_while_elasticsearch_is_down_writes_are_queued_without_trying(): void {
		$this->publish( 21 );
		update_option( SearchService::STATE_OPTION, array( 'down_until' => time() + 60 ) );
		$remote = $this->remote();

		( new SearchService( $this->mysql(), $remote ) )->remove_post( 21 );

		$this->assertSame( 0, $remote->calls['delete'] );
		$this->assertSame( array( 21 => 'delete' ), get_option( SearchService::QUEUE_OPTION ) );
	}

	public function test_unpublished_post_is_removed_from_both_engines(): void {
		$this->publish( 21 );
		$GLOBALS['bs_test_posts'][21]->post_status = 'draft';
		$mysql                                     = $this->mysql();
		$remote                                    = $this->remote();

		( new SearchService( $mysql, $remote ) )->index_post( 21 );

		$this->assertSame( 1, $mysql->calls['delete'] );
		$this->assertSame( 1, $remote->calls['delete'] );
		$this->assertSame( 0, $remote->calls['index'] );
	}

	public function test_retry_drains_the_queue_once_elasticsearch_is_back(): void {
		$this->publish( 21 );
		update_option(
			SearchService::QUEUE_OPTION,
			array(
				21 => 'index',
				30 => 'delete',
			)
		);
		$remote = $this->remote();

		( new SearchService( $this->mysql(), $remote ) )->retry_queue();

		$this->assertSame( 1, $remote->calls['index'] );
		$this->assertSame( 1, $remote->calls['delete'] );
		$this->assertSame( array(), get_option( SearchService::QUEUE_OPTION, array() ) );
	}

	public function test_retry_keeps_the_queue_while_elasticsearch_is_still_down(): void {
		$this->publish( 21 );
		update_option( SearchService::QUEUE_OPTION, array( 21 => 'index' ) );
		$remote         = $this->remote();
		$remote->broken = true;

		( new SearchService( $this->mysql(), $remote ) )->retry_queue();

		$this->assertSame( array( 21 => 'index' ), get_option( SearchService::QUEUE_OPTION ) );
		$this->assertArrayHasKey( SearchService::RETRY_HOOK, $GLOBALS['bs_test_cron'] );
	}

	public function test_fallback_decision(): void {
		$now = 1000;

		$this->assertTrue( SearchService::es_available( array(), $now ) );
		$this->assertFalse( SearchService::es_available( array( 'down_until' => 1001 ), $now ) );
		$this->assertTrue( SearchService::es_available( array( 'down_until' => 1000 ), $now ) );
		$this->assertTrue( SearchService::should_log( array(), $now ) );
		$this->assertFalse( SearchService::should_log( array( 'logged_at' => $now - 10 ), $now ) );
		$this->assertTrue( SearchService::should_log( array( 'logged_at' => $now - SearchService::LOG_EVERY ), $now ) );
	}

	private function publish( int $id ): void {
		$GLOBALS['bs_test_posts'][ $id ]     = (object) array(
			'ID'           => $id,
			'post_title'   => 'Title 6',
			'post_content' => 'kafa',
			'post_excerpt' => '',
			'post_status'  => 'publish',
			'post_type'    => 'page',
			'post_name'    => 'title-6',
		);
		$GLOBALS['bs_test_post_meta'][ $id ] = array( 'bs_language' => 'en' );
	}

	private function mysql(): MysqlBackend {
		return new class() extends MysqlBackend {
			/** @var array<string, int> */
			public array $calls = array(
				'search' => 0,
				'index'  => 0,
				'delete' => 0,
			);

			public function index( array $doc ): bool {
				++$this->calls['index'];
				return true;
			}

			public function delete( int $post_id ): bool {
				++$this->calls['delete'];
				return true;
			}

			public function search( string $query, array $filters ): ?array {
				++$this->calls['search'];
				return array( 'mysql' => 1.0 );
			}

			public function excluded_ids(): array {
				return array();
			}

			public function hydrate( array $scores ): array {
				return array_keys( $scores );
			}
		};
	}

	private function remote(): SearchBackendInterface {
		return new class() implements SearchBackendInterface {
			public bool $broken = false;
			/** @var array<string, int> */
			public array $calls = array(
				'search' => 0,
				'index'  => 0,
				'delete' => 0,
			);

			public function index( array $doc ): bool {
				++$this->calls['index'];
				return ! $this->broken;
			}

			public function delete( int $post_id ): bool {
				++$this->calls['delete'];
				return ! $this->broken;
			}

			public function bulk_index( array $docs ): bool {
				return ! $this->broken;
			}

			public function begin_rebuild(): bool {
				return ! $this->broken;
			}

			public function end_rebuild(): bool {
				return ! $this->broken;
			}

			public function search( string $query, array $filters ): ?array {
				++$this->calls['search'];
				return $this->broken ? null : array( 'es' => 1.0 );
			}

			public function health(): string {
				return $this->broken ? 'connection refused' : '';
			}

			public function last_error(): string {
				return 'connection refused';
			}
		};
	}
}
