<?php
/**
 * Personalisation of products: checking and saving what a buyer typed or uploaded, and reading it back for a cart.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Service;

use BlazingSun\Store\Model\Customization;
use wpdb;

/**
 * As in thirty bees: a text field takes one line of plain text (255 characters, the size of customized_data.value);
 * a file field takes one image (JPEG, PNG, GIF or WebP, at most MAX_BYTES). An image is
 * kept as a private media-library attachment under a random file name; its id is the stored value.
 * shortcut: the 8 MB limit is fixed (no BS_PRODUCT_PICTURE_MAX_SIZE screen yet); read the setting once a screen sets it.
 */
final class CustomizationService {

	/** Largest image: thirty bees' default for PS_PRODUCT_PICTURE_MAX_SIZE (8 MB). */
	public const MAX_BYTES = 8388608;

	/** Longest text value. */
	public const TEXT_LENGTH = 255;

	/** Types of a file field: CustomizationField type 0 = file, 1 = text. */
	public const TYPE_FILE = 0;

	public const TYPE_TEXT = 1;

	/** Images a file field takes: extension pattern => MIME type (the form wp_handle_upload() reads). */
	public const IMAGE_TYPES = array(
		'jpg|jpeg|jpe' => 'image/jpeg',
		'png'          => 'image/png',
		'gif'          => 'image/gif',
		'webp'         => 'image/webp',
	);

	/**
	 * Constructor.
	 *
	 * @param wpdb $db WordPress database.
	 */
	public function __construct( private readonly wpdb $db ) {}

	/**
	 * Checks the values sent for a product's fields; values for other fields are dropped.
	 *
	 * @param array<int,array{id_customization_field:int,type:int,required:int,name:string}> $fields    The product's fields.
	 * @param array<mixed>                                                                    $texts     Field id => text sent.
	 * @param array<mixed>                                                                    $files     Field id => upload ($_FILES entry).
	 * @param int                                                                             $max_bytes Largest image.
	 * @return array{texts:array<int,string>,files:array<int,array<string,mixed>>,errors:string[]}
	 */
	public static function check( array $fields, array $texts, array $files, int $max_bytes ): array {
		$out = array(
			'texts'  => array(),
			'files'  => array(),
			'errors' => array(),
		);
		foreach ( $fields as $field ) {
			$id    = (int) $field['id_customization_field'];
			$label = wp_strip_all_tags( StoreText::get( (string) $field['name'] ) );
			$error = self::TYPE_TEXT === (int) $field['type']
				? self::check_text( $label, $texts[ $id ] ?? '', $out['texts'], $id )
				: self::check_file( $label, $files[ $id ] ?? null, $max_bytes, $out['files'], $id );
			if ( '' === $error && 1 === (int) $field['required'] && ! isset( $out['texts'][ $id ] ) && ! isset( $out['files'][ $id ] ) ) {
				/* translators: %s: name of a personalisation field. */
				$error = sprintf( __( 'Please fill in "%s".', 'bs-store' ), $label );
			}
			if ( '' !== $error ) {
				$out['errors'][] = $error;
			}
		}

		return $out;
	}

	/**
	 * Saves a customization of a cart line with its values; 0 when it could not be saved (logged).
	 *
	 * @param int                $id_cart              Cart.
	 * @param int                $id_product           Product.
	 * @param int                $id_product_attribute Combination.
	 * @param array<int,string>  $texts                Field id => text.
	 * @param array<int,int>     $images               Field id => attachment id.
	 */
	public function save( int $id_cart, int $id_product, int $id_product_attribute, array $texts, array $images ): int {
		$customization = new Customization(
			array(
				'id_cart'              => $id_cart,
				'id_product'           => $id_product,
				'id_product_attribute' => $id_product_attribute,
				'quantity'             => 0,
				'in_cart'              => 0,
			)
		);
		if ( ! $customization->save() ) {
			self::log( 'Saving a customization of cart ' . $id_cart . ' failed.' );
			return 0;
		}
		$rows = array();
		foreach ( $texts as $field => $text ) {
			$rows[] = array( self::TYPE_TEXT, $field, $text );
		}
		foreach ( $images as $field => $attachment ) {
			$rows[] = array( self::TYPE_FILE, $field, (string) $attachment );
		}
		foreach ( $rows as $row ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- custom table.
			$done = $this->db->insert(
				$this->db->prefix . 'bs_store_customized_data',
				array(
					'id_customization'       => $customization->id(),
					'type'                   => $row[0],
					'id_customization_field' => (int) $row[1],
					'value'                  => $row[2],
				),
				array( '%d', '%d', '%d', '%s' )
			);
			if ( false === $done ) {
				self::log( 'Saving the values of customization ' . $customization->id() . ' failed: ' . $this->db->last_error );
				return 0;
			}
		}

		return $customization->id();
	}

