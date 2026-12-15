<?php
/**
 * Finds the Media Library files nothing on the site refers to.
 *
 * @package BlazingSun\MediaCleanup
 */

declare(strict_types=1);

namespace BlazingSun\MediaCleanup\Service;

use RuntimeException;
use wpdb;

/**
 * Reads everything that can mention a media file — post content, post meta,
 * options (theme settings, widgets), user and term meta, the bs_* tables of
 * the theme and its plugins — into a UsageIndex, then lists the attachments
 * the index does not know. Reads only; deletes nothing.
 *
 * If any source cannot be read to the end the scan fails: an incomplete index
 * would list files that are in use.
 */
final class Scanner {

	private const BATCH = 500;

	/**
	 * Upper bound of batches per source (2.5 million rows).
	 */
	private const MAX_BATCHES = 5000;

	/**
	 * Uploads younger than this are never listed: the post they are meant for may not be saved yet.
	 */
	private const MIN_AGE_SECONDS = 86400;

	/**
	 * Post meta that describes the attachment itself and so always names its own files.
	 */
	private const OWN_META = array( '_wp_attached_file', '_wp_attachment_metadata', '_wp_attachment_backup_sizes', '_wp_attachment_image_alt', '_bs_cdn_target' );

	/**
	 * bs_* tables that only repeat post content or hold no media: search index, logs.
	 */
	private const SKIPPED_TABLES = array( 'bs_search_index', 'bs_search_trigrams', 'bs_gdpr_consents', 'bs_abcx_events' );

	/**
	 * Constructor.
	 *
	 * @param wpdb $wpdb WordPress database.
	 */
	public function __construct( private readonly wpdb $wpdb ) {}

	/**
	 * Builds the index of everything in use.
	 *
	 * @throws RuntimeException When a source is too large to read completely.
	 */
	public function build_index(): UsageIndex {
		$index = new UsageIndex( array_merge( array( 'svg', 'webp', 'avif' ), $this->extensions() ) );
		$wpdb  = $this->wpdb;

		$this->each_row(
			$wpdb->posts,
			'ID',
			'post_content AS a, post_excerpt AS b',
			"post_type NOT IN ('attachment','revision')",
			static function ( object $row ) use ( $index ): void {
				$index->add_content( (string) $row->a );
				$index->add_content( (string) $row->b );
			}
		);

		$own_meta = "'" . implode( "','", array_map( 'esc_sql', self::OWN_META ) ) . "'";
		$sources  = array(
			array( $wpdb->postmeta, 'meta_id', 'meta_key AS a, meta_value AS b', "meta_key NOT IN ({$own_meta})" ),
			array( $wpdb->options, 'option_id', 'option_name AS a, option_value AS b', "option_name NOT LIKE '\\_transient\\_%' AND option_name NOT LIKE '\\_site\\_transient\\_%' AND option_name NOT LIKE 'bs\\_media\\_cleanup\\_%'" ),
			array( $wpdb->usermeta, 'umeta_id', 'meta_key AS a, meta_value AS b', '1=1' ),
			array( $wpdb->termmeta, 'meta_id', 'meta_key AS a, meta_value AS b', '1=1' ),
		);
		foreach ( $sources as list( $table, $id_column, $columns, $where ) ) {
			$this->each_row(
				$table,
				$id_column,
				$columns,
				$where,
				static function ( object $row ) use ( $index ): void {
					$index->add_value( (string) $row->a, (string) $row->b );
				}
			);
		}

		$this->read_custom_tables( $index );

		/**
		 * Lets other code mark media as used: call $index->add_id() or $index->add_file().
		 *
		 * @param UsageIndex $index Everything in use so far.
		 */
		do_action( 'bs_media_cleanup_usage_index', $index );

		return $index;
	}

	/**
	 * Attachments the index does not know: ID → bytes on disk (0 when unknown).
	 *
	 * @param UsageIndex   $index Everything in use.
	 * @param list<int>    $keep  Attachments the site owner chose to keep.
	 * @param list<int>    $only  Check these attachments only; empty for all.
	 * @return array{checked:int,unused:array<int,int>}
	 * @throws RuntimeException When there are too many attachments to read completely.
	 */
	public function unused( UsageIndex $index, array $keep, array $only = array() ): array {
		$unused  = array();
		$checked = 0;
		$keep    = array_flip( $keep );
		$only    = array_flip( $only );
		$newest  = gmdate( 'Y-m-d H:i:s', time() - self::MIN_AGE_SECONDS );

		$this->each_row(
			$this->wpdb->posts,
			'ID',
			'post_date_gmt AS a',
			"post_type = 'attachment'",
			function ( object $row ) use ( $index, $keep, $only, $newest, &$unused, &$checked ): void {
				$id = (int) $row->row_id;
				if ( array() !== $only && ! isset( $only[ $id ] ) ) {
					return;
				}
				++$checked;
				if ( isset( $keep[ $id ] ) || (string) $row->a > $newest ) {
					return;
				}
				$files = $this->files( $id );
				// No file name on record: nothing to compare, so it stays.
				if ( array() !== $files['names'] && ! $index->uses( $id, $files['names'] ) ) {
					$unused[ $id ] = $files['bytes'];
				}
			}
		);

		return array(
			'checked' => $checked,
			'unused'  => $unused,
		);
	}

