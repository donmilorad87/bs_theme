<?php
/**
 * Elasticsearch over plain HTTP (wp_remote_request, no SDK), like Cdn\S3Client.
 *
 * One index per site. Each post is one document with a `language` keyword;
 * title, excerpt and content are indexed twice: once folded (lowercase +
 * ASCII folding, for every language) and once per site language with that
 * language's built-in analyzer (`title.sr` = `serbian`: stemming, and
 * Cyrillic → Latin + č/ć/š/ž/đ folding through serbian_normalization, so
 * "кафа" finds "kafa"). One document per post means a language change never
 * leaves a stale copy behind and a delete is one request.
 *
 * Only search text lives here; titles, URLs and excerpts for the response
 * come from the MySQL index (MysqlBackend::hydrate()), which is always written.
 *
 * @package BlazingSun\Search\Engine
 */

declare(strict_types=1);

namespace BlazingSun\Search\Engine;

use BlazingSun\Search\EngineSettings;

final class ElasticsearchBackend implements SearchBackendInterface {

	/** Short: a dead server must not hold up a search or an editor's save. */
	private const TIMEOUT = 2;

	/** Admin-only rebuild requests: index creation and bulk loads take longer. */
	private const REBUILD_TIMEOUT = 15;

	/** Site language (iso2) → Elasticsearch built-in language analyzer. */
	private const ANALYZERS = array(
		'sr' => 'serbian',
		'en' => 'english',
		'de' => 'german',
		'fr' => 'french',
		'es' => 'spanish',
		'it' => 'italian',
		'nb' => 'norwegian',
		'sv' => 'swedish',
		'ru' => 'russian',
	);

	private const TEXT_FIELDS = array(
		'title'   => 3,
		'excerpt' => 2,
		'content' => 1,
	);

	private string $last_error = '';

	/**
	 * @param EngineSettings $settings  Connection settings.
	 * @param list<string>   $languages iso2 codes of the site's languages.
	 */
	public function __construct( private readonly EngineSettings $settings, private readonly array $languages ) {}

	public function index( array $doc ): bool {
		return null !== $this->request( 'PUT', '/' . $this->index_name() . '/_doc/' . (int) $doc['post_id'], (string) wp_json_encode( $this->document_body( $doc ) ) );
	}

	public function delete( int $post_id ): bool {
		return null !== $this->request( 'DELETE', '/' . $this->index_name() . '/_doc/' . $post_id, null, array( 404 ) );
	}

	public function bulk_index( array $docs ): bool {
		if ( empty( $docs ) ) {
			return true;
		}
		$response = $this->request( 'POST', '/_bulk', $this->bulk_payload( $docs ), array(), 'application/x-ndjson', self::REBUILD_TIMEOUT );
		if ( null !== $response && ! empty( $response['errors'] ) ) {
			$this->last_error = 'some documents were rejected: ' . substr( (string) wp_json_encode( $response['items'] ?? array() ), 0, 300 );
			return false;
		}
		return null !== $response;
	}

	/** Drop and recreate the index with the current languages' analyzers. */
	public function begin_rebuild(): bool {
		$path = '/' . $this->index_name();
		return null !== $this->request( 'DELETE', $path, null, array( 404 ), 'application/json', self::REBUILD_TIMEOUT )
			&& null !== $this->request( 'PUT', $path, (string) wp_json_encode( $this->index_definition() ), array(), 'application/json', self::REBUILD_TIMEOUT );
	}

	public function end_rebuild(): bool {
		return null !== $this->request( 'POST', '/' . $this->index_name() . '/_refresh', null, array(), 'application/json', self::REBUILD_TIMEOUT );
	}

	public function search( string $query, array $filters ): ?array {
		$response = $this->request( 'POST', '/' . $this->index_name() . '/_search', (string) wp_json_encode( $this->search_body( $query, $filters ) ) );
		return null === $response ? null : $this->parse_hits( $response );
	}

