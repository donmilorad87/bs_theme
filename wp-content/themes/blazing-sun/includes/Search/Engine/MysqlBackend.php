<?php
/**
 * Trigram search in MySQL — the default engine, and the one every write
 * goes to whatever engine is chosen, so switching back or falling back
 * always finds fresh data. Works on any shared hosting.
 *
 * Each word is cut into overlapping 3-character pieces (SearchIndexer::
 * generate_trigrams()); a page matches when enough of the query's pieces
 * are found in it, which tolerates typos.
 *
 * Not final: tests replace the database parts.
 *
 * @package BlazingSun\Search\Engine
 */

declare(strict_types=1);

namespace BlazingSun\Search\Engine;

use BlazingSun\Search\SearchIndexer;

// phpcs:disable WordPress.DB.DirectDatabaseQuery -- the theme's own search tables; no WordPress API exists for them and results are cached at the REST layer.
// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table names come from $wpdb->prefix; every value goes through prepare().

class MysqlBackend implements SearchBackendInterface {

	/** @var float Minimum trigram match ratio to include a result (0.0 - 1.0). */
	public const MIN_MATCH_RATIO = 0.15;

	private const MAX_TRIGRAMS = 5000;

	private const INSERT_BATCH = 500;

	private string $last_error = '';

	public function index( array $doc ): bool {
		global $wpdb;
		$post_id = (int) $doc['post_id'];
		$row     = array(
			'title'        => (string) $doc['title'],
			'url'          => (string) $doc['url'],
			'excerpt'      => (string) $doc['excerpt'],
			'content_text' => (string) $doc['content_text'],
			'post_type'    => (string) $doc['post_type'],
			'indexed_at'   => current_time( 'mysql' ),
		);

		$exists = $wpdb->get_var( $wpdb->prepare( "SELECT post_id FROM {$this->table( 'index' )} WHERE post_id = %d", $post_id ) );
		$saved  = $exists
			? $wpdb->update( $this->table( 'index' ), $row, array( 'post_id' => $post_id ), array( '%s', '%s', '%s', '%s', '%s', '%s' ), array( '%d' ) )
			: $wpdb->insert( $this->table( 'index' ), array( 'post_id' => $post_id ) + $row + array( 'excluded' => 0 ), array( '%d', '%s', '%s', '%s', '%s', '%s', '%s', '%d' ) );
		if ( false === $saved ) {
			return $this->fail( (string) $wpdb->last_error );
		}

		$wpdb->delete( $this->table( 'trigrams' ), array( 'post_id' => $post_id ), array( '%d' ) );
		$trigrams = array_slice( SearchIndexer::generate_trigrams( $doc['title'] . ' ' . $doc['content_text'] ), 0, self::MAX_TRIGRAMS );
		foreach ( array_chunk( $trigrams, self::INSERT_BATCH ) as $batch ) {
			$values = array();
			foreach ( $batch as $trigram ) {
				array_push( $values, $trigram, $post_id );
			}
			$sql = "INSERT INTO {$this->table( 'trigrams' )} (trigram, post_id) VALUES " . implode( ', ', array_fill( 0, count( $batch ), '(%s, %d)' ) );
			if ( false === $wpdb->query( $wpdb->prepare( $sql, $values ) ) ) { // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- placeholders only, prepared right here.
				return $this->fail( (string) $wpdb->last_error );
			}
		}
		return true;
	}

	public function delete( int $post_id ): bool {
		global $wpdb;
		$wpdb->delete( $this->table( 'index' ), array( 'post_id' => $post_id ), array( '%d' ) );
		$wpdb->delete( $this->table( 'trigrams' ), array( 'post_id' => $post_id ), array( '%d' ) );
		return true;
	}

	public function bulk_index( array $docs ): bool {
		$ok = true;
		foreach ( $docs as $doc ) {
			$ok = $this->index( $doc ) && $ok;
		}
		return $ok;
	}

	public function begin_rebuild(): bool {
		SearchIndexer::create_tables();
		return true;
	}

