<?php
/**
 * Makes the store sizes of one media-library image, in the chosen format and quality.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Service\Images;

use BlazingSun\Store\Service\Configuration;

/**
 * Store sizes are not registered with add_image_size(): WordPress would make them in its own format and quality for
 * every upload. They are made here instead and written into the attachment metadata under their size names
 * (bs-store-<type>), so WordPress lists, moves and deletes them like its own sizes. With "chosen format + copy" the
 * entry is the JPEG/PNG copy and 'bs_store_source' holds the WebP/AVIF file (ImageMarkup prints both in <picture>).
 * An original smaller than a box gets no file for it: the original itself is shown (never enlarged).
 */
final class ImageGenerator {

	/**
	 * Constructor.
	 *
	 * @param ImageSizes $sizes   Image types.
	 * @param string     $format  MIME type of the chosen format.
	 * @param bool       $copy    Also keep a JPEG/PNG copy (BS_IMAGE_CONVERSION = both).
	 * @param int        $quality 1–100.
	 */
	public function __construct(
		private readonly ImageSizes $sizes,
		private readonly string $format,
		private readonly bool $copy,
		private readonly int $quality
	) {}

	/**
	 * Generator under the current settings.
	 *
	 * @param Configuration $config Store settings.
	 */
	public static function from( Configuration $config ): self {
		$format = ImageSizes::mime( (string) $config->get( 'BS_IMAGE_EXTENSION', 'jpg' ) );

		return new self(
			StoreImages::sizes_from( $config ),
			'' === $format ? 'image/jpeg' : $format,
			'both' === $config->get( 'BS_IMAGE_CONVERSION', 'converted' ),
			max( 1, min( 100, (int) $config->get( 'BS_IMAGE_QUALITY', '90' ) ) )
		);
	}

	/**
	 * The image types.
	 */
	public function sizes(): ImageSizes {
		return $this->sizes;
	}

	/**
	 * Makes and saves the sizes an entity's image needs (all of its types, or one).
	 *
	 * @param int    $id      Attachment id.
	 * @param string $entity  products | categories | manufacturers | suppliers | stores.
	 * @param int    $type_id Only this type, 0 for all.
	 * @param bool   $erase   Delete the store files first.
	 * @return string Error text, '' when fine.
	 */
	public function ensure( int $id, string $entity, int $type_id = 0, bool $erase = false ): string {
		$meta = wp_get_attachment_metadata( $id );
		if ( ! is_array( $meta ) || empty( $meta['file'] ) ) {
			return __( 'This is not an image of the media library.', 'bs-store' );
		}
		$names = $this->sizes->for_entity( $entity, $type_id );
		if ( $erase ) {
			// One type: only its files; every type: every store file (also of types deleted since).
			$meta = $this->erase( $meta, (string) get_attached_file( $id ), 0 === $type_id ? array() : $names );
		}
		[ $new, $error ] = $this->generate( $id, $meta, $names );
		if ( $new !== $meta ) {
			wp_update_attachment_metadata( $id, $new );
		}

		return $error;
	}

	/**
	 * Adds the store sizes to an attachment's metadata (making the files that are missing).
	 *
	 * @param int                 $id    Attachment id.
	 * @param array<string,mixed> $meta  Its metadata.
	 * @param array<int,string>   $names Size names to make.
	 * @return array{0:array<string,mixed>,1:string} New metadata and an error text ('' when fine).
	 */
	public function generate( int $id, array $meta, array $names ): array {
		$file = wp_get_original_image_path( $id );
		if ( ! is_string( $file ) || ! file_exists( $file ) ) {
			return array( $meta, __( 'The file is missing on the server.', 'bs-store' ) );
		}
		$todo = $this->missing( $meta, $names, dirname( (string) get_attached_file( $id ) ) );
		if ( array() === $todo ) {
			return array( $meta, '' );
		}
		$editor = wp_get_image_editor( $file );
		if ( is_wp_error( $editor ) ) {
			return array( $meta, $editor->get_error_message() );
		}
		$source = (string) get_post_mime_type( $id );
		$main   = $this->copy ? ImageSizes::fallback_mime( $source ) : $this->format;
		$extra  = $this->copy && $main !== $this->format ? $this->format : '';
		foreach ( $todo as $name => $box ) {
			$made = $this->make( $editor, $box, $source, $main );
			if ( null === $made ) {
				continue;
			}
			if ( '' !== $extra ) {
				$copy = $this->make( $editor, $box, $source, $extra );
				if ( null !== $copy ) {
					$made['bs_store_source'] = array(
						'file'      => $copy['file'],
						'mime-type' => $copy['mime-type'],
					);
				}
			}
			$meta['sizes'][ $name ] = $made;
		}

		return array( $meta, '' );
	}

