<?php
/**
 * Product prices for the rest of the store: loads what PriceCalculator needs and calls it.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Service;

use BlazingSun\Store\Model\Customer;
use wpdb;

/**
 * Keep one instance per request: rows read once are kept for the rest of it.
 *
 * Usage: $prices->price( $id_product )->price() is what the visitor pays for one unit, in the default currency.
 * A cart or an order builds its own PriceContext (customer, address, currency, cart) and passes it.
 */
final class PriceService {

	/**
	 * Rows read in this request, by kind and key.
	 *
	 * @var array<string,array<string,mixed>>
	 */
	private array $cache = array();

	/**
	 * Context built from the settings, made on first use.
	 *
	 * @var PriceContext|null
	 */
	private ?PriceContext $default_context = null;

	/**
	 * Constructor.
	 *
	 * @param wpdb          $db         WordPress database object.
	 * @param Configuration $config     Store settings of the current shop.
	 * @param int           $id_shop    Current shop.
	 * @param PriceCalculator $calculator Calculator.
	 */
	public function __construct(
		private readonly wpdb $db,
		private readonly Configuration $config,
		private readonly int $id_shop = 1,
		private readonly PriceCalculator $calculator = new PriceCalculator()
	) {}

	/**
	 * Price of one unit of a product.
	 *
	 * @param int               $id_product           Product.
	 * @param int               $id_product_attribute Combination; 0 = the product's default combination, if it has one.
	 * @param int               $quantity             Quantity bought (for quantity discounts).
	 * @param PriceContext|null $context              Context; null = default country and currency, the visitor's group.
	 */
	public function price( int $id_product, int $id_product_attribute = 0, int $quantity = 1, ?PriceContext $context = null ): PriceResult {
		$context = $context ?? $this->default_context();
		$product = $this->product( $id_product );
		if ( null === $product ) {
			self::log( 'Price asked for missing product ' . $id_product . '.' );
			return new PriceResult( 0.0, 0.0, 0.0, 0.0, 0.0, 0.0, null, 0.0, 0.0, 0.0, 0.0, 0.0, $context->price_display_method );
		}
		$product['tax_rate']                = $this->tax_rate( (int) $product['id_tax_rules_group'], $context );
		$product['ecotax_tax_rate']         = $context->use_ecotax ? $this->tax_rate( (int) $this->config->get( 'BS_ECOTAX_TAX_RULES_GROUP_ID', '0' ), $context ) : 0.0;
		$product['specific_price_priority'] = $this->priority( $id_product );
		$product['category_reduction']      = $this->category_reduction( $id_product, $context->id_group );

		return $this->calculator->calculate(
			$product,
			$this->combination( $id_product, $id_product_attribute ),
			$this->specific_prices( $id_product ),
			$quantity,
			$context
		);
	}

	/**
	 * Quantity discount steps of a product for the product page table.
	 *
	 * @param int               $id_product           Product.
	 * @param int|null          $id_product_attribute Combination; null for every combination.
	 * @param PriceContext|null $context              Context; null = the default one.
	 * @return array<int,array<string,mixed>>
	 */
	public function quantity_discounts( int $id_product, ?int $id_product_attribute = null, ?PriceContext $context = null ): array {
		return ( new SpecificPriceResolver() )->quantity_discounts( $this->specific_prices( $id_product ), $id_product, $id_product_attribute, $context ?? $this->default_context(), $this->priority( $id_product ) );
	}

	/**
	 * Tax rate of a product for the context's address, in percent.
	 *
	 * @param int               $id_product Product.
	 * @param PriceContext|null $context    Context; null = the default one.
	 */
	public function product_tax_rate( int $id_product, ?PriceContext $context = null ): float {
		$context = $context ?? $this->default_context();
		$product = $this->product( $id_product );

		return null === $product || ! $context->use_tax ? 0.0 : $this->tax_rate( (int) $product['id_tax_rules_group'], $context );
	}

	/**
	 * An amount written with the context currency's symbol and format.
	 *
	 * @param float             $amount  Amount, already in that currency.
	 * @param PriceContext|null $context Context; null = the default one.
	 */
	public function format( float $amount, ?PriceContext $context = null ): string {
		$currency = $this->currency( ( $context ?? $this->default_context() )->id_currency );

		return null === $currency ? (string) $amount : Money::format( $amount, $currency );
	}

