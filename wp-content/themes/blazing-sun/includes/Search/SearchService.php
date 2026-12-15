<?php
/**
 * Search entry point: picks the engine, falls back, keeps both indexes fresh.
 *
 *  - Reads: Elasticsearch when it is chosen and answering, else MySQL. After
 *    an Elasticsearch failure it is skipped for DOWN_SECONDS (no request
 *    waits on a dead server) and the failure is logged at most once per
 *    LOG_EVERY seconds.
 *  - Writes: MySQL always (so switching back or falling back is instant),
 *    Elasticsearch too when chosen; a failed Elasticsearch write is queued
 *    and retried by WP-cron, never blocking the editor's save.
 *  - Rebuild: in chunks with a stored cursor, so it survives time limits and
 *    can be resumed; searches use MySQL until it is finished.
 *
 * @package BlazingSun\Search
 */

declare(strict_types=1);

namespace BlazingSun\Search;

use BlazingSun\Search\Engine\ElasticsearchBackend;
use BlazingSun\Search\Engine\MysqlBackend;
use BlazingSun\Search\Engine\SearchBackendInterface;

final class SearchService {

	public const STATE_OPTION = 'bs_search_es_state';

	public const QUEUE_OPTION = 'bs_search_es_queue';

	public const REBUILD_OPTION = 'bs_search_rebuild';

	public const RETRY_HOOK = 'bs_search_es_retry';

	public const DOWN_SECONDS = 60;

	public const LOG_EVERY = 300;

	public const MIN_QUERY_LENGTH = 2;

	/** Longer input is cut: each extra character adds a trigram to the SQL IN() list. */
	public const MAX_QUERY_LENGTH = 100;

	public const MAX_RESULTS = 20;

	private const QUEUE_MAX = 5000;

	private const RETRY_BATCH = 100;

	private const REBUILD_BATCH = 25;

	/** A rebuild cursor older than this was abandoned; searches go back to Elasticsearch. */
	private const REBUILD_STALE = 900;

	public function __construct( private readonly MysqlBackend $mysql, private readonly ?SearchBackendInterface $remote ) {}

	/** The service for the saved settings. */
	public static function create(): self {
		$settings = EngineSettings::load();
		$remote   = null;
		if ( $settings->is_elasticsearch() ) {
			$languages = function_exists( 'bs_get_language_manager' ) ? array_column( bs_get_language_manager()->get_enabled(), 'iso2' ) : array();
			$remote    = new ElasticsearchBackend( $settings, array_values( array_map( 'strval', $languages ) ) );
		}
		return new self( new MysqlBackend(), $remote );
	}

	public function remote(): ?SearchBackendInterface {
		return $this->remote;
	}

	/**
	 * Results for the REST endpoint: post_id, title, url, excerpt, post_type, score.
	 *
	 * @return list<array<string, mixed>>
	 */
	public function search( string $query, int $limit ): array {
		$query = mb_substr( trim( $query ), 0, self::MAX_QUERY_LENGTH );
		if ( mb_strlen( $query ) < self::MIN_QUERY_LENGTH ) {
			return array();
		}
		$filters = array(
			'limit'  => min( max( 1, $limit ), self::MAX_RESULTS ),
			'offset' => 0,
		);

		$scores = null;
		if ( $this->use_remote() && ! $this->rebuilding() ) {
			$scores = $this->remote->search( $query, $filters + array( 'exclude_ids' => $this->mysql->excluded_ids() ) );
			if ( null === $scores ) {
				$this->remote_failed( 'search' );
			}
		}
		$scores ??= $this->mysql->search( $query, $filters ) ?? array();
		return $this->mysql->hydrate( $scores );
	}