	/**
	 * Deletes the store files of an attachment (called when it is deleted, and by "erase previous images").
	 *
	 * @param array<string,mixed> $meta Metadata.
	 * @param string              $file Path of the attached file.
	 * @param array<int,string>   $only Only these size names; empty = every store size.
	 * @return array<string,mixed> Metadata without those sizes.
	 */
	public function erase( array $meta, string $file, array $only = array() ): array {
		$folder = dirname( $file );
		$keep   = array();
		foreach ( (array) ( $meta['sizes'] ?? array() ) as $name => $size ) {
			if ( ! str_starts_with( (string) $name, ImageSizes::PREFIX ) && isset( $size['file'] ) ) {
				$keep[] = (string) $size['file'];
			}
		}
		foreach ( (array) ( $meta['sizes'] ?? array() ) as $name => $size ) {
			if ( ! str_starts_with( (string) $name, ImageSizes::PREFIX ) || ( array() !== $only && ! in_array( $name, $only, true ) ) ) {
				continue;
			}
			foreach ( array( $size['file'] ?? '', $size['bs_store_source']['file'] ?? '' ) as $name_on_disk ) {
				// A file WordPress also uses for one of its own sizes stays.
				if ( '' !== $name_on_disk && ! in_array( $name_on_disk, $keep, true ) ) {
					wp_delete_file( $folder . '/' . basename( (string) $name_on_disk ) );
				}
			}
			unset( $meta['sizes'][ $name ] );
		}

		return $meta;
	}

	/**
	 * Sizes to make: asked for, known, and not already on disk.
	 *
	 * @param array<string,mixed> $meta   Metadata.
	 * @param array<int,string>   $names  Size names.
	 * @param string              $folder Folder of the files.
	 * @return array<string,array{0:int,1:int,2:bool}>
	 */
	private function missing( array $meta, array $names, string $folder ): array {
		$todo = array_intersect_key( $this->sizes->wp_sizes(), array_flip( $names ) );
		foreach ( array_keys( $todo ) as $name ) {
			$file = $meta['sizes'][ $name ]['file'] ?? '';
			if ( '' !== $file && file_exists( $folder . '/' . $file ) ) {
				unset( $todo[ $name ] );
			}
		}

		return $todo;
	}

	/**
	 * One size in one format, null when the original is smaller than the box or saving failed (logged).
	 *
	 * @param \WP_Image_Editor   $editor Editor holding the original.
	 * @param array{0:int,1:int} $box    Width and height (0 = free).
	 * @param string             $source MIME type of the original.
	 * @param string             $output MIME type to write.
	 * @return array<string,mixed>|null
	 */
	private function make( \WP_Image_Editor $editor, array $box, string $source, string $output ): ?array {
		$format  = static fn( array $formats ): array => array( $source => $output ) + $formats;
		$quality = fn(): int => $this->quality;
		add_filter( 'image_editor_output_format', $format );
		add_filter( 'wp_editor_set_quality', $quality );
		$editor->set_quality( $this->quality );
		$made = $editor->make_subsize(
			array(
				'width'  => $box[0],
				'height' => $box[1],
				'crop'   => false,
			)
		);
		remove_filter( 'image_editor_output_format', $format );
		remove_filter( 'wp_editor_set_quality', $quality );
		if ( is_wp_error( $made ) ) {
			// "Image resize failed" = the original is smaller than the box: the original is shown instead.
			if ( 'error_getting_dimensions' !== $made->get_error_code() && 'image_resize_error' !== $made->get_error_code() ) {
				// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- a failed image must leave a trace.
				error_log( '[bs-store] Making an image size failed: ' . $made->get_error_message() );
			}
			return null;
		}

		return $made;
	}
}
