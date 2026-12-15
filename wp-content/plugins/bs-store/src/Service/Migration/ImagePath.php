<?php
/**
 * Where a thirty bees / PrestaShop 1.6 shop keeps its image and download files, relative to the shop folder.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Service\Migration;

/**
 * Product images sit in one folder per digit of the image id (image 12 → img/p/1/2/12.jpg); the original file
 * has no size suffix. Logos of categories, brands, suppliers, stores and carriers are img/<folder>/<id>.jpg;
 * attachments and downloadable products are download/<file name>.
 */
final class ImagePath {

	private const FOLDERS = array(
		'category'     => 'c',
		'manufacturer' => 'm',
		'supplier'     => 'su',
		'store'        => 'st',
		'carrier'      => 's',
	);

	/**
	 * Original file of a product image.
	 *
	 * @param int $id_image Image id.
	 */
	public static function product( int $id_image ): string {
		return 'img/p/' . implode( '/', str_split( (string) $id_image ) ) . '/' . $id_image . '.jpg';
	}

	/**
	 * Logo of a category, brand, supplier, store or carrier; '' for another table.
	 *
	 * @param string $table Table.
	 * @param int    $id    Row id.
	 */
	public static function of( string $table, int $id ): string {
		return isset( self::FOLDERS[ $table ] ) ? 'img/' . self::FOLDERS[ $table ] . '/' . $id . '.jpg' : '';
	}

	/**
	 * A file in the download folder; '' for a name that could leave it.
	 *
	 * @param string $file File name from the database.
	 */
	public static function download( string $file ): string {
		return 1 === preg_match( '/^[A-Za-z0-9._-]+$/', $file ) && ! str_starts_with( $file, '.' ) ? 'download/' . $file : '';
	}
}
