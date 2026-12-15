<?php
/**
 * Product editor, Suppliers tab: who supplies the product, the default supplier, and each supplier's reference and price.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Admin\Pages\ProductTabs;

use BlazingSun\Store\Admin\Pages\ProductFields;
use BlazingSun\Store\Admin\Pages\ProductPage;
use BlazingSun\Store\Model\Currency;
use BlazingSun\Store\Model\Product;
use BlazingSun\Store\Model\ProductSupplier;
use BlazingSun\Store\Model\Supplier;
use BlazingSun\Store\Service\Configuration;

/**
 * Rows of the product itself (id_product_attribute 0); combination rows belong to the Combinations tab.
 * Posted: suppliers[] (ticked ids), id_supplier (default), supplier_reference[id], supplier_price[id], supplier_currency[id].
 */
final class SuppliersTab implements TabInterface {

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
		return 'suppliers';
	}

	/**
	 * Tab title.
	 */
	public function title(): string {
		return __( 'Suppliers', 'bs-store' );
	}

	/**
	 * Place in the tab bar.
	 */
	public function position(): int {
		return 120;
	}

	/**
	 * Prints a row per supplier.
	 *
	 * @param Product $product Product being edited.
	 */
	public function render( Product $product ): void {
		$suppliers = Supplier::options( 'name' );
		if ( array() === $suppliers ) {
			echo '<p>' . esc_html__( 'No suppliers yet. Add them under Catalog → Suppliers first.', 'bs-store' ) . '</p>';
			return;
		}
		$rows       = self::rows( $product->id() );
		$ticked     = array_map( 'absint', (array) ProductPage::old( 'suppliers', array_keys( $rows ) ) );
		$default    = (int) ProductPage::old( 'id_supplier', $product->get( 'id_supplier' ) );
		$references = (array) ProductPage::old( 'supplier_reference', array_map( static fn( ProductSupplier $row ): string => (string) $row->get( 'product_supplier_reference' ), $rows ) );
		$prices     = (array) ProductPage::old( 'supplier_price', array_map( static fn( ProductSupplier $row ): string => (string) $row->get( 'product_supplier_price_te' ), $rows ) );
		$currencies = (array) ProductPage::old( 'supplier_currency', array_map( static fn( ProductSupplier $row ): string => (string) $row->get( 'id_currency' ), $rows ) );
		$currency   = Currency::options( 'name' );
		echo '<p class="description" id="bs-store-product-suppliers-help">' . esc_html__( 'Tick the suppliers of this product and choose the default one. Prices are what you pay, without tax.', 'bs-store' ) . '</p>';
		echo '<table class="widefat striped" aria-describedby="bs-store-product-suppliers-help"><thead><tr>';
		foreach ( array( __( 'Supplier', 'bs-store' ), __( 'Default', 'bs-store' ), __( 'Supplier reference', 'bs-store' ), __( 'Price', 'bs-store' ), __( 'Currency', 'bs-store' ) ) as $heading ) {
			echo '<th scope="col">' . esc_html( $heading ) . '</th>';
		}
		echo '</tr></thead><tbody>';
		foreach ( $suppliers as $id => $name ) {
			printf( '<tr><th scope="row"><label><input type="checkbox" name="suppliers[]" value="%1$d"%2$s> %3$s</label></th>', (int) $id, checked( in_array( (int) $id, $ticked, true ), true, false ), esc_html( $name ) );
			/* translators: %s: supplier name. */
			printf( '<td><input type="radio" name="id_supplier" value="%1$d"%2$s aria-label="%3$s"></td>', (int) $id, checked( $default, (int) $id, false ), esc_attr( sprintf( __( 'Default supplier: %s', 'bs-store' ), $name ) ) );
			printf( '<td><input type="text" class="regular-text" name="supplier_reference[%1$d]" value="%2$s" aria-label="%3$s"></td>', (int) $id, esc_attr( (string) ( $references[ $id ] ?? '' ) ), esc_attr__( 'Supplier reference', 'bs-store' ) );
			printf( '<td><input type="text" inputmode="decimal" class="small-text" name="supplier_price[%1$d]" value="%2$s" aria-label="%3$s"></td><td>', (int) $id, esc_attr( (string) ( $prices[ $id ] ?? '0' ) ), esc_attr__( 'Price', 'bs-store' ) );
			printf( '<select name="supplier_currency[%d]" aria-label="%s">', (int) $id, esc_attr__( 'Currency', 'bs-store' ) );
			$chosen = (string) ( $currencies[ $id ] ?? $this->config->get( 'BS_CURRENCY_DEFAULT', '0' ) );
			foreach ( $currency as $currency_id => $currency_name ) {
				printf( '<option value="%1$d"%2$s>%3$s</option>', (int) $currency_id, selected( (string) $currency_id, $chosen, false ), esc_html( $currency_name ) );
			}
			echo '</select></td></tr>';
		}
		echo '</tbody></table>';
	}

	/**
	 * Reads the default supplier and checks references and prices.
	 *
	 * @param Product             $product Product being edited.
	 * @param array<string,mixed> $input   Posted form.
	 * @return array<string,string>
	 */
	public function save( Product $product, array $input ): array {
		$ticked  = self::ticked( $input );
		$default = absint( is_scalar( $input['id_supplier'] ?? null ) ? $input['id_supplier'] : 0 );
		if ( array() !== $ticked && ! in_array( $default, $ticked, true ) ) {
			return array( 'id_supplier' => __( 'Choose the default supplier among the ticked suppliers.', 'bs-store' ) );
		}
		foreach ( $ticked as $id ) {
			if ( mb_strlen( self::reference( $input, $id ) ) > 32 ) {
				return array( 'supplier_reference' => __( 'A supplier reference may hold up to 32 characters.', 'bs-store' ) );
			}
			if ( null === ProductFields::decimal( ( (array) ( $input['supplier_price'] ?? array() ) )[ $id ] ?? '' ) ) {
				return array( 'supplier_price' => __( 'Supplier prices must be numbers of 0 or more.', 'bs-store' ) );
			}
		}
		$default = array() === $ticked ? 0 : $default;
		$product->set( 'id_supplier', $default );
		$product->set( 'supplier_reference', 0 === $default ? '' : self::reference( $input, $default ) );

		return array();
	}

	/**
	 * Replaces the product's supplier rows.
	 *
	 * @param Product             $product Saved product.
	 * @param array<string,mixed> $input   Posted form.
	 * @return array<string,string>
	 */
	public function after_save( Product $product, array $input ): array {
		$done       = true;
		$currencies = Currency::options( 'name' );
		foreach ( self::rows( $product->id() ) as $row ) {
			$done = $row->delete() && $done;
		}
		foreach ( self::ticked( $input ) as $id ) {
			$currency = absint( ( (array) ( $input['supplier_currency'] ?? array() ) )[ $id ] ?? 0 );
			$row      = new ProductSupplier(
				array(
					'id_product'                 => $product->id(),
					'id_supplier'                => $id,
					'product_supplier_reference' => self::reference( $input, $id ),
					'product_supplier_price_te'  => (float) ProductFields::decimal( ( (array) ( $input['supplier_price'] ?? array() ) )[ $id ] ?? '' ),
					'id_currency'                => array_key_exists( $currency, $currencies ) ? $currency : (int) $this->config->get( 'BS_CURRENCY_DEFAULT', '0' ),
				)
			);
			$done     = $row->save() && $done;
		}

		return $done ? array() : array( 'suppliers' => __( 'The suppliers could not be saved. Try again.', 'bs-store' ) );
	}

	/**
	 * Saved rows of the product itself, by supplier id.
	 *
	 * @param int $id Product id.
	 * @return array<int,ProductSupplier>
	 */
	private static function rows( int $id ): array {
		$rows = array();
		foreach ( ProductSupplier::paginate(
			array(
				'where'    => array(
					'id_product'           => $id,
					'id_product_attribute' => 0,
				),
				'per_page' => 500,
			)
		)['rows'] as $row ) {
			$rows[ (int) $row->get( 'id_supplier' ) ] = $row;
		}

		return $rows;
	}

	/**
	 * Ticked suppliers that exist.
	 *
	 * @param array<string,mixed> $input Posted form.
	 * @return int[]
	 */
	private static function ticked( array $input ): array {
		return array_values( array_intersect( array_map( 'absint', (array) ( $input['suppliers'] ?? array() ) ), array_keys( Supplier::options( 'name' ) ) ) );
	}

	/**
	 * Posted reference of a supplier.
	 *
	 * @param array<string,mixed> $input Posted form.
	 * @param int                 $id    Supplier id.
	 */
	private static function reference( array $input, int $id ): string {
		$value = ( (array) ( $input['supplier_reference'] ?? array() ) )[ $id ] ?? '';

		return is_scalar( $value ) ? sanitize_text_field( (string) $value ) : '';
	}
}