	/**
	 * Rows are replaced in place during a rebuild (so search keeps working and
	 * "excluded" flags stay); at the end drop posts that are no longer published.
	 */
	public function end_rebuild(): bool {
		global $wpdb;
		$types = implode( ',', array_fill( 0, count( SearchIndexer::POST_TYPES ), '%s' ) );
		$live  = $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE post_status = 'publish' AND post_type IN ({$types})", SearchIndexer::POST_TYPES ); // phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- placeholders built above.
		$wpdb->query( "DELETE FROM {$this->table( 'trigrams' )} WHERE post_id NOT IN ({$live})" ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- $live was prepared above.
		$wpdb->query( "DELETE FROM {$this->table( 'index' )} WHERE post_id NOT IN ({$live})" ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- $live was prepared above.
		return true;
	}

	/**
	 * Trigram match. Language is not stored in the MySQL index, so the language
	 * filter is ignored here (results are the same as before the engine choice).
	 */
	public function search( string $query, array $filters ): ?array {
		global $wpdb;
		$trigrams = SearchIndexer::generate_trigrams( $query );
		if ( empty( $trigrams ) ) {
			return array();
		}
		$count   = count( $trigrams );
		$types   = array_values( array_map( 'strval', (array) ( $filters['post_types'] ?? array() ) ) );
		$by_type = empty( $types ) ? '' : 'AND i.post_type IN (' . implode( ',', array_fill( 0, count( $types ), '%s' ) ) . ')';

		$in = implode( ',', array_fill( 0, $count, '%s' ) );
		// phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- one array holds every value.
		$sql     = $wpdb->prepare(
			"SELECT t.post_id, COUNT(DISTINCT t.trigram) AS matched_trigrams
			 FROM {$this->table( 'trigrams' )} t
			 INNER JOIN {$this->table( 'index' )} i ON t.post_id = i.post_id AND i.excluded = 0 {$by_type}
			 WHERE t.trigram IN ({$in})
			 GROUP BY t.post_id
			 HAVING matched_trigrams >= %d
			 ORDER BY matched_trigrams DESC
			 LIMIT %d OFFSET %d",
			array_merge( $types, $trigrams, array( max( 1, (int) floor( $count * self::MIN_MATCH_RATIO ) ), (int) ( $filters['limit'] ?? 10 ), (int) ( $filters['offset'] ?? 0 ) ) )
		);
		$matches = $wpdb->get_results( $sql ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- prepared above.
		if ( ! is_array( $matches ) ) {
			$this->fail( (string) $wpdb->last_error );
			return null;
		}

		$scores = array();
		foreach ( $matches as $match ) {
			$scores[ (int) $match->post_id ] = round( (int) $match->matched_trigrams / $count, 3 );
		}
		return $scores;
	}

	/**
	 * Result rows for the REST response, in score order; excluded pages dropped.
	 *
	 * @param array<int, float> $scores post_id => score.
	 * @return list<array<string, mixed>>
	 */
	public function hydrate( array $scores ): array {
		global $wpdb;
		if ( empty( $scores ) ) {
			return array();
		}
		$ids  = array_map( 'intval', array_keys( $scores ) );
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT post_id, title, url, excerpt, post_type FROM {$this->table( 'index' )} WHERE excluded = 0 AND post_id IN (" . implode( ',', array_fill( 0, count( $ids ), '%d' ) ) . ')',
				$ids
			),
			OBJECT_K
		);

		$results = array();
		foreach ( $scores as $post_id => $score ) {
			$row = $rows[ $post_id ] ?? null;
			if ( null === $row ) {
				continue;
			}
			$results[] = array(
				'post_id'   => (int) $post_id,
				'title'     => $row->title,
				'url'       => $row->url,
				'excerpt'   => wp_trim_words( $row->excerpt, 20, '...' ),
				'post_type' => $row->post_type,
				'score'     => $score,
			);
		}
		return $results;
	}

	/**
	 * Pages the admin took out of search (the flag lives only in MySQL).
	 *
	 * @return list<int>
	 */
	public function excluded_ids(): array {
		global $wpdb;
		return array_map( 'intval', (array) $wpdb->get_col( "SELECT post_id FROM {$this->table( 'index' )} WHERE excluded = 1 LIMIT 1000" ) );
	}

	public function health(): string {
		return '';
	}

	public function last_error(): string {
		return $this->last_error;
	}

	private function fail( string $error ): bool {
		$this->last_error = $error;
		return false;
	}

	private function table( string $name ): string {
		global $wpdb;
		return $wpdb->prefix . ( 'index' === $name ? 'bs_search_index' : 'bs_search_trigrams' );
	}
}
