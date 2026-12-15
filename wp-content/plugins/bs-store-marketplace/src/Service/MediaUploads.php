<?php
/**
 * Images sellers upload (product images, shop logo and banner), with the same checks as the store's personalisation
 * uploads: type from the real content, a size limit, a random file name, private until attached.
 *
 * @package BlazingSun\StoreMarketplace
 */

declare(strict_types=1);

namespace BlazingSun\StoreMarketplace\Service;

use BlazingSun\Store\Service\CustomizationService;

/**
 * Wraps CustomizationService::store_image(); an image becomes a normal media-library image once it is in use.
 */
final class MediaUploads {

	/**
	 * Constructor.
	 *
	 * @param CustomizationService $store     The store's upload handling.
	 * @param int                  $max_bytes Largest file.
	 */
	public function __construct(
		private readonly CustomizationService $store,
		private readonly int $max_bytes
	) {}

	/**
	 * Uploads of one form field ($_FILES entry, single or multiple) as a list of single files.
	 *
	 * @param mixed $field $_FILES[ name ] or a REST file parameter.
	 * @return array<int,array<string,mixed>>
	 */
	public static function files( $field ): array {
		if ( ! is_array( $field ) || ! isset( $field['name'] ) ) {
			return array();
		}
		if ( ! is_array( $field['name'] ) ) {
			return UPLOAD_ERR_NO_FILE === (int) ( $field['error'] ?? UPLOAD_ERR_NO_FILE ) ? array() : array( $field );
		}
		$out = array();
		foreach ( array_keys( $field['name'] ) as $i ) {
			if ( UPLOAD_ERR_NO_FILE === (int) ( $field['error'][ $i ] ?? UPLOAD_ERR_NO_FILE ) ) {
				continue;
			}
			$out[] = array(
				'name'     => (string) $field['name'][ $i ],
				'type'     => (string) ( $field['type'][ $i ] ?? '' ),
				'tmp_name' => (string) ( $field['tmp_name'][ $i ] ?? '' ),
				'error'    => (int) ( $field['error'][ $i ] ?? UPLOAD_ERR_NO_FILE ),
				'size'     => (int) ( $field['size'][ $i ] ?? 0 ),
			);
		}

		return $out;
	}

	/**
	 * What is wrong with an upload before it is kept ('' when nothing is).
	 *
	 * @param array<string,mixed> $file      Single upload.
	 * @param int                 $max_bytes Largest file.
	 */
	public static function problem( array $file, int $max_bytes ): string {
		$extension = strtolower( (string) pathinfo( (string) ( $file['name'] ?? '' ), PATHINFO_EXTENSION ) );
		$known     = '' !== $extension && 1 === preg_match( '/^(' . implode( '|', array_keys( CustomizationService::IMAGE_TYPES ) ) . ')$/', $extension );
		if ( UPLOAD_ERR_OK !== (int) ( $file['error'] ?? UPLOAD_ERR_NO_FILE ) || (int) ( $file['size'] ?? 0 ) <= 0 ) {
			return 'failed';
		}
		if ( (int) $file['size'] > $max_bytes ) {
			return 'too_big';
		}

		return $known ? '' : 'type';
	}

	/**
	 * Keeps an upload; returns the attachment id, or the problem.
	 *
	 * @param array<string,mixed> $file  Single upload.
	 * @param string              $title Title in the media library (product or shop name).
	 * @return int|string Attachment id, or failed | too_big | type.
	 */
	public function keep( array $file, string $title ) {
		$problem = self::problem( $file, $this->max_bytes );
		if ( '' !== $problem ) {
			return $problem;
		}
		$id = $this->store->store_image( $file );
		if ( 0 === $id ) {
			return 'type';
		}
		require_once ABSPATH . 'wp-admin/includes/image.php';
		$path = (string) get_attached_file( $id );
		wp_update_attachment_metadata( $id, wp_generate_attachment_metadata( $id, $path ) );
		// Private while the store held it for a cart; a seller's image is shown on public pages.
		wp_update_post(
			array(
				'ID'          => $id,
				'post_status' => 'inherit',
				'post_title'  => mb_substr( $title, 0, 128 ),
			)
		);

		return $id;
	}

	/**
	 * Deletes an image a user uploaded themselves (never a media-library file someone else added).
	 *
	 * @param int $attachment_id Attachment.
	 * @param int $user_id       Seller's WordPress user.
	 */
	public static function discard( int $attachment_id, int $user_id ): void {
		$post = $attachment_id > 0 ? get_post( $attachment_id ) : null;
		if ( null !== $post && 'attachment' === $post->post_type && (int) $post->post_author === $user_id && $user_id > 0 ) {
			wp_delete_attachment( $attachment_id, true );
		}
	}

	/**
	 * Message of an upload problem.
	 *
	 * @param string $problem failed | too_big | type.
	 * @param int    $max_kb  Size limit.
	 */
	public static function message( string $problem, int $max_kb ): string {
		return match ( $problem ) {
			/* translators: %d: largest file size in kilobytes. */
			'too_big' => sprintf( __( 'An image is larger than %d KB.', 'bs-store-marketplace' ), $max_kb ),
			'type'    => __( 'Only JPEG, PNG, GIF and WebP images can be uploaded.', 'bs-store-marketplace' ),
			default   => __( 'An image could not be uploaded. Please try again.', 'bs-store-marketplace' ),
		};
	}
}