	/**
	 * Context from the store settings: default country and currency, the logged-in customer's group or the visitors' group.
	 */
	public function default_context(): PriceContext {
		if ( null !== $this->default_context ) {
			return $this->default_context;
		}
		$id_currency = (int) $this->config->get( 'BS_CURRENCY_DEFAULT', '0' );
		$currency    = $this->currency( $id_currency ) ?? array();
		$user_id     = get_current_user_id();
		$customer    = $user_id > 0 ? Customer::find_by_user( $user_id ) : null;
		$id_group    = null !== $customer ? (int) $customer->get( 'id_default_group' ) : (int) $this->config->get( 'BS_UNIDENTIFIED_GROUP', '1' );
		$group       = $this->group( $id_group );

		$this->default_context = new PriceContext(
			id_shop: $this->id_shop,
			id_currency: $id_currency,
			default_currency: $id_currency,
			conversion_rate: (float) ( $currency['conversion_rate'] ?? 1 ),
			id_country: (int) $this->config->get( 'BS_COUNTRY_DEFAULT', '0' ),
			id_group: $id_group,
			group_reduction: (float) ( $group['reduction'] ?? 0 ),
			price_display_method: (int) ( $group['price_display_method'] ?? PriceContext::DISPLAY_TAX_INCL ),
			id_customer: null !== $customer ? $customer->id() : 0,
			qty_discount_on_combination: '1' === $this->config->get( 'BS_QTY_DISCOUNT_ON_COMBINATION', '0' ),
			use_tax: '0' !== $this->config->get( 'BS_TAX', '1' ),
			use_ecotax: '1' === $this->config->get( 'BS_USE_ECOTAX', '0' ),
			priorities: (string) $this->config->get( 'BS_SPECIFIC_PRICE_PRIORITIES', SpecificPriceResolver::DEFAULT_PRIORITIES ),
			precision: 1 === (int) ( $currency['decimals'] ?? 1 ) ? (int) ( $currency['decimal_places'] ?? 2 ) : 0,
			round_mode: (int) $this->config->get( 'BS_PRICE_ROUND_MODE', (string) Money::ROUND_HALF_UP ),
			now: current_time( 'mysql' )
		);

		return $this->default_context;
	}

	/**
	 * Product columns the price needs.
	 *
	 * @param int $id_product Product.
	 * @return array<string,mixed>|null
	 */
	private function product( int $id_product ): ?array {
		return $this->remember(
			'product',
			(string) $id_product,
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- custom table; kept for the request.
			fn() => $this->db->get_row( $this->db->prepare( 'SELECT id_product, price, ecotax, id_tax_rules_group, unit_price_ratio FROM %i WHERE id_product = %d', $this->table( 'product' ), $id_product ), ARRAY_A )
		);
	}

	/**
	 * A combination of the product, or its default combination for 0.
	 *
	 * @param int $id_product           Product.
	 * @param int $id_product_attribute Combination, 0 for the default one.
	 * @return array<string,mixed>|null
	 */
	private function combination( int $id_product, int $id_product_attribute ): ?array {
		return $this->remember(
			'combination',
			$id_product . '-' . $id_product_attribute,
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- custom table; kept for the request.
			fn() => $this->db->get_row( $this->db->prepare( 'SELECT id_product_attribute, price, ecotax, unit_price_impact FROM %i WHERE id_product = %d AND ( id_product_attribute = %d OR ( %d = 0 AND default_on = 1 ) ) LIMIT 1', $this->table( 'product_attribute' ), $id_product, $id_product_attribute, $id_product_attribute ), ARRAY_A )
		);
	}

	/**
	 * Specific prices of a product (and those for every product).
	 *
	 * @param int $id_product Product.
	 * @return array<int,array<string,mixed>>
	 */
	private function specific_prices( int $id_product ): array {
		return $this->remember(
			'specific',
			(string) $id_product,
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- custom table; kept for the request.
			fn() => $this->db->get_results( $this->db->prepare( 'SELECT * FROM %i WHERE id_product IN (0, %d)', $this->table( 'specific_price' ), $id_product ), ARRAY_A )
		) ?? array();
	}

	/**
	 * The product's own specific-price priority order, '' when it has none.
	 *
	 * @param int $id_product Product.
	 */
	private function priority( int $id_product ): string {
		return (string) $this->remember(
			'priority',
			(string) $id_product,
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- custom table; kept for the request.
			fn() => $this->db->get_var( $this->db->prepare( 'SELECT priority FROM %i WHERE id_product = %d', $this->table( 'specific_price_priority' ), $id_product ) )
		);
	}

