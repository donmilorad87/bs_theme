<?php
/**
 * Product editor, Prices tab: cost and retail price, tax, eco-tax, unit price, the product's specific prices and their priority.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Admin\Pages\ProductTabs;

use BlazingSun\Store\Admin\Pages\ProductFields;
use BlazingSun\Store\Admin\Pages\ProductPage;
use BlazingSun\Store\Model\Association;
use BlazingSun\Store\Model\Attribute;
use BlazingSun\Store\Model\Combination;
use BlazingSun\Store\Model\Country;
use BlazingSun\Store\Model\Currency;
use BlazingSun\Store\Model\Customer;
use BlazingSun\Store\Model\Group;
use BlazingSun\Store\Model\Product;
use BlazingSun\Store\Model\Shop;
use BlazingSun\Store\Model\SpecificPrice;
use BlazingSun\Store\Model\TaxRulesGroup;
use BlazingSun\Store\Service\Configuration;
use BlazingSun\Store\Service\PriceService;
use BlazingSun\Store\Service\SpecificPriceResolver;
use wpdb;

/**
 * Specific prices are added (sp_add + sp_new[…]) and deleted (sp_delete[]) with the product's Save; prices written by a
 * catalog price rule are listed but only change with their rule.
 */
final class PricesTab implements TabInterface {

