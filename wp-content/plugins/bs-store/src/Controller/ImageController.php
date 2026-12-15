<?php
/**
 * Makes the store image sizes of new uploads and removes them with their image.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Controller;

use BlazingSun\Store\Service\Configuration;
use BlazingSun\Store\Service\Images\ImageGenerator;

/**
 * An upload does not say yet which product or category will use it, so it gets every store type; "Regenerate
 * thumbnails" then makes exactly the types of each entity (and, with "erase", removes the others).
 */
final class ImageController {

	/**
	 * Constructor.
	 *
	 * @param Configuration $config Store settings.
	 */
	public function __construct( private readonly Configuration $config ) {}

	/**
	 * Hooks into WordPress.
	 */
	public function register(): void {
		add_filter( 'wp_generate_attachment_metadata', array( $this, 'add_store_sizes' ), 20, 3 );
		add_action( 'delete_attachment', array( $this, 'delete_store_sizes' ) );
	}

	/**
	 * Adds the store sizes when WordPress makes the sizes of an upload.
	 *
	 * @param mixed  $meta    Metadata WordPress made.
	 * @param int    $id      Attachment id.
	 * @param string $context create | update.
	 * @return mixed
	 */
	public function add_store_sizes( $meta, $id, $context = 'create' ) {
		if ( 'create' !== $context || ! is_array( $meta ) || empty( $meta['file'] ) || ! wp_attachment_is_image( (int) $id ) ) {
			return $meta;
		}
		$generator        = ImageGenerator::from( $this->config );
		[ $meta, $error ] = $generator->generate( (int) $id, $meta, $generator->sizes()->all() );
		if ( '' !== $error ) {
			// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- a failed image must leave a trace.
			error_log( '[bs-store] Store image sizes of attachment ' . (int) $id . ' not made: ' . $error );
		}

		return $meta;
	}

	/**
	 * Deletes the store files (also the WebP/AVIF copies WordPress does not know about) of a deleted image.
	 *
	 * @param int $id Attachment id.
	 */
	public function delete_store_sizes( $id ): void {
		$meta = wp_get_attachment_metadata( (int) $id );
		if ( is_array( $meta ) ) {
			ImageGenerator::from( $this->config )->erase( $meta, (string) get_attached_file( (int) $id ) );
		}
	}
}
