<?php
/**
 * Scan results, the keep list and the deleting itself.
 *
 * @package BlazingSun\MediaCleanup
 */

declare(strict_types=1);

namespace BlazingSun\MediaCleanup\Service;

use BlazingSun\Cdn\CdnSettings;
use BlazingSun\Cdn\MediaSync;
use BlazingSun\Cdn\ObjectStorage;
use RuntimeException;

/**
 * Deleting goes through wp_delete_attachment(): WordPress removes the files
 * on this server, and the Blazing Sun theme removes the copies in the CDN
 * bucket on the same hook. With a bucket configured this class then checks
 * that the file is really gone there and removes what is left.
 */
final class CleanupService {

	public const OPTION_SCAN = 'bs_media_cleanup_scan';
	public const OPTION_KEEP = 'bs_media_cleanup_keep';

	public const STORAGE_LOCAL = 'local';
	public const STORAGE_PULL  = 'pull';
	public const STORAGE_PUSH  = 'push';

	/**
	 * Most unused files remembered from one scan.
	 */
	private const MAX_STORED = 2000;

	/**
	 * A delete request stops after this many seconds; the rest stays listed.
	 */
	private const TIME_BUDGET_SECONDS = 20;

	/**
	 * Constructor.
	 *
	 * @param Scanner $scanner Finds unused media.
	 */
	public function __construct( private readonly Scanner $scanner ) {}

	/**
	 * Scans the site and remembers the unused files.
	 *
	 * @throws RuntimeException When the site cannot be read completely.
	 */
	public function scan(): void {
		wp_raise_memory_limit( 'admin' );
		$result = $this->scanner->unused( $this->scanner->build_index(), $this->keep_list() );

		update_option(
			self::OPTION_SCAN,
			array(
				'time'    => time(),
				'checked' => $result['checked'],
				'found'   => count( $result['unused'] ),
				'unused'  => array_slice( $result['unused'], 0, self::MAX_STORED, true ),
			),
			false
		);
	}

	/**
	 * The last scan.
	 *
	 * @return array{time:int,checked:int,found:int,unused:array<int,int>}
	 */
	public function last_scan(): array {
		$scan   = get_option( self::OPTION_SCAN, array() );
		$scan   = is_array( $scan ) ? $scan : array();
		$unused = array();
		foreach ( isset( $scan['unused'] ) && is_array( $scan['unused'] ) ? $scan['unused'] : array() as $id => $bytes ) {
			$unused[ (int) $id ] = (int) $bytes;
		}

		return array(
			'time'    => (int) ( $scan['time'] ?? 0 ),
			'checked' => (int) ( $scan['checked'] ?? 0 ),
			'found'   => (int) ( $scan['found'] ?? 0 ),
			'unused'  => $unused,
		);
	}

	/**
	 * Attachments the site owner chose to keep.
	 *
	 * @return list<int>
	 */
	public function keep_list(): array {
		$keep = get_option( self::OPTION_KEEP, array() );

		return array_values( array_unique( array_filter( array_map( 'absint', is_array( $keep ) ? $keep : array() ) ) ) );
	}

	/**
	 * Moves listed files to the keep list: they are never listed again.
	 *
	 * @param list<int> $ids Attachments.
	 * @return int How many were moved.
	 */
	public function keep( array $ids ): int {
		$scan = $this->last_scan();
		$ids  = array_values( array_intersect( $ids, array_keys( $scan['unused'] ) ) );
		if ( array() === $ids ) {
			return 0;
		}
		update_option( self::OPTION_KEEP, array_values( array_unique( array_merge( $this->keep_list(), $ids ) ) ), false );
		$this->forget( $scan, $ids );

		return count( $ids );
	}

	/**
	 * Empties the keep list.
	 */
	public function reset_keep_list(): void {
		delete_option( self::OPTION_KEEP );
	}