	/** save_post: put the post in (or take it out of) both indexes. */
	public function index_post( int $post_id ): void {
		$doc = SearchIndexer::build_document( $post_id );
		if ( null === $doc ) {
			$this->remove_post( $post_id );
			return;
		}
		if ( ! $this->mysql->index( $doc ) ) {
			error_log( '[bs-search] post ' . $post_id . ' not saved in the MySQL index: ' . $this->mysql->last_error() ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- a stale index must be traceable.
		}
		$this->write_remote( $post_id, 'index', $doc );
	}

	public function remove_post( int $post_id ): void {
		$this->mysql->delete( $post_id );
		$this->write_remote( $post_id, 'delete', null );
	}

	/** WP-cron: replay queued Elasticsearch writes. */
	public function retry_queue(): void {
		$queue = (array) get_option( self::QUEUE_OPTION, array() );
		if ( null === $this->remote ) {
			update_option( self::QUEUE_OPTION, array(), false );
			return;
		}
		if ( ! $this->use_remote() ) {
			self::schedule_retry();
			return;
		}
		foreach ( array_slice( $queue, 0, self::RETRY_BATCH, true ) as $post_id => $operation ) {
			$doc = 'index' === $operation ? SearchIndexer::build_document( (int) $post_id ) : null;
			$ok  = null === $doc ? $this->remote->delete( (int) $post_id ) : $this->remote->index( $doc );
			if ( ! $ok ) {
				$this->remote_failed( 'retry' );
				break;
			}
			unset( $queue[ $post_id ] );
		}
		update_option( self::QUEUE_OPTION, $queue, false );
		if ( ! empty( $queue ) ) {
			self::schedule_retry();
		}
	}

	/**
	 * One chunk of a full rebuild. $after_id < 0 starts a new rebuild, or
	 * resumes an unfinished one.
	 *
	 * @return array{indexed: int, after_id: int, left: int, error: string}
	 */
	public function rebuild_step( int $after_id ): array {
		$cursor = (array) get_option( self::REBUILD_OPTION, array() );
		if ( $after_id < 0 && isset( $cursor['after_id'] ) ) {
			$after_id = (int) $cursor['after_id'];
		} elseif ( $after_id < 0 ) {
			$after_id = 0;
			$this->mysql->begin_rebuild();
			if ( null !== $this->remote && ! $this->remote->begin_rebuild() ) {
				return $this->rebuild_result( 0, 0, 0, $this->remote->last_error() );
			}
		}

		$ids  = $this->ids_after( $after_id, self::REBUILD_BATCH );
		$docs = array();
		foreach ( $ids as $id ) {
			$doc = SearchIndexer::build_document( $id );
			if ( null !== $doc ) {
				$docs[] = $doc;
			}
		}
		$this->mysql->bulk_index( $docs );
		if ( null !== $this->remote && ! $this->remote->bulk_index( $docs ) ) {
			update_option(
				self::REBUILD_OPTION,
				array(
					'after_id' => $after_id,
					'updated'  => time(),
				),
				false
			);
			return $this->rebuild_result( 0, $after_id, $this->count_after( $after_id ), $this->remote->last_error() );
		}

		$after_id = empty( $ids ) ? $after_id : (int) end( $ids );
		$left     = $this->count_after( $after_id );
		if ( 0 === $left ) {
			$this->mysql->end_rebuild();
			$this->remote?->end_rebuild();
			delete_option( self::REBUILD_OPTION );
			update_option( self::QUEUE_OPTION, array(), false );
		} else {
			update_option(
				self::REBUILD_OPTION,
				array(
					'after_id' => $after_id,
					'updated'  => time(),
				),
				false
			);
		}
		return $this->rebuild_result( count( $docs ), $after_id, $left, '' );
	}

	public static function es_available( array $state, int $now ): bool {
		return $now >= (int) ( $state['down_until'] ?? 0 );
	}

	public static function should_log( array $state, int $now ): bool {
		return $now - (int) ( $state['logged_at'] ?? 0 ) >= self::LOG_EVERY;
	}

	private function use_remote(): bool {
		return null !== $this->remote && self::es_available( (array) get_option( self::STATE_OPTION, array() ), time() );
	}

	private function rebuilding(): bool {
		$cursor = (array) get_option( self::REBUILD_OPTION, array() );
		return isset( $cursor['updated'] ) && time() - (int) $cursor['updated'] < self::REBUILD_STALE;
	}

	/**
	 * @param array<string, mixed>|null $doc Document for 'index'.
	 */
	private function write_remote( int $post_id, string $operation, ?array $doc ): void {
		if ( null === $this->remote ) {
			return;
		}
		if ( $this->use_remote() ) {
			$ok = null === $doc ? $this->remote->delete( $post_id ) : $this->remote->index( $doc );
			if ( $ok ) {
				return;
			}
			$this->remote_failed( $operation );
		}
		$queue = (array) get_option( self::QUEUE_OPTION, array() );
		if ( count( $queue ) < self::QUEUE_MAX ) {
			$queue[ $post_id ] = $operation;
			update_option( self::QUEUE_OPTION, $queue, false );
		}
		self::schedule_retry();
	}

	/** Skip Elasticsearch for a while; log at most once per LOG_EVERY. */
	private function remote_failed( string $operation ): void {
		$now                 = time();
		$state               = (array) get_option( self::STATE_OPTION, array() );
		$state['down_until'] = $now + self::DOWN_SECONDS;
		if ( self::should_log( $state, $now ) ) {
			$state['logged_at'] = $now;
			error_log( '[bs-search] Elasticsearch ' . $operation . ' failed, using MySQL for ' . self::DOWN_SECONDS . ' s: ' . $this->remote?->last_error() ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- throttled; the site owner must see why search fell back.
		}
		update_option( self::STATE_OPTION, $state, false );
	}

	private static function schedule_retry(): void {
		if ( false === wp_next_scheduled( self::RETRY_HOOK ) ) {
			wp_schedule_single_event( time() + self::DOWN_SECONDS, self::RETRY_HOOK );
		}
	}

	/**
	 * Published page/post ids after a cursor, in id order.
	 *
	 * @return list<int>
	 */
	private function ids_after( int $after_id, int $limit ): array {
		global $wpdb;
		$types = implode( ',', array_fill( 0, count( SearchIndexer::POST_TYPES ), '%s' ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- one array holds all values; keyset paging over posts (get_posts() has no "ID greater than"); placeholders built above.
		$ids = $wpdb->get_col( $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE ID > %d AND post_status = 'publish' AND post_type IN ({$types}) ORDER BY ID ASC LIMIT %d", array_merge( array( $after_id ), SearchIndexer::POST_TYPES, array( $limit ) ) ) );
		return array_map( 'intval', (array) $ids );
	}

	/** How many published pages/posts come after a cursor (rebuild progress). */
	private function count_after( int $after_id ): int {
		global $wpdb;
		$types = implode( ',', array_fill( 0, count( SearchIndexer::POST_TYPES ), '%s' ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- see ids_after().
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->posts} WHERE ID > %d AND post_status = 'publish' AND post_type IN ({$types})", array_merge( array( $after_id ), SearchIndexer::POST_TYPES ) ) );
	}

	/**
	 * @return array{indexed: int, after_id: int, left: int, error: string}
	 */
	private function rebuild_result( int $indexed, int $after_id, int $left, string $error ): array {
		return array(
			'indexed'  => $indexed,
			'after_id' => $after_id,
			'left'     => $left,
			'error'    => $error,
		);
	}
}