	/**
	 * Keeps an uploaded image as a private attachment with a random name; 0 when it is not a real image or could not
	 * be kept (logged).
	 *
	 * @param array<string,mixed> $file Upload ($_FILES entry) that passed check().
	 * @param array{0:int,1:int}  $box  Size of the preview copy (BS_PRODUCT_PICTURE_WIDTH × HEIGHT).
	 */
	public function store_image( array $file, array $box = array( 64, 64 ) ): int {
		require_once ABSPATH . 'wp-admin/includes/file.php';
		$extension    = strtolower( (string) pathinfo( (string) $file['name'], PATHINFO_EXTENSION ) );
		$file['name'] = wp_generate_password( 32, false ) . '.' . $extension;
		// wp_handle_upload() checks the real content type against the allowed images.
		$upload = wp_handle_upload(
			$file,
			array(
				'test_form' => false,
				'mimes'     => self::IMAGE_TYPES,
			)
		);
		if ( isset( $upload['error'] ) || ! isset( $upload['file'], $upload['type'] ) ) {
			self::log( 'Keeping a personalisation image failed: ' . ( $upload['error'] ?? 'unknown error' ) );
			return 0;
		}
		$id = wp_insert_attachment(
			array(
				'post_title'     => __( 'Personalisation image', 'bs-store' ),
				'post_mime_type' => $upload['type'],
				'post_status'    => 'private',
			),
			$upload['file'],
			0,
			true
		);
		if ( is_wp_error( $id ) ) {
			wp_delete_file( $upload['file'] );
			self::log( 'Keeping a personalisation image failed: ' . $id->get_error_message() );
			return 0;
		}
		self::preview( (int) $id, (string) $upload['file'], $box );

		return (int) $id;
	}

	/**
	 * Small copy of a customer's picture for the order page (thirty bees keeps one too), saved as the attachment's
	 * "bs-store-customer" size. The original stays as sent.
	 *
	 * @param int                $id   Attachment.
	 * @param string             $path File.
	 * @param array{0:int,1:int} $box  Width and height.
	 */
	private static function preview( int $id, string $path, array $box ): void {
		$editor = wp_get_image_editor( $path );
		if ( is_wp_error( $editor ) ) {
			self::log( 'No preview of personalisation image ' . $id . ': ' . $editor->get_error_message() );
			return;
		}
		$size = $editor->get_size();
		$made = $editor->make_subsize(
			array(
				'width'  => max( 1, $box[0] ),
				'height' => max( 1, $box[1] ),
				'crop'   => false,
			)
		);
		$meta = array(
			'width'  => (int) $size['width'],
			'height' => (int) $size['height'],
			'file'   => _wp_relative_upload_path( $path ),
			'sizes'  => is_wp_error( $made ) ? array() : array( 'bs-store-customer' => $made ),
		);
		wp_update_attachment_metadata( $id, $meta );
	}