	/**
	 * Deletes listed files for good: Media Library entry, every file on this server and its copies in the CDN bucket.
	 * Each file is checked against the site once more first; what is in use by now is skipped.
	 *
	 * @param list<int> $ids Attachments from the last scan.
	 * @return array{deleted:int,in_use:int,failed:int,cdn_failed:int,left:int}
	 * @throws RuntimeException When the site cannot be read completely for the re-check.
	 */
	public function delete( array $ids ): array {
		$started = time();
		$scan    = $this->last_scan();
		$ids     = array_values( array_intersect( $ids, array_keys( $scan['unused'] ) ) );
		$result  = array(
			'deleted'    => 0,
			'in_use'     => 0,
			'failed'     => 0,
			'cdn_failed' => 0,
			'left'       => 0,
		);
		if ( array() === $ids ) {
			return $result;
		}

		wp_raise_memory_limit( 'admin' );
		// The scan may be old: look at the site as it is now.
		$still_unused = $this->scanner->unused( $this->scanner->build_index(), $this->keep_list(), $ids )['unused'];
		$bucket       = $this->bucket();
		$handled      = array();

		foreach ( $ids as $position => $id ) {
			if ( time() - $started >= self::TIME_BUDGET_SECONDS ) {
				$result['left'] = count( $ids ) - $position;
				break;
			}
			$handled[] = $id;
			if ( ! isset( $still_unused[ $id ] ) ) {
				++$result['in_use'];
				continue;
			}
			$keys = null === $bucket ? array() : $this->bucket_keys( $id );
			if ( ! current_user_can( 'delete_post', $id ) || ! wp_delete_attachment( $id, true ) ) {
				++$result['failed'];
				// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- a file that could not be deleted must leave a trace.
				error_log( 'BS Media Cleanup: attachment ' . $id . ' could not be deleted.' );
				continue;
			}
			++$result['deleted'];
			if ( null !== $bucket && ! $this->gone_from_bucket( $bucket, $keys ) ) {
				++$result['cdn_failed'];
			}
		}

		$this->forget( $scan, $handled );

		return $result;
	}

	/**
	 * Where media lives, as the Blazing Sun theme is set up.
	 *
	 * @return array{mode:string,detail:string}
	 */
	public function storage(): array {
		if ( class_exists( CdnSettings::class ) ) {
			$settings = CdnSettings::load();
			if ( $settings->is_push() ) {
				return array(
					'mode'   => null === $settings->storage() ? self::STORAGE_LOCAL : self::STORAGE_PUSH,
					'detail' => $settings->provider() . ' / ' . ( $settings->fields()['bucket'] ?? '' ),
				);
			}
			if ( CdnSettings::PULL === $settings->provider() ) {
				return array(
					'mode'   => self::STORAGE_PULL,
					'detail' => $settings->fields()['url'] ?? '',
				);
			}
		}

		return array(
			'mode'   => self::STORAGE_LOCAL,
			'detail' => '',
		);
	}

	/**
	 * The CDN bucket media is copied to, when one is set up in the theme.
	 */
	private function bucket(): ?ObjectStorage {
		return class_exists( CdnSettings::class ) ? CdnSettings::load()->storage() : null;
	}

	/**
	 * Bucket keys of an attachment's files; read before deleting, while the files are still known.
	 *
	 * @param int $attachment_id Attachment.
	 * @return list<string> The original first.
	 */
	private function bucket_keys( int $attachment_id ): array {
		$settings = CdnSettings::load();

		return array_map( static fn( string $relative ): string => $settings->key_for( $relative ), array_keys( MediaSync::files( $attachment_id ) ) );
	}

	/**
	 * Checks that the original is gone from the bucket; if not, removes every file itself and checks again.
	 *
	 * @param ObjectStorage $bucket CDN bucket.
	 * @param list<string>  $keys   Keys of the deleted attachment, the original first.
	 */
	private function gone_from_bucket( ObjectStorage $bucket, array $keys ): bool {
		if ( array() === $keys || null === $bucket->head( $keys[0] ) ) {
			return true;
		}
		foreach ( $keys as $key ) {
			$bucket->delete( $key );
		}
		if ( null === $bucket->head( $keys[0] ) ) {
			return true;
		}
		// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- a copy left in the bucket must leave a trace.
		error_log( 'BS Media Cleanup: ' . $keys[0] . ' is still in the CDN bucket: ' . $bucket->last_error() );

		return false;
	}

	/**
	 * Takes handled files off the stored list.
	 *
	 * @param array{time:int,checked:int,found:int,unused:array<int,int>} $scan Last scan.
	 * @param list<int>                                                   $ids  Attachments no longer listed.
	 */
	private function forget( array $scan, array $ids ): void {
		$scan['unused'] = array_diff_key( $scan['unused'], array_flip( $ids ) );
		$scan['found']  = max( 0, $scan['found'] - count( $ids ) );
		update_option( self::OPTION_SCAN, $scan, false );
	}
}
