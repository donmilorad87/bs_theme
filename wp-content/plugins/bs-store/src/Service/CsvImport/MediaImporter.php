<?php
/**
 * Downloads an image named in a CSV file into the media library.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Service\CsvImport;

/**
 * Only http / https addresses, with a short timeout; WordPress checks the file type when it adds the file.
 */
final class MediaImporter {

	private const TIMEOUT = 15;

	/**
	 * Adds the image at an address to the media library.
	 *
	 * @param string $url   Address.
	 * @param string $title Title of the media-library item (alternative text too).
	 * @return int|string Attachment id, or the reason it failed.
	 */
	public function import( string $url, string $title ): int|string {
		$url = esc_url_raw( trim( $url ), array( 'http', 'https' ) );
		if ( '' === $url ) {
			return __( 'Only http:// and https:// image addresses can be imported.', 'bs-store' );
		}
		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/media.php';
		require_once ABSPATH . 'wp-admin/includes/image.php';

		$file = download_url( $url, self::TIMEOUT );
		if ( is_wp_error( $file ) ) {
			return self::failed( $url, $file->get_error_message() );
		}
		$name = (string) wp_parse_url( $url, PHP_URL_PATH );
		$id   = media_handle_sideload(
			array(
				'name'     => '' !== basename( $name ) ? sanitize_file_name( basename( $name ) ) : 'image.jpg',
				'tmp_name' => $file,
			),
			0,
			$title
		);
		if ( is_wp_error( $id ) ) {
			wp_delete_file( $file );
			return self::failed( $url, $id->get_error_message() );
		}
		if ( ! wp_attachment_is_image( $id ) ) {
			wp_delete_attachment( $id, true );
			return self::failed( $url, __( 'The file is not an image.', 'bs-store' ) );
		}
		update_post_meta( $id, '_wp_attachment_image_alt', $title );

		return (int) $id;
	}

	/**
	 * Message for a failed download.
	 *
	 * @param string $url    Address.
	 * @param string $reason Why.
	 */
	private static function failed( string $url, string $reason ): string {
		/* translators: 1: image address, 2: reason. */
		return sprintf( __( 'Image %1$s could not be imported: %2$s', 'bs-store' ), $url, $reason );
	}
}
