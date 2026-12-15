<?php
/**
 * Product editor, Warehouses tab: which warehouses store the product (or each combination) and where in the warehouse.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Admin\Pages\ProductTabs;

use BlazingSun\Store\Admin\Pages\ProductFields;
use BlazingSun\Store\Admin\Pages\ProductPage;
use BlazingSun\Store\Admin\Pages\StockManagementPage;
use BlazingSun\Store\Model\Product;
use BlazingSun\Store\Model\Warehouse;
use BlazingSun\Store\Service\Configuration;
use BlazingSun\Store\Service\StockReports;

/**
 * Posted as wpl[warehouse id][combination id] = [ on, location ]. Only advanced stock management uses it;
 * while that is off the tab shows a notice and changes nothing.
 */
final class WarehousesTab implements TabInterface {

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
		return 'warehouses';
	}

	/**
	 * Tab title.
	 */
	public function title(): string {
		return __( 'Warehouses', 'bs-store' );
	}

	/**
	 * Place in the tab bar.
	 */
	public function position(): int {
		return 130;
	}

	/**
	 * Prints a table per warehouse: one row per combination with "stored here" and the location.
	 *
	 * @param Product $product Product being edited.
	 */
	public function render( Product $product ): void {
		if ( '1' !== $this->config->get( 'BS_ADVANCED_STOCK_MANAGEMENT', '0' ) ) {
			printf(
				'<p>%1$s <a href="%2$s">%3$s</a></p>',
				esc_html__( 'Warehouses are used only with advanced stock management, which is off.', 'bs-store' ),
				esc_url( add_query_arg( 'page', 'bs-store-product-preferences', admin_url( 'admin.php' ) ) ),
				esc_html__( 'Switch it on under Preferences → Products', 'bs-store' )
			);
			return;
		}
		global $wpdb;
		list( $manager ) = StockManagementPage::services( $this->config );
		$saved           = $manager->locations( $product->id() );
		$old             = (array) ProductPage::old( 'wpl', array() );
		$combinations    = ( new StockReports( $wpdb ) )->combinations( $product->id() );
		$rows            = array() === $combinations ? array( 0 => (string) $product->get( 'name' ) ) : $combinations;
		echo '<input type="hidden" name="wpl_shown" value="1">';
		echo '<p class="description">' . esc_html__( 'Tick the warehouses that keep this product and, if you like, where it sits (shelf, aisle). A warehouse that still holds some of it stays ticked. The product must use advanced stock management (Quantities tab).', 'bs-store' ) . '</p>';
		foreach ( Warehouse::options( 'name' ) as $warehouse_id => $warehouse_name ) {
			echo '<h3>' . esc_html( $warehouse_name ) . '</h3><table class="widefat striped"><thead><tr><th scope="col">' . esc_html__( 'Product', 'bs-store' ) . '</th><th scope="col">' . esc_html__( 'Stored here', 'bs-store' ) . '</th><th scope="col">' . esc_html__( 'Location', 'bs-store' ) . '</th></tr></thead><tbody>';
			foreach ( $rows as $combination => $label ) {
				$name     = 'wpl[' . $warehouse_id . '][' . $combination . ']';
				$posted   = $old[ $warehouse_id ][ $combination ] ?? null;
				$on       = null === $posted ? isset( $saved[ $warehouse_id ][ $combination ] ) : ! empty( $posted['on'] );
				$location = null === $posted ? (string) ( $saved[ $warehouse_id ][ $combination ] ?? '' ) : (string) ( $posted['location'] ?? '' );
				printf(
					'<tr><td>%1$s</td><td><input type="checkbox" name="%2$s[on]" value="1" aria-label="%3$s"%4$s></td><td><input type="text" class="regular-text" maxlength="64" id="%5$s" name="%2$s[location]" value="%6$s" aria-label="%7$s"></td></tr>',
					esc_html( $label ),
					esc_attr( $name ),
					/* translators: 1: product or combination, 2: warehouse. */
					esc_attr( sprintf( __( '%1$s is stored in %2$s', 'bs-store' ), $label, $warehouse_name ) ),
					checked( $on, true, false ),
					esc_attr( ProductFields::id( $name . '[location]' ) ),
					esc_attr( $location ),
					/* translators: 1: product or combination, 2: warehouse. */
					esc_attr( sprintf( __( 'Location of %1$s in %2$s', 'bs-store' ), $label, $warehouse_name ) )
				);
			}
			echo '</tbody></table>';
		}
	}

	/**
	 * Nothing to set on the product row.
	 *
	 * @param Product             $product Product being edited.
	 * @param array<string,mixed> $input   Posted form.
	 * @return array<string,string>
	 */
	public function save( Product $product, array $input ): array {
		return array();
	}

	/**
	 * Saves the warehouses and locations, then recomputes the shop quantities.
	 *
	 * @param Product             $product Saved product.
	 * @param array<string,mixed> $input   Posted form.
	 * @return array<string,string>
	 */
	public function after_save( Product $product, array $input ): array {
		if ( empty( $input['wpl_shown'] ) || '1' !== $this->config->get( 'BS_ADVANCED_STOCK_MANAGEMENT', '0' ) ) {
			return array();
		}
		global $wpdb;
		list( $manager, $stock ) = StockManagementPage::services( $this->config );
		$posted                  = (array) ( $input['wpl'] ?? array() );
		$combinations            = ( new StockReports( $wpdb ) )->combinations( $product->id() );
		$kept                    = true;
		foreach ( array_keys( Warehouse::options( 'name' ) ) as $warehouse_id ) {
			foreach ( array() === $combinations ? array( 0 ) : array_keys( $combinations ) as $combination ) {
				$row      = (array) ( $posted[ $warehouse_id ][ $combination ] ?? array() );
				$location = empty( $row['on'] ) ? null : sanitize_text_field( (string) ( $row['location'] ?? '' ) );
				$kept     = $manager->set_location( $product->id(), (int) $combination, (int) $warehouse_id, $location ) && $kept;
			}
		}
		$stock->synchronize( $product->id() );

		return $kept ? array() : array( 'wpl' => __( 'A warehouse that still holds some of this product stays ticked. Remove or move its stock first (Stock → Stock Management).', 'bs-store' ) );
	}
}