	/**
	 * Values of every customization of a cart that went into it, by cart line.
	 *
	 * @param int $id_cart Cart.
	 * @return array<string,array<int,array{product:string,name:string,type:int,value:string}>> Line key "<id_product>-<id_product_attribute>" => values.
	 */
	public function for_cart( int $id_cart ): array {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- custom tables.
		$rows  = $this->db->get_results( $this->db->prepare( 'SELECT c.id_product, c.id_product_attribute, d.`type`, d.`value`, f.name, p.name AS product FROM %i c JOIN %i d ON d.id_customization = c.id_customization LEFT JOIN %i f ON f.id_customization_field = d.id_customization_field LEFT JOIN %i p ON p.id_product = c.id_product WHERE c.id_cart = %d AND c.in_cart = 1 ORDER BY c.id_customization, d.id_customization_field', $this->db->prefix . 'bs_store_customization', $this->db->prefix . 'bs_store_customized_data', $this->db->prefix . 'bs_store_customization_field', $this->db->prefix . 'bs_store_product', $id_cart ), ARRAY_A );
		$lines = array();
		foreach ( is_array( $rows ) ? $rows : array() as $row ) {
			$lines[ CartRules::line_key( (int) $row['id_product'], (int) $row['id_product_attribute'] ) ][] = array(
				'product' => StoreText::get( (string) $row['product'] ),
				'name'    => StoreText::get( (string) $row['name'] ),
				'type'    => (int) $row['type'],
				'value'   => (string) $row['value'],
			);
		}

		return $lines;
	}

	/**
	 * Checks one text value.
	 *
	 * @param string            $label Field name.
	 * @param mixed             $value Value sent.
	 * @param array<int,string> $texts Kept texts (the value is added when filled in and valid).
	 * @param int               $id    Field id.
	 * @return string Error, '' when none.
	 */
	private static function check_text( string $label, $value, array &$texts, int $id ): string {
		$value = is_string( $value ) ? sanitize_text_field( $value ) : '';
		if ( mb_strlen( $value ) > self::TEXT_LENGTH ) {
			/* translators: 1: name of a personalisation field, 2: largest number of characters. */
			return sprintf( __( '"%1$s" is too long: %2$d characters at most.', 'bs-store' ), $label, self::TEXT_LENGTH );
		}
		if ( '' !== $value ) {
			$texts[ $id ] = $value;
		}

		return '';
	}

	/**
	 * Checks one upload: arrived whole, an image by its name, not too large (the content is checked when it is kept).
	 *
	 * @param string                           $label     Field name.
	 * @param mixed                            $file      Upload.
	 * @param int                              $max_bytes Largest size.
	 * @param array<int,array<string,mixed>>   $files     Kept uploads.
	 * @param int                              $id        Field id.
	 * @return string Error, '' when none.
	 */
	private static function check_file( string $label, $file, int $max_bytes, array &$files, int $id ): string {
		if ( ! is_array( $file ) || ! isset( $file['error'], $file['name'], $file['size'], $file['tmp_name'] ) || UPLOAD_ERR_NO_FILE === (int) $file['error'] ) {
			return '';
		}
		if ( UPLOAD_ERR_OK !== (int) $file['error'] ) {
			/* translators: %s: name of a personalisation field. */
			return sprintf( __( 'The image for "%s" did not arrive. Please try again.', 'bs-store' ), $label );
		}
		$extension = strtolower( (string) pathinfo( (string) $file['name'], PATHINFO_EXTENSION ) );
		if ( 1 !== preg_match( '/^(' . implode( '|', array_keys( self::IMAGE_TYPES ) ) . ')$/', $extension ) ) {
			/* translators: %s: name of a personalisation field. */
			return sprintf( __( 'The file for "%s" must be a JPEG, PNG, GIF or WebP image.', 'bs-store' ), $label );
		}
		if ( (int) $file['size'] > $max_bytes || (int) $file['size'] <= 0 ) {
			/* translators: 1: name of a personalisation field, 2: largest size in megabytes. */
			return sprintf( __( 'The image for "%1$s" is too large: %2$s MB at most.', 'bs-store' ), $label, number_format( $max_bytes / 1048576, 1 ) );
		}
		$files[ $id ] = $file;

		return '';
	}

	/**
	 * Logs a failure.
	 *
	 * @param string $message Message.
	 */
	private static function log( string $message ): void {
		// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- a failed write must leave a trace.
		error_log( '[bs-store] ' . $message );
	}
}
