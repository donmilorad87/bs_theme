<?php
/**
 * Product editor, Attachments tab: files customers can download from the product page (manuals, data sheets).
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Admin\Pages\ProductTabs;

use BlazingSun\Store\Admin\Pages\ProductPage;
use BlazingSun\Store\Model\Association;
use BlazingSun\Store\Model\Attachment;
use BlazingSun\Store\Model\Product;
use BlazingSun\Store\Service\Configuration;

/**
 * The files themselves are managed under Catalog → Attachments; this tab ticks the ones the product offers.
 */
final class AttachmentsTab implements TabInterface {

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
		return 'attachments';
	}

	/**
	 * Tab title.
	 */
	public function title(): string {
		return __( 'Attachments', 'bs-store' );
	}

	/**
	 * Place in the tab bar.
	 */
	public function position(): int {
		return 110;
	}

	/**
	 * Prints a checkbox per attachment.
	 *
	 * @param Product $product Product being edited.
	 */
	public function render( Product $product ): void {
		$files = Attachment::options( 'name' );
		if ( array() === $files ) {
			echo '<p>' . esc_html__( 'No attachments yet. Add files under Catalog → Attachments first.', 'bs-store' ) . '</p>';
			return;
		}
		$ticked = array_map( 'absint', (array) ProductPage::old( 'attachments', Association::ids( 'product_attachment', 'id_product', $product->id(), 'id_attachment' ) ) );
		echo '<fieldset><legend>' . esc_html__( 'Files customers can download from the product page', 'bs-store' ) . '</legend>';
		foreach ( $files as $id => $name ) {
			printf( '<label><input type="checkbox" name="attachments[]" value="%1$d"%2$s> %3$s</label><br>', (int) $id, checked( in_array( (int) $id, $ticked, true ), true, false ), esc_html( $name ) );
		}
		echo '</fieldset>';
	}

	/**
	 * Notes on the product whether it has attachments.
	 *
	 * @param Product             $product Product being edited.
	 * @param array<string,mixed> $input   Posted form.
	 * @return array<string,string>
	 */
	public function save( Product $product, array $input ): array {
		$product->set( 'cache_has_attachments', array() === self::ticked( $input ) ? 0 : 1 );

		return array();
	}

	/**
	 * Saves the ticked attachments.
	 *
	 * @param Product             $product Saved product.
	 * @param array<string,mixed> $input   Posted form.
	 * @return array<string,string>
	 */
	public function after_save( Product $product, array $input ): array {
		return Association::replace( 'product_attachment', 'id_product', $product->id(), 'id_attachment', self::ticked( $input ) )
			? array()
			: array( 'attachments' => __( 'The attachments could not be saved. Try again.', 'bs-store' ) );
	}

	/**
	 * Ticked attachments that exist.
	 *
	 * @param array<string,mixed> $input Posted form.
	 * @return int[]
	 */
	private static function ticked( array $input ): array {
		return array_values( array_intersect( array_map( 'absint', (array) ( $input['attachments'] ?? array() ) ), array_keys( Attachment::options( 'name' ) ) ) );
	}
}
