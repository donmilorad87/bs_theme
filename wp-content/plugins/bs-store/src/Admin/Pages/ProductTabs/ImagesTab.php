<?php
/**
 * Product editor, Images tab: pictures from the media library with caption, order and cover.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Admin\Pages\ProductTabs;

use BlazingSun\Store\Service\Images\ImageGenerator;
use BlazingSun\Store\Service\Images\StoreImages;
use BlazingSun\Store\Admin\Pages\ProductPage;
use BlazingSun\Store\Model\Image;
use BlazingSun\Store\Model\Product;
use BlazingSun\Store\Service\Configuration;
use BlazingSun\Store\Service\ProductRepository;

/**
 * Posted as images[key][id_image|id_attachment|legend|position] plus image_cover = key of the cover row.
 * An image row removed from the list is deleted (the file stays in the media library). One cover per product, always.
 */
final class ImagesTab implements TabInterface {

	/** Most images one product keeps. */
	private const MAX_IMAGES = 200;

	/**
	 * Constructor.
	 *
	 * @param Configuration $config Store settings.
	 */
	public function __construct( private readonly Configuration $config ) {}

	/**
	 * Tab id.
	 */
	public function slug(): string {
		return 'images';
	}

	/**
	 * Tab title.
	 */
	public function title(): string {
		return __( 'Images', 'bs-store' );
	}

	/**
	 * Place in the tab bar.
	 */
	public function position(): int {
		return 80;
	}

	/**
	 * Prints the image list.
	 *
	 * @param Product $product Product being edited.
	 */
	public function render( Product $product ): void {
		$saved = ( new ProductRepository( $GLOBALS['wpdb'] ) )->images( $product->id() );
		$cover = '';
		$rows  = array();
		foreach ( $saved as $image ) {
			$rows[ 'i' . $image['id_image'] ] = $image;
			$cover                            = 1 === $image['cover'] ? 'i' . $image['id_image'] : $cover;
		}
		$rows  = self::normalise( (array) ProductPage::old( 'images', $rows ), (string) ProductPage::old( 'image_cover', $cover ) );
		$label = esc_html__( 'Images', 'bs-store' );
		echo '<p class="description" id="bs-store-product-images-help">' . esc_html__( 'Drag the rows, or change the numbers, to set the order. The cover is shown in lists and first on the product page.', 'bs-store' ) . '</p>';
		echo '<table class="widefat striped bs-store-product__images" aria-label="' . esc_attr( $label ) . '" aria-describedby="bs-store-product-images-help" data-bs-store-images>';
		echo '<thead><tr><th scope="col">' . esc_html__( 'Image', 'bs-store' ) . '</th><th scope="col">' . esc_html__( 'Caption', 'bs-store' ) . '</th><th scope="col">' . esc_html__( 'Position', 'bs-store' ) . '</th><th scope="col">' . esc_html__( 'Cover', 'bs-store' ) . '</th><th scope="col"><span class="screen-reader-text">' . esc_html__( 'Remove', 'bs-store' ) . '</span></th></tr></thead><tbody data-bs-store-images-rows>';
		foreach ( $rows as $row ) {
			self::row( $row );
		}
		echo '</tbody></table><template data-bs-store-images-template>';
		self::row(
			array(
				'key'           => '__key__',
				'id_image'      => 0,
				'id_attachment' => 0,
				'legend'        => '',
				'position'      => 0,
				'cover'         => 0,
			)
		);
		echo '</template><p><button type="button" class="button" data-bs-store-images-add>' . esc_html__( 'Add images', 'bs-store' ) . '</button></p>';
	}

	/**
	 * Checks the captions and that every file is an image.
	 *
	 * @param Product             $product Product being edited.
	 * @param array<string,mixed> $input   Posted form.
	 * @return array<string,string>
	 */
	public function save( Product $product, array $input ): array {
		foreach ( self::normalise( (array) ( $input['images'] ?? array() ), '' ) as $row ) {
			if ( mb_strlen( $row['legend'] ) > 128 ) {
				return array( 'images' => __( 'A caption may hold up to 128 characters.', 'bs-store' ) );
			}
			if ( ! wp_attachment_is_image( $row['id_attachment'] ) ) {
				return array( 'images' => __( 'Only image files can be product images.', 'bs-store' ) );
			}
			if ( 0 === $row['id_image'] && self::too_big( $row['id_attachment'] ) ) {
				return array(
					/* translators: %s: largest file size, e.g. "8.0". */
					'images' => sprintf( __( 'An image is larger than the limit for product images (%s MB, Preferences → Images).', 'bs-store' ), number_format_i18n( self::max_bytes() / 1048576, 1 ) ),
				);
			}
		}

		return array();
	}

	/**
	 * Largest product image file (BS_PRODUCT_PICTURE_MAX_SIZE, like thirty bees' product image upload).
	 */
	private static function max_bytes(): int {
		return (int) ( new Configuration( $GLOBALS['wpdb'] ) )->get( 'BS_PRODUCT_PICTURE_MAX_SIZE', '8388608' );
	}

	/**
	 * Whether a newly added image's file is over the limit (images already on the product are left alone).
	 *
	 * @param int $id Attachment.
	 */
	private static function too_big( int $id ): bool {
		$meta  = wp_get_attachment_metadata( $id );
		$bytes = is_array( $meta ) && ! empty( $meta['filesize'] ) ? (int) $meta['filesize'] : 0;
		if ( 0 === $bytes ) {
			$file  = get_attached_file( $id );
			$bytes = is_string( $file ) && file_exists( $file ) ? (int) filesize( $file ) : 0;
		}

		return self::max_bytes() > 0 && $bytes > self::max_bytes();
	}