	public function health(): string {
		$response = $this->request( 'GET', '/_cluster/health' );
		if ( null === $response ) {
			return $this->last_error;
		}
		$status = (string) ( $response['status'] ?? '' );
		/* translators: %s: Elasticsearch cluster status (red) */
		return in_array( $status, array( 'green', 'yellow' ), true ) ? '' : sprintf( __( 'the Elasticsearch cluster status is "%s"', 'blazing-sun' ), $status );
	}

	public function last_error(): string {
		return $this->last_error;
	}

	/**
	 * Settings and mappings for PUT /<index>.
	 *
	 * @return array<string, mixed>
	 */
	public function index_definition(): array {
		$sub_fields = array();
		foreach ( $this->languages as $iso2 ) {
			if ( isset( self::ANALYZERS[ $iso2 ] ) ) {
				$sub_fields[ $iso2 ] = array(
					'type'     => 'text',
					'analyzer' => self::ANALYZERS[ $iso2 ],
				);
			}
		}
		$properties = array(
			'post_id'   => array( 'type' => 'long' ),
			'post_type' => array( 'type' => 'keyword' ),
			'language'  => array( 'type' => 'keyword' ),
		);
		foreach ( array_keys( self::TEXT_FIELDS ) as $field ) {
			$properties[ $field ] = array(
				'type'     => 'text',
				'analyzer' => 'bs_folded',
				'fields'   => $sub_fields,
			);
		}
		return array(
			'settings' => array(
				'number_of_shards'   => 1,
				/* The index can always be rebuilt from MySQL; replicas would keep a single node "yellow". */
				'number_of_replicas' => 0,
				'analysis'           => array(
					'analyzer' => array(
						'bs_folded' => array(
							'type'      => 'custom',
							'tokenizer' => 'standard',
							'filter'    => array( 'lowercase', 'asciifolding' ),
						),
					),
				),
			),
			'mappings' => array(
				'dynamic'    => false,
				'properties' => $properties,
			),
		);
	}

	/**
	 * @param array<string, mixed> $doc Document from SearchIndexer::build_document().
	 * @return array<string, mixed>
	 */
	public function document_body( array $doc ): array {
		return array(
			'post_id'   => (int) $doc['post_id'],
			'post_type' => (string) $doc['post_type'],
			'language'  => (string) $doc['language'],
			'title'     => (string) $doc['title'],
			'excerpt'   => (string) $doc['excerpt'],
			'content'   => (string) $doc['content_text'],
		);
	}

	/**
	 * NDJSON body for POST /_bulk.
	 *
	 * @param list<array<string, mixed>> $docs Documents.
	 */
	public function bulk_payload( array $docs ): string {
		$lines = '';
		foreach ( $docs as $doc ) {
			$action = array(
				'index' => array(
					'_index' => $this->index_name(),
					'_id'    => (string) (int) $doc['post_id'],
				),
			);
			$lines .= wp_json_encode( $action ) . "\n" . wp_json_encode( $this->document_body( $doc ), JSON_UNESCAPED_UNICODE ) . "\n";
		}
		return $lines;
	}

	/**
	 * Body for POST /<index>/_search: fuzzy (typo-tolerant, like the trigram
	 * search), title boosted over excerpt over content.
	 *
	 * @param string               $query   Search text.
	 * @param array<string, mixed> $filters See SearchBackendInterface::search().
	 * @return array<string, mixed>
	 */
	public function search_body( string $query, array $filters ): array {
		$fields = array();
		foreach ( self::TEXT_FIELDS as $field => $boost ) {
			$suffix   = $boost > 1 ? '^' . $boost : '';
			$fields[] = $field . $suffix;
			foreach ( $this->languages as $iso2 ) {
				if ( isset( self::ANALYZERS[ $iso2 ] ) ) {
					$fields[] = $field . '.' . $iso2 . $suffix;
				}
			}
		}

		$filter   = array();
		$language = (string) ( $filters['language'] ?? '' );
		if ( '' !== $language ) {
			$filter[] = array( 'term' => array( 'language' => $language ) );
		}
		if ( ! empty( $filters['post_types'] ) ) {
			$filter[] = array( 'terms' => array( 'post_type' => array_values( array_map( 'strval', (array) $filters['post_types'] ) ) ) );
		}
		$must_not = array();
		if ( ! empty( $filters['exclude_ids'] ) ) {
			$must_not[] = array( 'ids' => array( 'values' => array_values( array_map( 'strval', (array) $filters['exclude_ids'] ) ) ) );
		}

		return array(
			'size'    => (int) ( $filters['limit'] ?? 10 ),
			'from'    => (int) ( $filters['offset'] ?? 0 ),
			'_source' => false,
			'query'   => array(
				'bool' => array(
					'must'     => array(
						'multi_match' => array(
							'query'     => $query,
							'fields'    => $fields,
							'type'      => 'best_fields',
							'fuzziness' => 'AUTO',
						),
					),
					'filter'   => $filter,
					'must_not' => $must_not,
				),
			),
		);
	}