	/** The four fields of a priority order, in the store default order. */
	private const PRIORITY_FIELDS = array( 'id_shop', 'id_currency', 'id_country', 'id_group' );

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
		return 'prices';
	}

	/**
	 * Tab title.
	 */
	public function title(): string {
		return __( 'Prices', 'bs-store' );
	}

	/**
	 * Place in the tab bar.
	 */
	public function position(): int {
		return 20;
	}

	/**
	 * Prints the fields.
	 *
	 * @param Product $product Product being edited.
	 */
	public function render( Product $product ): void {
		$prices = new PriceService( self::db(), $this->config );
		$rates  = array( 0 => 0.0 );
		foreach ( array_keys( TaxRulesGroup::options( 'name' ) ) as $id ) {
			$rates[ $id ] = $prices->tax_rate( (int) $id );
		}
		$plugin_file = dirname( __DIR__, 4 ) . '/bs-store.php';
		$version     = (string) get_file_data( $plugin_file, array( 'Version' => 'Version' ) )['Version'];
		wp_enqueue_script( 'bs-store-product-prices', plugins_url( 'assets/js/admin/product-prices.js', $plugin_file ), array(), $version, true );

		$ecotax = $this->ecotax_on() ? $prices->tax_rate( (int) $this->config->get( 'BS_ECOTAX_TAX_RULES_GROUP_ID', '0' ) ) : 0.0;
		$this->render_prices( $product, $rates, $ecotax );
		$this->render_preview( $product, $prices );
		$this->render_specific_prices( $product );
		$this->render_new_specific_price( $product );
		$this->render_priority( $product );
	}

	/**
	 * Reads the price columns.
	 *
	 * @param Product             $product Product being edited.
	 * @param array<string,mixed> $input   Posted form.
	 * @return array<string,string>
	 */
	public function save( Product $product, array $input ): array {
		$errors = array();
		foreach ( self::money_labels( $this->ecotax_on() ) as $field => $label ) {
			$value = ProductFields::decimal( $input[ $field ] ?? '' );
			if ( null === $value ) {
				/* translators: %s: field label. */
				$errors[ $field ] = sprintf( __( '%s must be a number of 0 or more.', 'bs-store' ), $label );
				continue;
			}
			$product->set( $field, round( $value, 6 ) );
		}
		$tax = absint( $input['id_tax_rules_group'] ?? 0 );
		if ( 0 !== $tax && ! array_key_exists( $tax, TaxRulesGroup::options( 'name' ) ) ) {
			$errors['id_tax_rules_group'] = __( 'Choose a tax rule from the list.', 'bs-store' );
		}
		$product->set( 'id_tax_rules_group', $tax );
		$unit_price = ProductFields::decimal( $input['unit_price'] ?? '' );
		if ( null === $unit_price ) {
			$errors['unit_price'] = __( 'The unit price must be a number of 0 or more.', 'bs-store' );
		}
		// thirty bees stores the ratio price / unit price, so the unit price follows later price changes.
		$product->set( 'unit_price_ratio', null !== $unit_price && $unit_price > 0 ? round( (float) $product->get( 'price' ) / $unit_price, 6 ) : 0 );
		$product->set( 'unity', sanitize_text_field( (string) ( $input['unity'] ?? '' ) ) );
		$product->set( 'on_sale', '1' === (string) ( $input['on_sale'] ?? '' ) ? 1 : 0 );
		if ( ! empty( $input['sp_add'] ) ) {
			$errors += self::new_specific_price( (array) ( $input['sp_new'] ?? array() ), 0 )['errors'];
		}

		return $errors + ProductPage::column_errors( $product, array( 'unity' => __( 'Unit', 'bs-store' ) ) );
	}

	/**
	 * Adds and deletes specific prices and saves the priority order.
	 *
	 * @param Product             $product Saved product.
	 * @param array<string,mixed> $input   Posted form.
	 * @return array<string,string>
	 */
	public function after_save( Product $product, array $input ): array {
		$errors = array();
		$db     = self::db();
		foreach ( array_slice( array_map( 'absint', (array) ( $input['sp_delete'] ?? array() ) ), 0, 500 ) as $id ) {
			// Only the product's own rows typed in by hand; a rule's rows change with the rule.
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- custom table.
			if ( false === $db->query( $db->prepare( 'DELETE FROM %i WHERE id_specific_price = %d AND id_product = %d AND id_specific_price_rule = 0', SpecificPrice::table(), $id, $product->id() ) ) ) {
				$errors['sp_delete'] = __( 'A specific price could not be deleted. Try again.', 'bs-store' );
			}
		}
		if ( ! empty( $input['sp_add'] ) ) {
			$new = self::new_specific_price( (array) ( $input['sp_new'] ?? array() ), $product->id() );
			if ( null === $new['row'] || ! ( new SpecificPrice( $new['row'] ) )->save() ) {
				$errors['sp_new'] = __( 'The specific price could not be added. Try again.', 'bs-store' );
			}
		}
		if ( ! $this->save_priority( $product->id(), $input ) ) {
			$errors['sp_priority'] = __( 'The priority order could not be saved. Try again.', 'bs-store' );
		}

		return $errors;
	}

	/**
	 * A specific price row from the "add" fields, or the reasons it is refused.
	 *
	 * @param array<string,mixed> $posted     sp_new fields, unslashed.
	 * @param int                 $id_product Product (0 while only checking).
	 * @return array{row:array<string,int|float|string>|null,errors:array<string,string>}
	 */
	public static function new_specific_price( array $posted, int $id_product ): array {
		$errors = array();
		$row    = array( 'id_product' => $id_product );
		foreach ( array( 'id_shop', 'id_currency', 'id_country', 'id_group', 'id_customer', 'id_product_attribute' ) as $field ) {
			$row[ $field ] = absint( $posted[ $field ] ?? 0 );
		}
		$row['from_quantity']  = max( 1, absint( $posted['from_quantity'] ?? 1 ) );
		$row['reduction_type'] = 'amount' === ( $posted['reduction_type'] ?? '' ) ? 'amount' : 'percentage';
		$row['reduction_tax']  = '0' === (string) ( $posted['reduction_tax'] ?? '1' ) ? 0 : 1;
		$price                 = ProductFields::decimal( $posted['price'] ?? '' );
		$reduction             = ProductFields::decimal( $posted['reduction'] ?? '' );
		$row['price']          = empty( $posted['leave_base_price'] ) ? (float) $price : -1.0;
		if ( null === $price && empty( $posted['leave_base_price'] ) ) {
			$errors['sp_price'] = __( 'The specific price must be a number of 0 or more.', 'bs-store' );
		}
		if ( null === $reduction || ( 'percentage' === $row['reduction_type'] && $reduction > 100 ) ) {
			$errors['sp_reduction'] = __( 'The discount must be a number of 0 or more, and at most 100 for a percentage.', 'bs-store' );
		}
		$row['reduction'] = 'percentage' === $row['reduction_type'] ? round( (float) $reduction / 100, 6 ) : (float) $reduction;
		if ( $row['price'] < 0 && 0.0 === (float) $reduction ) {
			$errors['sp_reduction'] = __( 'Give the specific price a fixed price, a discount, or both.', 'bs-store' );
		}
		foreach ( array( 'from', 'to' ) as $field ) {
			$date          = str_replace( 'T', ' ', sanitize_text_field( (string) ( $posted[ $field ] ?? '' ) ) );
			$row[ $field ] = $date;
			if ( '' !== $date && 1 !== preg_match( '/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}(:\d{2})?$/', $date ) ) {
				$errors[ 'sp_' . $field ] = __( 'Enter dates as shown by the date picker.', 'bs-store' );
			}
		}
		if ( '' !== $row['from'] && '' !== $row['to'] && $row['to'] < $row['from'] ) {
			$errors['sp_to'] = __( 'The end of the period must come after its start.', 'bs-store' );
		}

		return array(
			'row'    => array() === $errors ? $row : null,
			'errors' => $errors,
		);
	}

	/**
	 * Priority order from the four posted selects; a field chosen twice keeps its first place, missing ones go last.
	 *
	 * @param array<string,mixed> $input Posted form.
	 */
	public static function posted_priority( array $input ): string {
		$chosen = array_values( array_intersect( array_map( 'strval', (array) ( $input['sp_priority'] ?? array() ) ), self::PRIORITY_FIELDS ) );

		return implode( ';', array_unique( array_merge( $chosen, self::PRIORITY_FIELDS ) ) );
	}

	/**
	 * Prints price, tax, eco-tax and unit price fields.
	 *
	 * @param Product          $product Product.
	 * @param array<int,float> $rates   Tax rules group => rate for the default country.
	 * @param float            $ecotax  Tax rate of the eco-tax for the default country.
	 */
	private function render_prices( Product $product, array $rates, float $ecotax ): void {
		$old   = static fn( string $field ) => ProductPage::old( $field, $product->get( $field ) );
		$ratio = (float) $product->get( 'unit_price_ratio' );
		$unit  = $ratio > 0 ? round( (float) $product->get( 'price' ) / $ratio, 6 ) : 0;
		printf( '<table class="form-table" role="presentation" data-bs-store-prices data-bs-store-tax-rates="%1$s" data-bs-store-ecotax-rate="%2$s">', esc_attr( (string) wp_json_encode( $rates ) ), esc_attr( (string) $ecotax ) );
		ProductFields::text( __( 'Cost price (without tax)', 'bs-store' ), 'wholesale_price', $old( 'wholesale_price' ), __( 'What you pay the supplier. Customers do not see it.', 'bs-store' ), 'small-text' );
		ProductFields::text( __( 'Retail price without tax', 'bs-store' ), 'price', $old( 'price' ), '', 'small-text' );
		ProductFields::select( __( 'Tax rule', 'bs-store' ), 'id_tax_rules_group', array( 0 => __( 'No tax', 'bs-store' ) ) + TaxRulesGroup::options( 'name' ), $old( 'id_tax_rules_group' ), __( 'The rate shown here is the one of the default country.', 'bs-store' ) );
		if ( $this->ecotax_on() ) {
			ProductFields::text( __( 'Eco-tax without tax', 'bs-store' ), 'ecotax', $old( 'ecotax' ), __( 'Recycling fee added on top of the retail price, with the eco-tax rule\'s own tax.', 'bs-store' ), 'small-text' );
		}
		ProductFields::text( __( 'Retail price with tax', 'bs-store' ), 'price_incl', '', __( 'Worked out from the price without tax; you can type here instead.', 'bs-store' ), 'small-text' );
		ProductFields::text( __( 'Unit price without tax', 'bs-store' ), 'unit_price', ProductPage::old( 'unit_price', (string) $unit ), __( 'Price per unit of measure, for example per kg. 0 hides it.', 'bs-store' ), 'small-text' );
		ProductFields::text( __( 'Unit', 'bs-store' ), 'unity', $old( 'unity' ), __( 'For example kg, litre or 100 g.', 'bs-store' ) );
		ProductFields::checkbox( __( 'Show an "On sale" sticker', 'bs-store' ), 'on_sale', $old( 'on_sale' ), __( 'Also shown on the product list.', 'bs-store' ) );
		echo '</table>';
	}

	/**
	 * Prints what a visitor pays now (saved values).
	 *
	 * @param Product      $product Product.
	 * @param PriceService $prices  Prices.
	 */
	private function render_preview( Product $product, PriceService $prices ): void {
		$result = $prices->price( $product->id() );
		echo '<h3>' . esc_html__( 'Final price', 'bs-store' ) . '</h3><p>';
		echo esc_html(
			sprintf(
				/* translators: 1: price with tax, 2: price without tax. */
				__( 'A visitor in the default country pays %1$s with tax (%2$s without tax), after every discount that applies today. Save to update.', 'bs-store' ),
				$prices->format( $result->price_incl ),
				$prices->format( $result->price_excl )
			)
		);
		echo '</p>';
	}

	/**
	 * Prints the product's specific prices with a delete box for each.
	 *
	 * @param Product $product Product.
	 */
	private function render_specific_prices( Product $product ): void {
		$rows   = SpecificPrice::paginate(
			array(
				'where'    => array( 'id_product' => $product->id() ),
				'per_page' => 500,
			)
		)['rows'];
		$labels = $this->labels( $product );
		echo '<h3>' . esc_html__( 'Specific prices', 'bs-store' ) . '</h3>';
		echo '<p class="description">' . esc_html__( 'A different price or a discount for some customers, a period or a quantity.', 'bs-store' ) . '</p>';
		echo '<table class="widefat striped"><thead><tr>';
		foreach ( array( __( 'For', 'bs-store' ), __( 'Price', 'bs-store' ), __( 'Discount', 'bs-store' ), __( 'Period', 'bs-store' ), __( 'From quantity', 'bs-store' ), __( 'Delete', 'bs-store' ) ) as $heading ) {
			echo '<th scope="col">' . esc_html( $heading ) . '</th>';
		}
		echo '</tr></thead><tbody>';
		if ( array() === $rows ) {
			echo '<tr><td colspan="6">' . esc_html__( 'None yet.', 'bs-store' ) . '</td></tr>';
		}
		foreach ( $rows as $row ) {
			$this->render_specific_price_row( $row, $labels );
		}
		echo '</tbody></table>';
	}

	/**
	 * One row of the specific price table.
	 *
	 * @param SpecificPrice                       $row    Specific price.
	 * @param array<string,array<int,string>>     $labels Field => id => label.
	 */
	private function render_specific_price_row( SpecificPrice $row, array $labels ): void {
		$for = array();
		foreach ( $labels as $field => $options ) {
			$id = (int) $row->get( $field );
			if ( $id > 0 ) {
				$for[] = $options[ $id ] ?? '#' . $id;
			}
		}
		$dates = array();
		foreach ( array( 'from', 'to' ) as $field ) {
			$date            = (string) $row->get( $field );
			$dates[ $field ] = '' === $date || str_starts_with( $date, '0000' ) ? '…' : substr( $date, 0, 16 );
		}
		$discount = 'percentage' === $row->get( 'reduction_type' ) ? ( (float) $row->get( 'reduction' ) * 100 ) . ' %' : (string) (float) $row->get( 'reduction' );
		echo '<tr><td>' . esc_html( array() === $for ? __( 'Everyone', 'bs-store' ) : implode( ', ', $for ) ) . '</td>';
		echo '<td>' . esc_html( (float) $row->get( 'price' ) < 0 ? __( 'Product price', 'bs-store' ) : (string) (float) $row->get( 'price' ) ) . '</td>';
		echo '<td>' . esc_html( $discount ) . '</td><td>' . esc_html( $dates['from'] . ' – ' . $dates['to'] ) . '</td>';
		echo '<td>' . esc_html( (string) $row->get( 'from_quantity' ) ) . '</td><td>';
		if ( (int) $row->get( 'id_specific_price_rule' ) > 0 ) {
			echo esc_html__( 'From a catalog price rule', 'bs-store' );
		} else {
			/* translators: %d: specific price id. */
			printf( '<label><input type="checkbox" name="sp_delete[]" value="%1$d"> <span class="screen-reader-text">%2$s</span></label>', (int) $row->id(), esc_html( sprintf( __( 'Delete specific price %d', 'bs-store' ), $row->id() ) ) );
		}
		echo '</td></tr>';
	}

	/**
	 * Prints the fields of a new specific price.
	 *
	 * @param Product $product Product.
	 */
	private function render_new_specific_price( Product $product ): void {
		$new    = (array) ProductPage::old( 'sp_new', array() );
		$value  = static fn( string $field, string $fallback = '' ): string => is_scalar( $new[ $field ] ?? null ) ? (string) $new[ $field ] : $fallback;
		$labels = $this->labels( $product );
		echo '<h3>' . esc_html__( 'Add a specific price', 'bs-store' ) . '</h3><table class="form-table" role="presentation">';
		ProductFields::checkbox( __( 'Add this specific price when saving', 'bs-store' ), 'sp_add', ProductPage::old( 'sp_add', '' ) );
		$empty = array(
			'id_shop'              => __( 'All shops', 'bs-store' ),
			'id_currency'          => __( 'All currencies', 'bs-store' ),
			'id_country'           => __( 'All countries', 'bs-store' ),
			'id_group'             => __( 'All groups', 'bs-store' ),
			'id_customer'          => __( 'All customers', 'bs-store' ),
			'id_product_attribute' => __( 'All combinations', 'bs-store' ),
		);
		$names = array(
			'id_shop'              => __( 'Shop', 'bs-store' ),
			'id_currency'          => __( 'Currency', 'bs-store' ),
			'id_country'           => __( 'Country', 'bs-store' ),
			'id_group'             => __( 'Customer group', 'bs-store' ),
			'id_customer'          => __( 'Customer', 'bs-store' ),
			'id_product_attribute' => __( 'Combination', 'bs-store' ),
		);
		foreach ( $labels as $field => $options ) {
			ProductFields::select( $names[ $field ], 'sp_new[' . $field . ']', array( 0 => $empty[ $field ] ) + $options, $value( $field, '0' ) );
		}
		ProductFields::text( __( 'From quantity', 'bs-store' ), 'sp_new[from_quantity]', $value( 'from_quantity', '1' ), '', 'small-text' );
		ProductFields::text( __( 'From (YYYY-MM-DD HH:MM)', 'bs-store' ), 'sp_new[from]', $value( 'from' ), __( 'Leave empty to start now.', 'bs-store' ) );
		ProductFields::text( __( 'To (YYYY-MM-DD HH:MM)', 'bs-store' ), 'sp_new[to]', $value( 'to' ), __( 'Leave empty for no end.', 'bs-store' ) );
		ProductFields::checkbox( __( 'Keep the product price', 'bs-store' ), 'sp_new[leave_base_price]', $value( 'leave_base_price', array() === $new ? '1' : '' ) );
		ProductFields::text( __( 'Fixed price without tax', 'bs-store' ), 'sp_new[price]', $value( 'price' ), __( 'Used when "Keep the product price" is not ticked.', 'bs-store' ), 'small-text' );
		ProductFields::select(
			__( 'Discount type', 'bs-store' ),
			'sp_new[reduction_type]',
			array(
				'percentage' => __( 'Percentage', 'bs-store' ),
				'amount'     => __( 'Amount', 'bs-store' ),
			),
			$value( 'reduction_type', 'percentage' )
		);
		ProductFields::text( __( 'Discount', 'bs-store' ), 'sp_new[reduction]', $value( 'reduction', '0' ), __( 'A percentage (10 = 10 %) or an amount.', 'bs-store' ), 'small-text' );
		ProductFields::select(
			__( 'Discount amount', 'bs-store' ),
			'sp_new[reduction_tax]',
			array(
				1 => __( 'Includes tax', 'bs-store' ),
				0 => __( 'Without tax', 'bs-store' ),
			),
			$value( 'reduction_tax', '1' ),
			__( 'Only used for an amount.', 'bs-store' )
		);
		echo '</table>';
	}

	/**
	 * Prints the priority order selects.
	 *
	 * @param Product $product Product.
	 */
	private function render_priority( Product $product ): void {
		$db    = self::db();
		$table = $db->prefix . 'bs_store_specific_price_priority';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- custom table; the editor must show the saved value.
		$own     = (string) $db->get_var( $db->prepare( 'SELECT priority FROM %i WHERE id_product = %d', $table, $product->id() ) );
		$current = array_values( array_intersect( SpecificPriceResolver::priorities( '' !== $own ? $own : (string) $this->config->get( 'BS_SPECIFIC_PRICE_PRIORITIES', SpecificPriceResolver::DEFAULT_PRIORITIES ) ), self::PRIORITY_FIELDS ) );
		$names   = array(
			'id_shop'     => __( 'Shop', 'bs-store' ),
			'id_currency' => __( 'Currency', 'bs-store' ),
			'id_country'  => __( 'Country', 'bs-store' ),
			'id_group'    => __( 'Customer group', 'bs-store' ),
		);
		echo '<h3>' . esc_html__( 'Priority of specific prices', 'bs-store' ) . '</h3>';
		echo '<p class="description">' . esc_html__( 'When several specific prices fit a customer, the one matching the field listed first wins.', 'bs-store' ) . '</p><table class="form-table" role="presentation">';
		foreach ( $current as $index => $field ) {
			/* translators: %d: place in the priority order. */
			ProductFields::select( sprintf( __( 'Priority %d', 'bs-store' ), $index + 1 ), 'sp_priority[' . $index . ']', $names, (string) ( ( (array) ProductPage::old( 'sp_priority', array() ) )[ $index ] ?? $field ) );
		}
		ProductFields::checkbox( __( 'Use this order for every product', 'bs-store' ), 'sp_priority_all', ProductPage::old( 'sp_priority_all', '' ) );
		echo '</table>';
	}

	/**
	 * Saves the priority order: for every product (the store setting, product orders removed) or for this product only.
	 *
	 * @param int                 $id_product Product.
	 * @param array<string,mixed> $input      Posted form.
	 */
	private function save_priority( int $id_product, array $input ): bool {
		if ( ! isset( $input['sp_priority'] ) ) {
			return true;
		}
		$db       = self::db();
		$table    = $db->prefix . 'bs_store_specific_price_priority';
		$priority = self::posted_priority( $input );
		$store    = implode( ';', array_values( array_intersect( SpecificPriceResolver::priorities( (string) $this->config->get( 'BS_SPECIFIC_PRICE_PRIORITIES', SpecificPriceResolver::DEFAULT_PRIORITIES ) ), self::PRIORITY_FIELDS ) ) );
		// phpcs:disable WordPress.DB.DirectDatabaseQuery -- custom table.
		if ( ! empty( $input['sp_priority_all'] ) ) {
			return $this->config->set( 'BS_SPECIFIC_PRICE_PRIORITIES', $priority ) && false !== $db->query( $db->prepare( 'DELETE FROM %i', $table ) );
		}
		if ( $priority === $store ) {
			return false !== $db->delete( $table, array( 'id_product' => $id_product ), array( '%d' ) );
		}
		$done = false !== $db->query( $db->prepare( 'INSERT INTO %i (id_product, priority) VALUES (%d, %s) ON DUPLICATE KEY UPDATE priority = VALUES(priority)', $table, $id_product, $priority ) );
		// phpcs:enable

		return $done;
	}

	/**
	 * Labels of the ids a specific price can be limited to.
	 *
	 * @param Product $product Product.
	 * @return array<string,array<int,string>> Field => id => label.
	 */
	private function labels( Product $product ): array {
		$attributes   = Attribute::options( 'name' );
		$combinations = array();
		$rows         = Combination::paginate(
			array(
				'where'    => array( 'id_product' => $product->id() ),
				'per_page' => 500,
			)
		)['rows'];
		foreach ( $rows as $combination ) {
			$names                              = array_map( static fn( int $id ): string => $attributes[ $id ] ?? '#' . $id, Association::ids( 'product_attribute_combination', 'id_product_attribute', $combination->id(), 'id_attribute' ) );
			$combinations[ $combination->id() ] = implode( ', ', $names ) . ( '' !== (string) $combination->get( 'reference' ) ? ' (' . $combination->get( 'reference' ) . ')' : '' );
		}

		return array(
			'id_shop'              => Shop::options( 'name' ),
			'id_currency'          => Currency::options( 'name' ),
			'id_country'           => Country::options( 'name' ),
			'id_group'             => Group::options( 'name' ),
			// shortcut: every customer in one list (up to 5 000, see ObjectModel::options); switch to a search box for bigger shops.
			'id_customer'          => Customer::options( 'email' ),
			'id_product_attribute' => $combinations,
		);
	}

	/**
	 * Money columns of the tab with their labels.
	 *
	 * @param bool $ecotax Whether eco-tax is in use.
	 * @return array<string,string>
	 */
	private static function money_labels( bool $ecotax ): array {
		return array(
			'wholesale_price' => __( 'Cost price', 'bs-store' ),
			'price'           => __( 'Retail price', 'bs-store' ),
		) + ( $ecotax ? array( 'ecotax' => __( 'Eco-tax', 'bs-store' ) ) : array() );
	}

	/**
	 * Whether the store uses eco-tax.
	 */
	private function ecotax_on(): bool {
		return '1' === $this->config->get( 'BS_USE_ECOTAX', '0' );
	}

	/**
	 * WordPress database object.
	 */
	private static function db(): wpdb {
		global $wpdb;

		return $wpdb;
	}
}