	/**
	 * Writes the image rows: removed ones deleted, the others updated or added.
	 *
	 * @param Product             $product Saved product.
	 * @param array<string,mixed> $input   Posted form.
	 * @return array<string,string>
	 */
	public function after_save( Product $product, array $input ): array {
		global $wpdb;
		$rows = self::normalise( (array) ( $input['images'] ?? array() ), is_scalar( $input['image_cover'] ?? null ) ? (string) $input['image_cover'] : '' );
		$kept = array_filter( array_column( $rows, 'id_image' ) );
		$done = true;
		foreach ( ( new ProductRepository( $wpdb ) )->images( $product->id() ) as $old ) {
			if ( ! in_array( $old['id_image'], $kept, true ) ) {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- custom table; combinations no longer show a deleted image.
				$done = false !== $wpdb->delete( $wpdb->prefix . 'bs_store_product_attribute_image', array( 'id_image' => $old['id_image'] ), array( '%d' ) ) && $done;
				$done = ( new Image( array( 'id_image' => $old['id_image'] ) ) )->delete() && $done;
			}
		}
		foreach ( $rows as $row ) {
			$image = $row['id_image'] > 0 ? Image::find( $row['id_image'] ) : new Image();
			if ( null === $image || ( $image->id() > 0 && $image->get( 'id_product' ) !== $product->id() ) ) {
				continue;
			}
			$image->set( 'id_product', $product->id() );
			foreach ( array( 'id_attachment', 'legend', 'position', 'cover' ) as $column ) {
				$image->set( $column, $row[ $column ] );
			}
			$done = $image->save() && $done;
			if ( 0 === $row['id_image'] ) {
				// A newly added image gets the product image types now (older uploads may not have them).
				$error = ImageGenerator::from( new Configuration( $wpdb ) )->ensure( $row['id_attachment'], 'products' );
				if ( '' !== $error ) {
					// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- a failed image must leave a trace.
					error_log( '[bs-store] Product image sizes of attachment ' . $row['id_attachment'] . ' not made: ' . $error );
				}
			}
		}

		return $done ? array() : array( 'images' => __( 'Some images could not be saved. Try again.', 'bs-store' ) );
	}

	/**
	 * Cleans posted image rows: rows without a file dropped, sorted by position (ties keep their order),
	 * renumbered from 1, exactly one cover (the row named by $cover, else the first).
	 *
	 * @param array<int|string,mixed> $rows  Posted rows by key.
	 * @param string                  $cover Key of the cover row.
	 * @return array<int,array{key:string,id_image:int,id_attachment:int,legend:string,position:int,cover:int}>
	 */
	public static function normalise( array $rows, string $cover ): array {
		$clean = array();
		foreach ( array_slice( $rows, 0, self::MAX_IMAGES, true ) as $key => $row ) {
			if ( ! is_array( $row ) || absint( $row['id_attachment'] ?? 0 ) < 1 ) {
				continue;
			}
			$clean[] = array(
				'key'           => sanitize_key( (string) $key ),
				'id_image'      => absint( $row['id_image'] ?? 0 ),
				'id_attachment' => absint( $row['id_attachment'] ),
				'legend'        => sanitize_text_field( (string) ( $row['legend'] ?? '' ) ),
				'position'      => absint( $row['position'] ?? 0 ),
				'cover'         => 0,
			);
		}
		// usort is stable since PHP 8: rows with the same number keep their order.
		usort( $clean, static fn( array $a, array $b ): int => $a['position'] <=> $b['position'] );
		$keys = array_column( $clean, 'key' );
		$top  = in_array( sanitize_key( $cover ), $keys, true ) ? sanitize_key( $cover ) : ( $keys[0] ?? '' );
		foreach ( $clean as $index => $row ) {
			$clean[ $index ]['position'] = $index + 1;
			$clean[ $index ]['cover']    = $row['key'] === $top ? 1 : 0;
		}

		return $clean;
	}

	/**
	 * One image row.
	 *
	 * @param array{key:string,id_image:int,id_attachment:int,legend:string,position:int,cover:int} $row Row.
	 */
	private static function row( array $row ): void {
		$name = 'images[' . $row['key'] . ']';
		printf( '<tr draggable="true" data-bs-store-image><td><span class="dashicons dashicons-move" aria-hidden="true"></span> <span data-bs-store-image-preview>%s</span>', wp_kses_post( $row['id_attachment'] > 0 ? StoreImages::current()->html( $row['id_attachment'], 'cart', '' ) : '' ) );
		printf( '<input type="hidden" name="%1$s[id_image]" value="%2$d"><input type="hidden" name="%1$s[id_attachment]" value="%3$d" data-bs-store-image-file></td>', esc_attr( $name ), (int) $row['id_image'], (int) $row['id_attachment'] );
		printf( '<td><input type="text" class="regular-text" name="%1$s[legend]" value="%2$s" aria-label="%3$s"></td>', esc_attr( $name ), esc_attr( $row['legend'] ), esc_attr__( 'Caption', 'bs-store' ) );
		printf( '<td><input type="number" min="1" step="1" class="small-text" name="%1$s[position]" value="%2$d" aria-label="%3$s" data-bs-store-image-position></td>', esc_attr( $name ), (int) $row['position'], esc_attr__( 'Position', 'bs-store' ) );
		printf( '<td><input type="radio" name="image_cover" value="%1$s"%2$s aria-label="%3$s"></td>', esc_attr( $row['key'] ), checked( 1, $row['cover'], false ), esc_attr__( 'Cover image', 'bs-store' ) );
		printf( '<td><button type="button" class="button-link button-link-delete" data-bs-store-image-remove>%s</button></td></tr>', esc_html__( 'Remove', 'bs-store' ) );
	}
}
