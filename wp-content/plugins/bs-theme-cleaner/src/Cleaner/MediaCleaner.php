<?php
/**
 * Removes media items associated with the Blazing Sun theme.
 *
 * Two discovery sources are merged + deduped before deletion:
 *  1. Explicit marker meta `_bs_theme_imported_media = 1` on attachments.
 *  2. IDs referenced by the theme's custom tables (`bs_images.record_key`
 *     and `bs_media_refs.attachment_id`).
 *
 * @package BlazingSun\Cleaner
 */

declare(strict_types=1);

namespace BlazingSun\Cleaner\Cleaner;

use BlazingSun\Cleaner\TablePrefix;
use wpdb;

final class MediaCleaner {

	public function __construct(
		private readonly wpdb $wpdb,
		private readonly TablePrefix $prefix,
	) {}

	public function run(): int {
		$ids = array_values(
			array_unique(
				array_merge(
					$this->ids_from_marker_meta(),
					$this->ids_from_custom_tables(),
				)
			)
		);

		$removed = 0;
		foreach ( $ids as $attachment_id ) {
			if ( $attachment_id <= 0 ) {
				continue;
			}
			if ( wp_delete_attachment( $attachment_id, true ) ) {
				++$removed;
			}
		}
		return $removed;
	}

	/**
	 * @return list<int>
	 */
	private function ids_from_marker_meta(): array {
		$sql = $this->wpdb->prepare(
			'SELECT pm.post_id FROM %i pm INNER JOIN %i p ON p.ID = pm.post_id WHERE pm.meta_key = %s AND pm.meta_value = %s AND p.post_type = %s',
			$this->wpdb->postmeta,
			$this->wpdb->posts,
			'_bs_theme_imported_media',
			'1',
			'attachment'
		);
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- Admin-only one-shot cleanup; SQL is prepared via $this->wpdb->prepare() above (sniff cannot follow DI chain).
		$rows = $this->wpdb->get_col( $sql );
		return $this->normalize_ids( is_array( $rows ) ? $rows : array() );
	}

	/**
	 * @return list<int>
	 */
	private function ids_from_custom_tables(): array {
		$ids          = array();
		$images_table = $this->prefix->value() . 'images';
		$media_table  = $this->prefix->value() . 'media_refs';

		if ( $this->prefix->table_exists( $images_table ) ) {
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Admin-only; table name comes from $wpdb->prefix; column is hard-coded.
			$rows = $this->wpdb->get_col( "SELECT record_key FROM {$images_table} WHERE record_key REGEXP '^[0-9]+$'" );
			$ids  = array_merge( $ids, $this->normalize_ids( is_array( $rows ) ? $rows : array() ) );
		}

		if ( $this->prefix->table_exists( $media_table ) ) {
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- See above.
			$rows = $this->wpdb->get_col( "SELECT DISTINCT attachment_id FROM {$media_table}" );
			$ids  = array_merge( $ids, $this->normalize_ids( is_array( $rows ) ? $rows : array() ) );
		}

		return $ids;
	}

	/**
	 * @param array<int|string, mixed> $rows
	 * @return list<int>
	 */
	private function normalize_ids( array $rows ): array {
		$out = array();
		foreach ( $rows as $value ) {
			$id = absint( $value );
			if ( $id > 0 ) {
				$out[ $id ] = true;
			}
		}
		return array_keys( $out );
	}
}
