<?php
/**
 * Orchestrates the four cleaner phases and returns a typed result.
 *
 * Order matters:
 *   1. Media first  — wp_delete_attachment() needs the postmeta intact.
 *   2. Tables next  — once media is gone the BS-tables are safe to drop.
 *   3. Options last — many options reference table names, so we tear
 *      them down only after the schema is gone.
 *   4. Contact CPT  — independent; ordered last for symmetry.
 *
 * @package BlazingSun\Cleaner
 */

declare(strict_types=1);

namespace BlazingSun\Cleaner;

use BlazingSun\Cleaner\Cleaner\ContactDataCleaner;
use BlazingSun\Cleaner\Cleaner\MediaCleaner;
use BlazingSun\Cleaner\Cleaner\OptionsCleaner;
use BlazingSun\Cleaner\Cleaner\TableCleaner;

final class CleanupCoordinator {

	public function __construct(
		private readonly MediaCleaner $media,
		private readonly TableCleaner $tables,
		private readonly OptionsCleaner $options,
		private readonly ContactDataCleaner $contact,
	) {}

	public function run(): CleanupResult {
		$removed_media   = $this->media->run();
		$dropped_tables  = $this->tables->run();
		$removed_options = $this->options->run();
		$removed_posts   = $this->contact->run();

		return new CleanupResult(
			removed_media: $removed_media,
			dropped_tables: $dropped_tables,
			removed_options: $removed_options,
			removed_posts: $removed_posts,
		);
	}
}