	/**
	 * post_id => score relative to the best hit (0–1, like the MySQL scores).
	 *
	 * @param mixed $response Decoded _search response.
	 * @return array<int, float>|null Null when the response is not a search result.
	 */
	public function parse_hits( mixed $response ): ?array {
		if ( ! is_array( $response ) || ! isset( $response['hits']['hits'] ) || ! is_array( $response['hits']['hits'] ) ) {
			$this->last_error = 'unexpected search response';
			return null;
		}
		$best   = max( (float) ( $response['hits']['max_score'] ?? 0 ), 0.000001 );
		$scores = array();
		foreach ( $response['hits']['hits'] as $hit ) {
			$scores[ (int) ( $hit['_id'] ?? 0 ) ] = round( (float) ( $hit['_score'] ?? 0 ) / $best, 3 );
		}
		unset( $scores[0] );
		return $scores;
	}

	private function index_name(): string {
		return $this->settings->index_name();
	}

	/**
	 * One HTTP call. Null on a network error or an HTTP status outside 2xx
	 * (and outside $accept); the reason is kept in last_error().
	 *
	 * @param string      $method       HTTP method.
	 * @param string      $path         Path below the server URL.
	 * @param string|null $body         Request body.
	 * @param list<int>   $accept       Extra statuses that count as success (404 on delete).
	 * @param string      $content_type Body type.
	 * @param int         $timeout      Seconds.
	 * @return array<string, mixed>|null Decoded JSON body.
	 */
	private function request( string $method, string $path, ?string $body = null, array $accept = array(), string $content_type = 'application/json', int $timeout = self::TIMEOUT ): ?array {
		$headers = array( 'Content-Type' => $content_type );
		if ( '' !== $this->settings->api_key() ) {
			$headers['Authorization'] = 'ApiKey ' . $this->settings->api_key();
		} elseif ( '' !== $this->settings->username() ) {
			$headers['Authorization'] = 'Basic ' . base64_encode( $this->settings->username() . ':' . $this->settings->password() ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- HTTP Basic authentication header.
		}

		$response = wp_remote_request(
			$this->settings->url() . $path,
			array(
				'method'  => $method,
				'headers' => $headers,
				'body'    => $body,
				'timeout' => $timeout, // phpcs:ignore WordPressVIPMinimum.Performance.RemoteRequestTimeout.timeout_timeout -- only admin rebuild requests use more than 3 s.
			)
		);
		if ( is_wp_error( $response ) ) {
			$this->last_error = $response->get_error_message();
			return null;
		}

		$code    = (int) wp_remote_retrieve_response_code( $response );
		$decoded = json_decode( (string) wp_remote_retrieve_body( $response ), true );
		if ( ( $code < 200 || $code > 299 ) && ! in_array( $code, $accept, true ) ) {
			$reason           = is_array( $decoded ) ? ( $decoded['error']['reason'] ?? $decoded['error']['type'] ?? '' ) : '';
			$this->last_error = 'HTTP ' . $code . ( '' !== $reason ? ': ' . $reason : '' );
			return null;
		}
		return is_array( $decoded ) ? $decoded : array();
	}
}
