<?php
/**
 * A place the search index lives: MySQL (always) or Elasticsearch (optional).
 *
 * A document is what SearchIndexer::build_document() returns:
 * post_id, title, url, excerpt, content_text, post_type, language.
 *
 * @package BlazingSun\Search\Engine
 */

declare(strict_types=1);

namespace BlazingSun\Search\Engine;

interface SearchBackendInterface {

	/**
	 * Add or replace one document.
	 *
	 * @param array<string, mixed> $doc Document.
	 */
	public function index( array $doc ): bool;

	public function delete( int $post_id ): bool;

	/**
	 * Add or replace many documents in one go (index rebuild).
	 *
	 * @param list<array<string, mixed>> $docs Documents.
	 */
	public function bulk_index( array $docs ): bool;

	/** Called before the first chunk of a full rebuild. */
	public function begin_rebuild(): bool;

	/** Called after the last chunk of a full rebuild. */
	public function end_rebuild(): bool;

	/**
	 * Matching post ids, best first.
	 *
	 * @param string               $query   Search text.
	 * @param array<string, mixed> $filters limit, offset, language (iso2 or ''), post_types (list), exclude_ids (list).
	 * @return array<int, float>|null post_id => score between 0 and 1; null when the engine failed.
	 */
	public function search( string $query, array $filters ): ?array;

	/** '' when the engine is usable, else what is wrong. */
	public function health(): string;

	/** What went wrong in the last failed call. */
	public function last_error(): string;
}
