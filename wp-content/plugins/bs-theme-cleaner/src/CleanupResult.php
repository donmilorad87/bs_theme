<?php
/**
 * Immutable result object returned from a cleanup run.
 *
 * @package BlazingSun\Cleaner
 */

declare(strict_types=1);

namespace BlazingSun\Cleaner;

final class CleanupResult {

	public function __construct(
		public readonly int $removed_media,
		public readonly int $dropped_tables,
		public readonly int $removed_options,
		public readonly int $removed_posts,
	) {}

	/**
	 * @return array{removed_media:int, dropped_tables:int, removed_options:int, removed_posts:int}
	 */
	public function to_array(): array {
		return array(
			'removed_media'   => $this->removed_media,
			'dropped_tables'  => $this->dropped_tables,
			'removed_options' => $this->removed_options,
			'removed_posts'   => $this->removed_posts,
		);
	}
}
