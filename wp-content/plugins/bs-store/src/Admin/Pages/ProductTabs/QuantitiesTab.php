<?php
/**
 * Product editor, Quantities tab: quantity per product or per combination, warehouses or manual quantities,
 * what happens when it is out of stock, minimum quantity and availability texts.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Admin\Pages\ProductTabs;

use BlazingSun\Store\Admin\Pages\ProductFields;
use BlazingSun\Store\Admin\Pages\ProductPage;
use BlazingSun\Store\Admin\Pages\StockManagementPage;
use BlazingSun\Store\Model\Product;
use BlazingSun\Store\Service\Configuration;
use BlazingSun\Store\Service\StockReports;
use BlazingSun\Store\Service\StockService;

/**
 * Quantities are kept by StockService (stock_available), not in the product row.
 */
final class QuantitiesTab implements TabInterface {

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
		return 'quantities';
	}

	/**
	 * Tab title.
	 */
	public function title(): string {
		return __( 'Quantities', 'bs-store' );
	}

	/**
	 * Place in the tab bar.
	 */
	public function position(): int {
		return 70;
	}

	/**
	 * Prints the fields.
	 *
	 * @param Product $product Product being edited.
	 */
	public function render( Product $product ): void {
		list( , $stock ) = StockManagementPage::services( $this->config );
		$id              = $product->id();
		$depends         = $stock->depends_on_stock( $id );
		echo '<table class="form-table" role="presentation">';
		if ( $this->advanced() ) {
			ProductFields::checkbox( __( 'I want to use the advanced stock management system for this product', 'bs-store' ), 'advanced_stock_management', ProductPage::old( 'advanced_stock_management', $product->get( 'advanced_stock_management' ) ), __( 'Stock is then kept per warehouse (see the Warehouses tab and Stock → Stock Management).', 'bs-store' ) );
			ProductFields::select(
				__( 'Available quantities', 'bs-store' ),
				'depends_on_stock',
				array(
					1 => __( 'Available quantities are based on stock in warehouses', 'bs-store' ),
					0 => __( 'I want to specify available quantities manually', 'bs-store' ),
				),
				ProductPage::old( 'depends_on_stock', $depends ? 1 : 0 ),
				__( 'Warehouse stock applies only when the advanced stock management box above is ticked.', 'bs-store' )
			);
		}
		$this->render_quantities( $stock, $id, $depends );
		ProductFields::text( __( 'Minimum quantity', 'bs-store' ), 'minimal_quantity', ProductPage::old( 'minimal_quantity', $product->get( 'minimal_quantity' ) ), __( 'The smallest quantity a customer can buy.', 'bs-store' ), 'small-text' );
		ProductFields::select(
			__( 'When out of stock', 'bs-store' ),
			'out_of_stock',
			array(
				StockService::OUT_OF_STOCK_DENY    => __( 'Deny orders', 'bs-store' ),
				StockService::OUT_OF_STOCK_ALLOW   => __( 'Allow orders', 'bs-store' ),
				StockService::OUT_OF_STOCK_DEFAULT => '1' === $this->config->get( 'BS_ORDER_OUT_OF_STOCK', '0' ) ? __( 'Store default (allow orders)', 'bs-store' ) : __( 'Store default (deny orders)', 'bs-store' ),
			),
			ProductPage::old( 'out_of_stock', 0 === $id ? StockService::OUT_OF_STOCK_DEFAULT : $stock->out_of_stock_policy( $id ) )
		);
		ProductFields::text( __( 'Text when in stock', 'bs-store' ), 'available_now', ProductPage::old( 'available_now', $product->get( 'available_now' ) ), __( 'Leave empty for the store default.', 'bs-store' ) );
		ProductFields::text( __( 'Text when back-ordering is allowed', 'bs-store' ), 'available_later', ProductPage::old( 'available_later', $product->get( 'available_later' ) ), __( 'Shown when the product is out of stock but can still be ordered.', 'bs-store' ) );
		$date = substr( (string) ProductPage::old( 'available_date', $product->get( 'available_date' ) ), 0, 10 );
		ProductFields::text( __( 'Availability date', 'bs-store' ), 'available_date', '0000-00-00' === $date ? '' : $date, __( 'When an out-of-stock product will be back, as YYYY-MM-DD. Leave empty if unknown.', 'bs-store' ) );
		echo '</table>';
	}

	/**
	 * Reads the product columns of the tab.
	 *
	 * @param Product             $product Product being edited.
	 * @param array<string,mixed> $input   Posted form.
	 * @return array<string,string>
	 */
	public function save( Product $product, array $input ): array {
		$errors  = array();
		$minimum = filter_var( $input['minimal_quantity'] ?? '1', FILTER_VALIDATE_INT, array( 'options' => array( 'min_range' => 1 ) ) );
		if ( false === $minimum ) {
			$errors['minimal_quantity'] = __( 'The minimum quantity must be a whole number of 1 or more.', 'bs-store' );
		} else {
			$product->set( 'minimal_quantity', $minimum );
		}
		$date = sanitize_text_field( (string) ( $input['available_date'] ?? '' ) );
		if ( '' !== $date && 1 !== preg_match( '/^\d{4}-\d{2}-\d{2}$/', $date ) ) {
			$errors['available_date'] = __( 'Write the availability date as YYYY-MM-DD, or leave it empty.', 'bs-store' );
		} else {
			$product->set( 'available_date', $date );
		}
		$policy = absint( $input['out_of_stock'] ?? StockService::OUT_OF_STOCK_DEFAULT );
		$product->set( 'out_of_stock', $policy <= StockService::OUT_OF_STOCK_DEFAULT ? $policy : StockService::OUT_OF_STOCK_DEFAULT );
		foreach ( array( 'available_now', 'available_later' ) as $field ) {
			$product->set( $field, sanitize_text_field( (string) ( $input[ $field ] ?? '' ) ) );
		}
		if ( $this->advanced() ) {
			$product->set( 'advanced_stock_management', empty( $input['advanced_stock_management'] ) ? 0 : 1 );
		}
		foreach ( (array) ( $input['stock_quantity'] ?? array() ) as $quantity ) {
			if ( false === filter_var( $quantity, FILTER_VALIDATE_INT ) ) {
				$errors['stock_quantity'] = __( 'Quantities must be whole numbers.', 'bs-store' );
			}
		}

		return $errors;
	}

	/**
	 * Writes the stock settings and the quantities typed in.
	 *
	 * @param Product             $product Saved product.
	 * @param array<string,mixed> $input   Posted form.
	 * @return array<string,string>
	 */
	public function after_save( Product $product, array $input ): array {
		list( , $stock ) = StockManagementPage::services( $this->config );
		$id              = $product->id();
		$depends         = $this->advanced() && 1 === (int) $product->get( 'advanced_stock_management' ) && '1' === (string) ( $input['depends_on_stock'] ?? '0' );
		$done            = $stock->set_out_of_stock( $id, (int) $product->get( 'out_of_stock' ) );
		$done            = $stock->set_depends_on_stock( $id, $depends ) && $done;
		if ( ! $depends ) {
			foreach ( (array) ( $input['stock_quantity'] ?? array() ) as $combination => $quantity ) {
				$done = $stock->set_quantity( $id, absint( $combination ), (int) $quantity ) && $done;
			}
		}

		return $done ? array() : array( 'stock_quantity' => __( 'The quantities could not be saved. Try again.', 'bs-store' ) );
	}

	/**
	 * Quantity fields: one for a product without combinations, one per combination otherwise; read-only while they come from the warehouses.
	 *
	 * @param StockService $stock   Shop quantities.
	 * @param int          $id      Product.
	 * @param bool         $depends Whether the quantities come from the warehouses.
	 */
	private function render_quantities( StockService $stock, int $id, bool $depends ): void {
		global $wpdb;
		$combinations = ( new StockReports( $wpdb ) )->combinations( $id );
		$rows         = array() === $combinations ? array( 0 => __( 'Quantity', 'bs-store' ) ) : $combinations;
		$old          = (array) ProductPage::old( 'stock_quantity', array() );
		echo '<tr><th scope="row">' . esc_html__( 'Available quantities', 'bs-store' ) . '</th><td><fieldset aria-describedby="bs-store-product-stock-quantity-help"><legend class="screen-reader-text">' . esc_html__( 'Available quantities', 'bs-store' ) . '</legend>';
		foreach ( $rows as $combination => $label ) {
			$field = 'stock_quantity[' . $combination . ']';
			printf(
				'<label for="%1$s">%2$s</label> <input type="number" step="1" class="small-text" id="%1$s" name="%3$s" value="%4$s"%5$s><br>',
				esc_attr( ProductFields::id( $field ) ),
				esc_html( $label ),
				esc_attr( $field ),
				esc_attr( (string) ( $old[ $combination ] ?? $stock->quantity( $id, $combination ) ) ),
				$depends ? ' readonly' : ''
			);
		}
		$help = $depends ? __( 'Counted from the warehouses: usable stock, minus customer orders not shipped, plus supply orders on the way.', 'bs-store' ) : __( 'Quantity you can sell now. With combinations, the product total is the sum of its combinations.', 'bs-store' );
		echo '</fieldset><p class="description" id="bs-store-product-stock-quantity-help">' . esc_html( $help ) . '</p></td></tr>';
	}

	/**
	 * Whether advanced stock management is on for the store.
	 */
	private function advanced(): bool {
		return '1' === $this->config->get( 'BS_ADVANCED_STOCK_MANAGEMENT', '0' );
	}
}