	/**
	 * File names of an attachment (original and every size) and their total size.
	 *
	 * @param int $attachment_id Attachment.
	 * @return array{names:list<string>,bytes:int}
	 */
	private function files( int $attachment_id ): array {
		$main  = (string) get_post_meta( $attachment_id, '_wp_attached_file', true );
		$meta  = wp_get_attachment_metadata( $attachment_id );
		$meta  = is_array( $meta ) ? $meta : array();
		$names = '' === $main ? array() : array( basename( $main ) );
		$bytes = (int) ( $meta['filesize'] ?? 0 );

		if ( isset( $meta['original_image'] ) && is_string( $meta['original_image'] ) ) {
			$names[] = $meta['original_image'];
		}
		foreach ( (array) ( $meta['sizes'] ?? array() ) as $size ) {
			if ( isset( $size['file'] ) && is_string( $size['file'] ) ) {
				$names[] = $size['file'];
				$bytes  += (int) ( $size['filesize'] ?? 0 );
			}
		}
		if ( 0 === $bytes ) {
			$path  = (string) get_attached_file( $attachment_id );
			$bytes = '' !== $path && is_file( $path ) ? (int) filesize( $path ) : 0;
		}

		return array(
			'names' => $names,
			'bytes' => $bytes,
		);
	}

	/**
	 * Extensions WordPress accepts as uploads.
	 *
	 * @return list<string>
	 */
	private function extensions(): array {
		$extensions = array();
		foreach ( array_keys( get_allowed_mime_types() ) as $group ) {
			// Keys look like "jpg|jpeg|jpe".
			foreach ( explode( '|', (string) $group ) as $extension ) {
				$extensions[] = $extension;
			}
		}

		return $extensions;
	}

	/**
	 * Feeds every row of the theme's and the plugins' own tables to the index.
	 *
	 * @param UsageIndex $index Index being built.
	 * @throws RuntimeException When a table is too large to read completely.
	 */
	private function read_custom_tables( UsageIndex $index ): void {
		$wpdb   = $this->wpdb;
		$prefix = $wpdb->prefix . 'bs_';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- lists this site's own bs_* tables; nothing to cache.
		$tables = (array) $wpdb->get_col( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $prefix ) . '%' ) );
		$skip   = array_map( static fn( string $name ): string => $wpdb->prefix . $name, self::SKIPPED_TABLES );

		foreach ( array_diff( $tables, $skip ) as $table ) {
			// Names come from SHOW TABLES; anything unusual is left alone.
			if ( 1 !== preg_match( '/^[A-Za-z0-9_]+$/', (string) $table ) ) {
				continue;
			}
			for ( $batch = 0; ; $batch++ ) {
				if ( $batch >= self::MAX_BATCHES ) {
					throw new RuntimeException( sprintf( 'Table %s is too large to scan.', esc_html( (string) $table ) ) );
				}
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name validated above; a one-off read of every row.
				$rows = (array) $wpdb->get_results( $wpdb->prepare( "SELECT * FROM `{$table}` LIMIT %d OFFSET %d", self::BATCH, $batch * self::BATCH ), ARRAY_N );
				foreach ( $rows as $row ) {
					$index->add_content( implode( ' ', array_map( 'strval', array_filter( $row, 'is_scalar' ) ) ) );
				}
				if ( count( $rows ) < self::BATCH ) {
					break;
				}
			}
		}
	}

	/**
	 * Calls $handle for every row of a table, in batches ordered by its ID column.
	 *
	 * @param string   $table     Table name (from $wpdb).
	 * @param string   $id_column Auto-increment column.
	 * @param string   $columns   Columns to read, aliased.
	 * @param string   $where     Condition without user input.
	 * @param callable $handle    Receives one row; its ID is in ->row_id.
	 * @throws RuntimeException When the table is too large to read completely, or a read fails.
	 */
	private function each_row( string $table, string $id_column, string $columns, string $where, callable $handle ): void {
		$after = 0;
		for ( $batch = 0; ; $batch++ ) {
			if ( $batch >= self::MAX_BATCHES ) {
				throw new RuntimeException( sprintf( 'Table %s is too large to scan.', esc_html( $table ) ) );
			}
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared -- table, columns and condition are fixed strings from this class; a one-off read of every row.
			$rows = $this->wpdb->get_results( $this->wpdb->prepare( "SELECT {$id_column} AS row_id, {$columns} FROM {$table} WHERE {$id_column} > %d AND {$where} ORDER BY {$id_column} ASC LIMIT %d", $after, self::BATCH ) );
			if ( ! is_array( $rows ) || '' !== (string) $this->wpdb->last_error ) {
				throw new RuntimeException( sprintf( 'Table %s could not be read: %s', esc_html( $table ), esc_html( (string) $this->wpdb->last_error ) ) );
			}
			foreach ( $rows as $row ) {
				$handle( $row );
				$after = (int) $row->row_id;
			}
			if ( count( $rows ) < self::BATCH ) {
				return;
			}
		}
	}
}
