<?php
/**
 * Store images for templates, carts, PDFs and the API: the right image type for each place, a placeholder for an
 * image that is not set or whose file is gone.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Service\Images;

use BlazingSun\Store\Model\ImageType;
use BlazingSun\Store\Service\Configuration;

/**
 * Reads WordPress attachment metadata and hands it to ImageMarkup. Type names are the store's image types (cart,
 * small, medium, home, large, thickbox, category, …); a name that is no store type is used as a WordPress size name
 * (themes that override templates may still pass "medium").
 */
final class StoreImages {

	/** Shared instance. */
	private static ?self $current = null;

	/**
	 * Whether the original file of an attachment exists, by id (one stat per image per request).
	 *
	 * @var array<int,bool>
	 */
	private array $exists = array();

	/**
	 * Constructor.
	 *
	 * @param ImageSizes $sizes       Image types.
	 * @param bool       $lazy        BS_LAZY_LOAD.
	 * @param string     $placeholder URL of the no-picture image.
	 */
	public function __construct(
		private readonly ImageSizes $sizes,
		private readonly bool $lazy,
		private readonly string $placeholder
	) {}

	/**
	 * The instance the store uses, built from the image types and settings on first use.
	 */
	public static function current(): self {
		if ( null === self::$current ) {
			global $wpdb;
			$config        = new Configuration( $wpdb );
			self::$current = new self(
				self::sizes_from( $config ),
				'0' !== $config->get( 'BS_LAZY_LOAD', '1' ),
				plugins_url( 'assets/img/no-picture.svg', dirname( __DIR__, 3 ) . '/bs-store.php' )
			);
		}

		return self::$current;
	}

	/**
	 * Image types under the current settings.
	 *
	 * @param Configuration $config Store settings.
	 */
	public static function sizes_from( Configuration $config ): ImageSizes {
		return new ImageSizes(
			ImageType::rows(),
			(int) $config->get( 'BS_IMAGE_GENERATION_METHOD', '0' ),
			'1' === $config->get( 'BS_HIGHT_DPI', '0' )
		);
	}

	/**
	 * The image types.
	 */
	public function sizes(): ImageSizes {
		return $this->sizes;
	}

	/**
	 * Markup of an image in a type; the placeholder when there is none or its file is missing.
	 *
	 * @param int                  $id   Attachment id, 0 for none.
	 * @param string               $type Image type (or WordPress size) name.
	 * @param string               $alt  Alternative text.
	 * @param array<string,string> $attr loading, fetchpriority, class, sizes.
	 */
	public function html( int $id, string $type, string $alt, array $attr = array() ): string {
		if ( $this->lazy && ! isset( $attr['loading'] ) ) {
			$attr['loading'] = 'lazy';
		}
		$image = $this->pick( $id, $type );

		return null === $image
			? ImageMarkup::placeholder( $this->placeholder, $this->box( $type ), $alt )
			: ImageMarkup::html( $image, array( 'alt' => $alt ) + $attr );
	}

	/**
	 * URL and size of an image in a type (JPEG/PNG copy when there is one), null when there is none or its file is
	 * missing.
	 *
	 * @param int    $id   Attachment id.
	 * @param string $type Image type name.
	 * @return array{url:string,width:int,height:int}|null
	 */
	public function src( int $id, string $type ): ?array {
		$image = $this->pick( $id, $type );

		return null === $image ? null : array(
			'url'    => $image['url'],
			'width'  => $image['width'],
			'height' => $image['height'],
		);
	}

	/**
	 * Every type of an image for API clients: url, width, height and the WebP/AVIF copy when made.
	 *
	 * @param int $id Attachment id.
	 * @return array<string,array<string,mixed>>
	 */
	public function all_types( int $id ): array {
		$out = array();
		foreach ( $this->sizes->names() as $type ) {
			$image = $this->pick( $id, $type );
			if ( null !== $image ) {
				$out[ $type ] = array(
					'url'    => $image['url'],
					'width'  => $image['width'],
					'height' => $image['height'],
					'mime'   => $image['mime'],
				) + ( array() === $image['sources'] ? array() : array( 'sources' => $image['sources'] ) );
			}
		}

		return $out;
	}

	/**
	 * Whether an attachment is set but its file is not on disk.
	 *
	 * @param int $id Attachment id.
	 */
	public function is_missing( int $id ): bool {
		if ( $id <= 0 ) {
			return false;
		}
		if ( ! isset( $this->exists[ $id ] ) ) {
			$file                = get_attached_file( $id );
			$this->exists[ $id ] = is_string( $file ) && '' !== $file && file_exists( $file );
		}

		return ! $this->exists[ $id ];
	}

	/**
	 * Picked file of an attachment in a type, null when there is nothing to show.
	 *
	 * @param int    $id   Attachment id.
	 * @param string $type Type name.
	 * @return array{url:string,width:int,height:int,mime:string,srcset:string,sources:array<string,string>}|null
	 */
	private function pick( int $id, string $type ): ?array {
		if ( $id <= 0 || $this->is_missing( $id ) ) {
			return null;
		}
		$meta = wp_get_attachment_metadata( $id );
		if ( ! is_array( $meta ) || empty( $meta['file'] ) ) {
			return null;
		}
		$meta['mime-type'] = (string) get_post_mime_type( $id );
		$uploads           = wp_get_upload_dir();
		$folder            = dirname( (string) $meta['file'] );
		$base              = (string) $uploads['baseurl'] . ( '.' === $folder ? '' : '/' . $folder );

		return ImageMarkup::pick( $meta, $base, $this->sizes->size( $type ) ?? $type, $this->box( $type ) );
	}

	/**
	 * Box of a type; a WordPress size's own box for other names.
	 *
	 * @param string $type Type or size name.
	 * @return array{0:int,1:int}
	 */
	private function box( string $type ): array {
		$box = $this->sizes->box( $type );
		if ( null !== $box ) {
			return $box;
		}
		$wp = wp_get_registered_image_subsizes()[ $type ] ?? null;

		return is_array( $wp ) ? array( (int) $wp['width'], (int) $wp['height'] ) : array( 0, 0 );
	}
}
