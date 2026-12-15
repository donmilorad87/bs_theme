<?php
/**
 * Product editor, Virtual product tab (virtual products only): the file customers download after paying.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Admin\Pages\ProductTabs;

use BlazingSun\Store\Admin\Pages\ProductFields;
use BlazingSun\Store\Admin\Pages\ProductPage;
use BlazingSun\Store\Model\Product;
use BlazingSun\Store\Model\ProductDownload;
use BlazingSun\Store\Service\Configuration;

/**
 * One download row per product. A virtual product without a file is a service; the row is removed then,
 * and also when the product stops being virtual.
 */
final class VirtualTab implements TabInterface {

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
		return 'virtual';
	}

	/**
	 * Tab title.
	 */
	public function title(): string {
		return __( 'Virtual product', 'bs-store' );
	}

	/**
	 * Place in the tab bar: right after Prices and Pack.
	 */
	public function position(): int {
		return 24;
	}

	/**
	 * Prints the download fields. The tab is hidden unless the Type on the Information tab is "Virtual".
	 *
	 * @param Product $product Product being edited.
	 */
	public function render( Product $product ): void {
		$download = self::download( $product->id() ) ?? new ProductDownload();
		$file     = (int) ProductPage::old( 'virtual_file', $download->get( 'id_attachment' ) );
		$expires  = substr( (string) $download->get( 'date_expiration' ), 0, 10 );
		printf( '<div data-bs-store-only-type="%d"><table class="form-table" role="presentation">', (int) InformationTab::TYPE_VIRTUAL );
		printf(
			'<tr><th scope="row"><label for="bs-store-product-virtual-file">%1$s</label></th><td><span data-bs-store-media><input type="hidden" id="bs-store-product-virtual-file" name="virtual_file" value="%2$d"><span data-bs-store-media-preview>%3$s</span> <button type="button" class="button" data-bs-store-media-choose>%4$s</button> <button type="button" class="button button-link-delete" data-bs-store-media-remove>%5$s</button></span><p class="description">%6$s</p></td></tr>',
			esc_html__( 'File', 'bs-store' ),
			(int) $file,
			esc_html( $file > 0 ? wp_basename( (string) get_attached_file( $file ) ) : '' ),
			esc_html__( 'Choose file', 'bs-store' ),
			esc_html__( 'Remove', 'bs-store' ),
			esc_html__( 'Customers get a download link after paying. Leave empty for a service.', 'bs-store' )
		);
		ProductFields::text( __( 'File name shown to customers', 'bs-store' ), 'display_filename', ProductPage::old( 'display_filename', $download->get( 'display_filename' ) ), __( 'Leave empty to use the name of the file.', 'bs-store' ) );
		ProductFields::text( __( 'Number of downloads', 'bs-store' ), 'nb_downloadable', ProductPage::old( 'nb_downloadable', $download->get( 'nb_downloadable' ) ), __( 'How many times a customer may download it. 0 means no limit.', 'bs-store' ), 'small-text' );
		printf(
			'<tr><th scope="row"><label for="bs-store-product-date-expiration">%1$s</label></th><td><input type="date" id="bs-store-product-date-expiration" name="date_expiration" value="%2$s" aria-describedby="bs-store-product-date-expiration-help"><p class="description" id="bs-store-product-date-expiration-help">%3$s</p></td></tr>',
			esc_html__( 'Expiration date', 'bs-store' ),
			esc_attr( (string) ProductPage::old( 'date_expiration', in_array( $expires, array( '', '0000-00-00' ), true ) ? '' : $expires ) ),
			esc_html__( 'After this day the file can no longer be downloaded. Leave empty for no end.', 'bs-store' )
		);
		ProductFields::text( __( 'Days available', 'bs-store' ), 'nb_days_accessible', ProductPage::old( 'nb_days_accessible', $download->get( 'nb_days_accessible' ) ), __( 'Days after the order during which the customer may download it. 0 means no limit.', 'bs-store' ), 'small-text' );
		echo '</table></div>';
	}

	/**
	 * Checks the numbers and the date.
	 *
	 * @param Product             $product Product being edited.
	 * @param array<string,mixed> $input   Posted form.
	 * @return array<string,string>
	 */
	public function save( Product $product, array $input ): array {
		if ( InformationTab::TYPE_VIRTUAL !== InformationTab::posted_type( $product, $input ) ) {
			return array();
		}
		foreach ( array( 'nb_downloadable', 'nb_days_accessible' ) as $field ) {
			$raw = is_scalar( $input[ $field ] ?? null ) ? trim( (string) $input[ $field ] ) : '';
			if ( '' !== $raw && ! ctype_digit( $raw ) ) {
				return array( $field => __( 'Number of downloads and days available must be whole numbers of 0 or more.', 'bs-store' ) );
			}
		}
		if ( null === self::date( $input ) ) {
			return array( 'date_expiration' => __( 'The expiration date is not a valid date.', 'bs-store' ) );
		}

		return array();
	}

	/**
	 * Writes or removes the download row.
	 *
	 * @param Product             $product Saved product.
	 * @param array<string,mixed> $input   Posted form.
	 * @return array<string,string>
	 */
	public function after_save( Product $product, array $input ): array {
		$download = self::download( $product->id() );
		$file     = absint( is_scalar( $input['virtual_file'] ?? null ) ? $input['virtual_file'] : 0 );
		if ( InformationTab::TYPE_VIRTUAL !== InformationTab::type( $product ) || 0 === $file ) {
			return null === $download || $download->delete() ? array() : array( 'virtual_file' => __( 'The download could not be removed. Try again.', 'bs-store' ) );
		}
		$download ??= new ProductDownload( array( 'id_product' => $product->id() ) );
		$name       = is_scalar( $input['display_filename'] ?? null ) ? sanitize_text_field( (string) $input['display_filename'] ) : '';
		$filename   = wp_basename( (string) get_attached_file( $file ) );
		$download->set( 'id_attachment', $file );
		$download->set( 'filename', $filename );
		$download->set( 'display_filename', '' === $name ? $filename : $name );
		$download->set( 'nb_downloadable', absint( $input['nb_downloadable'] ?? 0 ) );
		$download->set( 'nb_days_accessible', absint( $input['nb_days_accessible'] ?? 0 ) );
		$download->set( 'date_expiration', (string) self::date( $input ) );
		$download->set( 'active', 1 );

		return $download->save() ? array() : array( 'virtual_file' => __( 'The download could not be saved. Try again.', 'bs-store' ) );
	}

	/**
	 * Posted expiration date as Y-m-d H:i:s ('' when empty), or null when it is not a date.
	 *
	 * @param array<string,mixed> $input Posted form.
	 */
	private static function date( array $input ): ?string {
		$raw = is_scalar( $input['date_expiration'] ?? null ) ? trim( (string) $input['date_expiration'] ) : '';
		if ( '' === $raw ) {
			return '';
		}
		$parts = explode( '-', $raw );

		return 3 === count( $parts ) && checkdate( (int) $parts[1], (int) $parts[2], (int) $parts[0] ) ? $raw . ' 23:59:59' : null;
	}

	/**
	 * The product's download row.
	 *
	 * @param int $id Product id.
	 */
	private static function download( int $id ): ?ProductDownload {
		if ( 0 === $id ) {
			return null;
		}

		return ProductDownload::paginate(
			array(
				'where'    => array( 'id_product' => $id ),
				'per_page' => 1,
			)
		)['rows'][0] ?? null;
	}
}
