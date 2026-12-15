<?php
/**
 * Copies an image or download file of the source shop into the media library.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Service\Migration;

/**
 * The file comes from the shop's address (http/https only, through WordPress' safe download with a short timeout —
 * the same rules as the CSV import's images) or, for a shop on this server, from its folder (only files inside
 * that folder). WordPress checks the file type when it adds the file; an image step refuses anything but an image.
 */
final class MediaFetcher {

	private const TIMEOUT = 15;

	/** Largest file copied, in bytes. */
	private const MAX_BYTES = 64 * MB_IN_BYTES;

	/**
	 * Constructor.
	 *
	 * @param string $base_url Address of the source shop, with a trailing slash ('' when not given).
	 * @param string $folder   Folder of the source shop on this server, with a trailing slash ('' when not given).
	 */
	public function __construct(
		private readonly string $base_url,
		private readonly string $folder
	) {}

	/**
	 * True when files can be fetched at all.
	 */
	public function enabled(): bool {
		return '' !== $this->base_url || '' !== $this->folder;
	}

	/**
	 * Adds a file to the media library.
	 *
	 * @param string $path       Path inside the shop folder (img/p/1/2/12.jpg).
	 * @param string $title      Title (and alternative text of an image).
	 * @param bool   $image_only Refuse anything that is not an image.
	 * @param string $name       File name to give it ('' = the name in the path).
	 * @return int|string Attachment id, or why it failed.
	 */
	public function fetch( string $path, string $title, bool $image_only, string $name = '' ): int|string {
		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/media.php';
		require_once ABSPATH . 'wp-admin/includes/image.php';
		$tmp = '' !== $this->folder ? $this->copy_local( $path ) : $this->download( $path );
		if ( ! is_file( $tmp ) ) {
			return $tmp;
		}
		$id = media_handle_sideload(
			array(
				'name'     => sanitize_file_name( '' !== $name ? $name : basename( $path ) ),
				'tmp_name' => $tmp,
			),
			0,
			$title
		);
		if ( is_wp_error( $id ) ) {
			wp_delete_file( $tmp );
			/* translators: 1: file path, 2: reason. */
			return sprintf( __( 'File %1$s could not be added to the media library: %2$s', 'bs-store' ), $path, $id->get_error_message() );
		}
		if ( $image_only && ! wp_attachment_is_image( $id ) ) {
			wp_delete_attachment( $id, true );
			/* translators: %s: file path. */
			return sprintf( __( 'File %s is not an image.', 'bs-store' ), $path );
		}
		if ( wp_attachment_is_image( $id ) ) {
			update_post_meta( $id, '_wp_attachment_image_alt', $title );
		}

		return (int) $id;
	}

	/**
	 * Downloads a file of the shop into a temporary file.
	 *
	 * @param string $path Path inside the shop.
	 * @return string Temporary file, or why it failed.
	 */
	private function download( string $path ): string {
		$url = esc_url_raw( $this->base_url . $path, array( 'http', 'https' ) );
		if ( '' === $url ) {
			return __( 'Only http:// and https:// shop addresses can be used.', 'bs-store' );
		}
		$file = download_url( $url, self::TIMEOUT );

		/* translators: 1: address, 2: reason. */
		return is_wp_error( $file ) ? sprintf( __( 'File %1$s could not be downloaded: %2$s', 'bs-store' ), $url, $file->get_error_message() ) : $file;
	}

	/**
	 * Copies a file of the shop folder into a temporary file.
	 *
	 * @param string $path Path inside the shop folder.
	 * @return string Temporary file, or why it failed.
	 */
	private function copy_local( string $path ): string {
		$real = realpath( $this->folder . $path );
		if ( false === $real || ! str_starts_with( $real, (string) realpath( $this->folder ) . '/' ) || ! is_file( $real ) || ! is_readable( $real ) ) {
			/* translators: %s: file path. */
			return sprintf( __( 'File %s is not in the shop folder.', 'bs-store' ), $path );
		}
		if ( filesize( $real ) > self::MAX_BYTES ) {
			/* translators: %s: file path. */
			return sprintf( __( 'File %s is too large.', 'bs-store' ), $path );
		}
		$tmp = wp_tempnam( basename( $real ) );
		if ( ! copy( $real, $tmp ) ) {
			// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- a failed copy must leave a trace.
			error_log( '[bs-store] Shop import: copying ' . $real . ' failed.' );
			/* translators: %s: file path. */
			return sprintf( __( 'File %s could not be copied.', 'bs-store' ), $path );
		}

		return $tmp;
	}
}
