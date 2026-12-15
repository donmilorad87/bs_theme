<?php
/**
 * Model of the bs_store_attachment table.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Model;

/**
 * Downloadable file shown on product pages (manual, data sheet…); linked to products in bs_store_product_attachment.
 * file is the media-library id; mime and file_size are copied from it on save.
 */
final class Attachment extends ObjectModel {

	/**
	 * Table description.
	 *
	 * @return array{table:string,primary:string,fields:array<string,array<string,mixed>>}
	 */
	public static function definition(): array {
		return array(
			'table'   => 'attachment',
			'primary' => 'id_attachment',
			'fields'  => array(
				'file'        => array(
					'type'     => self::TYPE_INT,
					'required' => true,
				),
				'name'        => array(
					'type'     => self::TYPE_STRING,
					'required' => true,
					'size'     => 128,
					'validate' => 'generic_name',
				),
				'description' => array( 'type' => self::TYPE_HTML ),
				'mime'        => array(
					'type' => self::TYPE_STRING,
					'size' => 128,
				),
				'file_size'   => array( 'type' => self::TYPE_INT ),
			),
		);
	}

	/**
	 * Column checks, plus: the file must be in the media library.
	 *
	 * @return array<string,string>
	 */
	public function validate(): array {
		$errors = parent::validate();
		$file   = (int) $this->get( 'file' );
		if ( $file > 0 && '' === (string) get_post_mime_type( $file ) ) {
			$errors['file'] = 'invalid';
		}

		return $errors;
	}

	/**
	 * Copies type and size from the media file, then saves.
	 */
	public function save(): bool {
		$file     = (int) $this->get( 'file' );
		$metadata = wp_get_attachment_metadata( $file );
		$this->set( 'mime', (string) get_post_mime_type( $file ) );
		$this->set( 'file_size', is_array( $metadata ) ? (int) ( $metadata['filesize'] ?? 0 ) : 0 );

		return parent::save();
	}

	/**
	 * Deletes the row and its product links; the media file itself stays in the library.
	 */
	public function delete(): bool {
		$id = $this->id();

		return parent::delete() && Association::replace( 'product_attachment', 'id_attachment', $id, 'id_product', array() );
	}
}