	/**
	 * Highest discount of a group on the product's categories, in percent; null when none of them has one.
	 *
	 * @param int $id_product Product.
	 * @param int $id_group   Customer group.
	 */
	private function category_reduction( int $id_product, int $id_group ): ?float {
		$value = $this->remember(
			'category_reduction',
			$id_product . '-' . $id_group,
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- custom tables; kept for the request.
			fn() => $this->db->get_var( $this->db->prepare( 'SELECT MAX(gr.reduction) FROM %i gr INNER JOIN %i cp ON cp.id_category = gr.id_category WHERE cp.id_product = %d AND gr.id_group = %d', $this->table( 'group_reduction' ), $this->table( 'category_product' ), $id_product, $id_group ) )
		);

		return null === $value ? null : (float) $value;
	}

	/**
	 * Tax rate of a tax rules group for the context's address, in percent.
	 *
	 * @param int               $id_tax_rules_group Tax rules group, 0 for none.
	 * @param PriceContext|null $context            Context; null = the default one.
	 */
	public function tax_rate( int $id_tax_rules_group, ?PriceContext $context = null ): float {
		$context = $context ?? $this->default_context();
		if ( 0 === $id_tax_rules_group || ! $context->use_tax ) {
			return 0.0;
		}
		$rules = $this->remember(
			'tax_rules',
			$id_tax_rules_group . '-' . $context->id_country,
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- custom tables; kept for the request.
			fn() => $this->db->get_results( $this->db->prepare( 'SELECT tr.id_country, tr.id_state, tr.zipcode_from, tr.zipcode_to, tr.behavior, t.rate FROM %i tr INNER JOIN %i trg ON trg.id_tax_rules_group = tr.id_tax_rules_group INNER JOIN %i t ON t.id_tax = tr.id_tax WHERE tr.id_tax_rules_group = %d AND tr.id_country = %d AND trg.active = 1 AND trg.deleted = 0', $this->table( 'tax_rule' ), $this->table( 'tax_rules_group' ), $this->table( 'tax' ), $id_tax_rules_group, $context->id_country ), ARRAY_A )
		);

		return ( new TaxCalculator() )->rate( $rules ?? array(), $context->id_country, $context->id_state, $context->postcode );
	}

	/**
	 * A currency row.
	 *
	 * @param int $id_currency Currency.
	 * @return array<string,mixed>|null
	 */
	private function currency( int $id_currency ): ?array {
		return $this->remember(
			'currency',
			(string) $id_currency,
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- custom table; kept for the request.
			fn() => $this->db->get_row( $this->db->prepare( 'SELECT * FROM %i WHERE id_currency = %d', $this->table( 'currency' ), $id_currency ), ARRAY_A )
		);
	}

	/**
	 * A customer group row.
	 *
	 * @param int $id_group Group.
	 * @return array<string,mixed>|null
	 */
	private function group( int $id_group ): ?array {
		return $this->remember(
			'group',
			(string) $id_group,
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- custom table; kept for the request.
			fn() => $this->db->get_row( $this->db->prepare( 'SELECT reduction, price_display_method FROM %i WHERE id_group = %d', $this->table( 'group' ), $id_group ), ARRAY_A )
		);
	}

	/**
	 * Reads a value once per request.
	 *
	 * @param string   $kind Kind of row.
	 * @param string   $key  Key inside the kind.
	 * @param callable $load Reads it from the database.
	 * @return mixed Null when the database had nothing.
	 */
	private function remember( string $kind, string $key, callable $load ) {
		if ( ! array_key_exists( $key, $this->cache[ $kind ] ?? array() ) ) {
			$value                        = $load();
			$this->cache[ $kind ][ $key ] = false === $value || ( ! is_array( $value ) && ! is_scalar( $value ) ) ? null : $value;
		}

		return $this->cache[ $kind ][ $key ];
	}

	/**
	 * Full table name.
	 *
	 * @param string $name Table without prefix.
	 */
	private function table( string $name ): string {
		return $this->db->prefix . 'bs_store_' . $name;
	}

	/**
	 * Leaves a trace.
	 *
	 * @param string $message What went wrong.
	 */
	private static function log( string $message ): void {
		// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- an unexpected state must leave a trace.
		error_log( '[bs-store] ' . $message );
	}
}
