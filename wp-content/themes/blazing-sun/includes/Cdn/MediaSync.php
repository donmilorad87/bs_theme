<?php
/**
 * Copies media library files to the active bucket.
 *
 * Every attachment that is fully in the bucket carries the bucket's
 * fingerprint in post meta; URLs are only switched for those, so a
 * half-finished copy never shows a broken image.
 *
 * @package BlazingSun
 */

declare(strict_types=1);

namespace BlazingSun\Cdn;

final class MediaSync {

	public const META_KEY = '_bs_cdn_target';

	public function __construct(
		private readonly ObjectStorage $storage,
		private readonly CdnSettings $settings,
	) {}

	/**
	 * Upload what is missing or different for one attachment.
	 *
	 * @return array{uploaded: int, skipped: int, failed: int, error: string}
	 */
	public function sync_attachment( int $attachment_id ): array {
		$result = array(
			'uploaded' => 0,
			'skipped'  => 0,
			'failed'   => 0,
			'error'    => '',
		);
		foreach ( self::files( $attachment_id ) as $relative => $path ) {
			$key = $this->settings->key_for( $relative );
			if ( $this->is_same( $key, $path ) ) {
				++$result['skipped'];
				continue;
			}
			$mime = wp_check_filetype( $path )['type'];
			if ( $this->storage->put( $key, $path, is_string( $mime ) && '' !== $mime ? $mime : 'application/octet-stream' ) ) {
				++$result['uploaded'];
				continue;
			}
			++$result['failed'];
			$result['error'] = $this->storage->last_error();
			// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- a failed upload must leave a trace.
			error_log( '[bs-cdn] Upload failed for attachment ' . $attachment_id . ': ' . $result['error'] );
		}
		if ( 0 === $result['failed'] ) {
			update_post_meta( $attachment_id, self::META_KEY, $this->settings->target() );
		}
		return $result;
	}

	public function delete_attachment( int $attachment_id ): void {
		foreach ( array_keys( self::files( $attachment_id ) ) as $relative ) {
			$this->storage->delete( $this->settings->key_for( $relative ) );
		}
	}

	/**
	 * Already in the bucket with the same content? Size first (free), then
	 * the MD5 the bucket reports as ETag for simple uploads.
	 */
	private function is_same( string $key, string $in_file_path ): bool {
		$remote = $this->storage->head( $key );
		if ( null === $remote || (int) filesize( $in_file_path ) !== $remote['size'] ) {
			return false;
		}
		/* Not a plain MD5 (multipart or encrypted upload): the size match is all we can know. */
		if ( 1 !== preg_match( '/^[a-f0-9]{32}$/', $remote['etag'] ) ) {
			return true;
		}
		return md5_file( $in_file_path ) === $remote['etag'];
	}

	/**
	 * Every file of an attachment: the original, the pre-scaling original and all sizes.
	 *
	 * @return array<string, string> Path relative to uploads => absolute path (existing files only).
	 */
	public static function files( int $attachment_id ): array {
		$main    = (string) get_attached_file( $attachment_id );
		$base    = trailingslashit( (string) wp_upload_dir()['basedir'] );
		$meta    = wp_get_attachment_metadata( $attachment_id );
		$meta    = is_array( $meta ) ? $meta : array();
		$dir     = trailingslashit( dirname( $main ) );
		$paths   = array( $main );
		$paths[] = isset( $meta['original_image'] ) ? $dir . $meta['original_image'] : '';
		foreach ( (array) ( $meta['sizes'] ?? array() ) as $size ) {
			$paths[] = isset( $size['file'] ) ? $dir . $size['file'] : '';
		}
		$files = array();
		foreach ( array_unique( $paths ) as $path ) {
			if ( '' !== $path && str_starts_with( $path, $base ) && is_file( $path ) ) {
				$files[ substr( $path, strlen( $base ) ) ] = $path;
			}
		}
		return $files;
	}

	public static function is_synced( int $attachment_id, string $target ): bool {
		return '' !== $target && get_post_meta( $attachment_id, self::META_KEY, true ) === $target;
	}

	/**
	 * Attachments not yet in the active bucket, oldest first.
	 *
	 * @return array{ids: int[], remaining: int}
	 */
	public static function pending( string $target, int $after_id, int $limit ): array {
		global $wpdb;
		/* Direct SQL: "ID greater than" + "meta missing or different" in one indexed query. */
		$where = $wpdb->prepare(
			"FROM {$wpdb->posts} p LEFT JOIN {$wpdb->postmeta} m ON m.post_id = p.ID AND m.meta_key = %s
			 WHERE p.post_type = 'attachment' AND p.ID > %d AND ( m.meta_value IS NULL OR m.meta_value <> %s )",
			self::META_KEY,
			$after_id,
			$target
		);
		// phpcs:disable WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery -- $where is prepared above; result changes on every batch so caching it would be wrong.
		$ids       = $wpdb->get_col( "SELECT p.ID {$where} ORDER BY p.ID ASC LIMIT " . max( 1, $limit ) );
		$remaining = (int) $wpdb->get_var( "SELECT COUNT(*) {$where}" );
		// phpcs:enable
		return array(
			'ids'       => array_map( 'intval', (array) $ids ),
			'remaining' => $remaining,
		);
	}
}
