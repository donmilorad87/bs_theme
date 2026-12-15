<?php
/**
 * Cart rules on carts: vouchers typed in, rules that apply by themselves, their value, and their use by orders.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Service;

use BlazingSun\Store\Model\Address;
use BlazingSun\Store\Model\Association;
use BlazingSun\Store\Model\Carrier;
use BlazingSun\Store\Model\Cart;
use BlazingSun\Store\Model\CartProduct;
use BlazingSun\Store\Model\CartRule;
use BlazingSun\Store\Model\Currency;
use BlazingSun\Store\Model\Customer;
use Closure;
use wpdb;

/**
 * No hooks and no superglobals. The rules are decided by CartRuleValidator and valued by CartRuleCalculator; this
 * class gathers their facts from the database and writes bs_store_cart_cart_rule. A rule with a free gift adds one
 * unit of the gift to the cart when it is added and takes it away when it is removed.
 */
final class CartRuleService {

	/** Most automatic rules looked at per cart change. */
	private const MAX_AUTOMATIC = 100;

	/**
	 * Rows read in this request: rules with their conditions, table checks.
	 *
	 * @var array<string,mixed>
	 */
	private array $cache = array();

	/**
	 * Link tables of the rules.
	 *
	 * @var CartRuleConditions
	 */
	private readonly CartRuleConditions $conditions;

	/**
	 * Constructor.
	 *
	 * @param wpdb          $db     WordPress database object.
	 * @param Configuration $config Store settings of the current shop.
	 * @param ShopContext   $shop   Current shop.
	 * @param Closure       $carts  Makes the cart service: fn( string $cookie, int $user_id ): CartService (as CartController).
	 */
	public function __construct(
		private readonly wpdb $db,
		private readonly Configuration $config,
		private readonly ShopContext $shop,
		private readonly Closure $carts
	) {
		$this->conditions = new CartRuleConditions( $db );
	}

	/**
	 * Adds a voucher by its code (case does not matter).
	 *
	 * @param int    $id_cart Cart.
	 * @param string $code    Code typed by the customer.
	 * @return array{ok:bool,message:string}
	 */
	public function add_to_cart( int $id_cart, string $code ): array {
		$code = mb_substr( trim( sanitize_text_field( $code ) ), 0, 254 );
		$rule = '' === $code ? null : $this->find_by_code( $code );
		$cart = Cart::find( $id_cart );
		if ( ! $this->feature_active() || null === $rule || null === $cart ) {
			return $this->refused( $this->feature_active() ? CartRuleValidator::NOT_FOUND : CartRuleValidator::FEATURE_OFF );
		}
		$result = $this->check( $rule, $this->facts( $cart ) );
		if ( CartRuleValidator::OK !== $result['code'] ) {
			return $this->refused( $result['code'], $result['name'] );
		}
		foreach ( $result['remove'] as $id_other ) {
			$this->remove_from_cart( $id_cart, $id_other );
		}
		if ( ! $this->link( $cart, $rule ) ) {
			return array(
				'ok'      => false,
				'message' => __( 'Your cart could not be saved. Please try again.', 'bs-store' ),
			);
		}

		return array(
			'ok'      => true,
			'message' => __( 'The voucher was added to your cart.', 'bs-store' ),
		);
	}

	/**
	 * Takes a rule out of a cart, with its free gift.
	 *
	 * @param int $id_cart      Cart.
	 * @param int $id_cart_rule Rule.
	 */
	public function remove_from_cart( int $id_cart, int $id_cart_rule ): void {
		$where = array(
			'id_cart'      => $id_cart,
			'id_cart_rule' => $id_cart_rule,
		);
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- custom table.
		$removed = $this->db->delete( $this->table( 'cart_cart_rule' ), $where, array( '%d', '%d' ) );
		if ( false === $removed ) {
			self::log( 'Removing cart rule ' . $id_cart_rule . ' from cart ' . $id_cart . ' failed: ' . $this->db->last_error );
			return;
		}
		$rule = $removed > 0 ? CartRule::find( $id_cart_rule ) : null;
		$cart = null === $rule ? null : Cart::find( $id_cart );
		if ( null !== $cart && (int) $rule->get( 'gift_product' ) > 0 ) {
			$this->change_gift( $cart, $rule, -1 );
		}
	}

	/**
	 * Re-checks the rules in the cart (removing those no longer valid) and adds the rules without a code that now
	 * apply. Call it whenever the cart changes.
	 *
	 * @param int $id_cart Cart.
	 */
	public function auto_add( int $id_cart ): void {
		$cart = Cart::find( $id_cart );
		if ( null === $cart || ! $this->feature_active() ) {
			return;
		}
		// The facts are read again only after the cart changed.
		$facts = null;
		foreach ( $this->rules_in_cart( $id_cart ) as $rule ) {
			$facts = $facts ?? $this->facts( $cart );
			if ( CartRuleValidator::OK !== $this->check( $rule, $facts, true )['code'] ) {
				$this->remove_from_cart( $id_cart, $rule->id() );
				$facts = null;
			}
		}
		foreach ( $this->automatic_candidates( $id_cart ) as $rule ) {
			$facts  = $facts ?? $this->facts( $cart );
			$result = $this->check( $rule, $facts );
			if ( CartRuleValidator::OK !== $result['code'] ) {
				continue;
			}
			foreach ( $result['remove'] as $id_other ) {
				$this->remove_from_cart( $id_cart, $id_other );
			}
			$this->link( $cart, $rule );
			$facts = null;
		}
	}

	/**
	 * Value of every rule in the cart, in priority order (the bs_store_cart_discounts filter returns these).
	 *
	 * @param int $id_cart Cart.
	 * @return array<int,array{id_cart_rule:int,name:string,code:string,value_tax_excl:float,value_tax_incl:float,free_shipping:bool}>
	 */
	public function discounts_for_cart( int $id_cart ): array {
		$cart  = Cart::find( $id_cart );
		$rules = null === $cart || ! $this->feature_active() ? array() : $this->rules_in_cart( $id_cart );
		if ( array() === $rules ) {
			return array();
		}
		$by_id   = array();
		$data    = array();
		$context = $this->prices_of( $cart );
		foreach ( $rules as $rule ) {
			$by_id[ $rule->id() ] = $rule;
			$data[]               = $this->rule_data( $rule );
		}
		$out = array();
		foreach ( ( new CartRuleCalculator( $context['settings'] ) )->values( $data, $this->facts( $cart )['lines'], $context['cart'] ) as $value ) {
			$rule  = $by_id[ $value['id_cart_rule'] ];
			$out[] = array(
				'id_cart_rule' => $rule->id(),
				'name'         => (string) $rule->get( 'name' ),
				'code'         => (string) $rule->get( 'code' ),
			) + $value;
		}

		return $out;
	}

	/**
	 * Records that an order used a rule: one less of its total available; a fixed-amount voucher with partial use that
	 * was not used up gives the customer a new voucher for the rest, with the same conditions (thirty bees).
	 *
	 * @param int   $id_cart_rule   Rule.
	 * @param int   $id_customer    Customer of the order (0 for a guest: the new voucher is then for anyone with the code).
	 * @param int   $id_order       Order.
	 * @param float $value_tax_incl Value the rule took off the order, with tax (0: the rule did not apply, no remainder).
	 * @return CartRule|null The new voucher for the rest, null when none was made.
	 */
	public function mark_used( int $id_cart_rule, int $id_customer, int $id_order, float $value_tax_incl ): ?CartRule {
		$rule = CartRule::find( $id_cart_rule );
		if ( null === $rule ) {
			self::log( 'Order ' . $id_order . ' used missing cart rule ' . $id_cart_rule . '.' );
			return null;
		}
		$rule->set( 'quantity', max( 0, (int) $rule->get( 'quantity' ) - 1 ) );
		if ( ! $rule->save() ) {
			self::log( 'Counting the use of cart rule ' . $id_cart_rule . ' by order ' . $id_order . ' failed.' );
		}
		// A rule worth nothing for this order leaves no remainder (thirty bees skips it).
		if ( 1 !== (int) $rule->get( 'partial_use' ) || (float) $rule->get( 'reduction_amount' ) <= 0.0 || $value_tax_incl <= 0.0 ) {
			return null;
		}
		$order = $this->order_row( $id_order );
		if ( null === $order ) {
			self::log( 'Order ' . $id_order . ' not found: no remainder voucher for cart rule ' . $id_cart_rule . '.' );
			return null;
		}
		$incl   = 1 === (int) $rule->get( 'reduction_tax' );
		$amount = $this->in_currency( (float) $rule->get( 'reduction_amount' ), (int) $rule->get( 'reduction_currency' ), (int) $order['id_currency'] );
		$rest   = ( new CartRuleCalculator() )->remainder(
			$amount,
			$this->vouchers_before( $id_order, $id_cart_rule, $incl ),
			(float) $order[ $incl ? 'total_products_wt' : 'total_products' ],
			(float) $order[ $incl ? 'total_shipping_tax_incl' : 'total_shipping_tax_excl' ],
			1 === (int) $rule->get( 'free_shipping' )
		);
		if ( $rest <= 0.0 ) {
			return null;
		}
		$customer = $id_customer > 0 ? Customer::find( $id_customer ) : null;

		// As thirty bees: a guest's remainder is for anyone who has the code.
		return $this->create_remainder( $rule, null === $customer || 1 === (int) $customer->get( 'is_guest' ) ? 0 : $id_customer, $id_order, array( $rest, (int) $order['id_currency'] ) );
	}

	/**
	 * Vouchers to show to a customer (highlighted, with a code, valid now, theirs or for their groups, not used up by
	 * them), as thirty bees offers them in the cart.
	 *
	 * @param int $id_customer Customer, 0 for a visitor.
	 * @return array<int,array{id_cart_rule:int,name:string,code:string,description:string,date_to:string}>
	 */
	public function highlighted_for_customer( int $id_customer ): array {
		if ( ! $this->feature_active() ) {
			return array();
		}
		$groups = $this->group_ids( $id_customer );
		$in     = implode( ',', array_fill( 0, count( $groups ), '%d' ) );
		$now    = current_time( 'mysql' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- custom tables; $in holds only placeholders.
		$rows = $this->db->get_results( $this->db->prepare( "SELECT * FROM %i cr WHERE cr.active = 1 AND cr.highlight = 1 AND cr.code <> '' AND cr.quantity > 0 AND (cr.date_from IS NULL OR cr.date_from <= %s) AND (cr.date_to IS NULL OR cr.date_to < '1000-01-01' OR cr.date_to >= %s) AND (cr.id_customer = %d OR (cr.id_customer = 0 AND (cr.group_restriction = 0 OR EXISTS (SELECT 1 FROM %i g WHERE g.id_cart_rule = cr.id_cart_rule AND g.id_group IN ({$in}))))) ORDER BY cr.priority, cr.id_cart_rule LIMIT 50", ...array( CartRule::table(), $now, $now, $id_customer > 0 ? $id_customer : -1, $this->table( 'cart_rule_group' ), ...$groups ) ), ARRAY_A );
		$out  = array();
		foreach ( is_array( $rows ) ? $rows : array() as $row ) {
			$rule = new CartRule( $row );
			$data = $this->rule_data( $rule );
			$used = $id_customer > 0 ? $this->uses_by_customer( $rule->id(), $id_customer ) : 0;
			$shop = empty( $data['shop_restriction'] ) || ! $this->multistore() || in_array( $this->shop->shop_id(), $data['shops'], true );
			if ( $shop && $used < (int) $rule->get( 'quantity_per_user' ) ) {
				$out[] = array(
					'id_cart_rule' => $rule->id(),
					'name'         => (string) $rule->get( 'name' ),
					'code'         => (string) $rule->get( 'code' ),
					'description'  => (string) $rule->get( 'description' ),
					'date_to'      => (string) $rule->get( 'date_to' ),
				);
			}
		}

		return $out;
	}

	/**
	 * The cart summary's "vouchers": each rule in the cart with its value written in the cart's currency.
	 *
	 * @param int  $id_cart  Cart.
	 * @param bool $tax_incl Whether the customer sees prices with tax.
	 * @return array<int,array{id_cart_rule:int,name:string,code:string,value_formatted:string}>
	 */
	public function vouchers( int $id_cart, bool $tax_incl ): array {
		$cart     = Cart::find( $id_cart );
		$currency = null === $cart ? null : Currency::find( (int) $cart->get( 'id_currency' ) );
		$out      = array();
		foreach ( $this->discounts_for_cart( $id_cart ) as $discount ) {
			$value = $tax_incl ? $discount['value_tax_incl'] : $discount['value_tax_excl'];
			$out[] = array(
				'id_cart_rule'    => $discount['id_cart_rule'],
				'name'            => $discount['name'],
				'code'            => $discount['code'],
				'value_formatted' => null === $currency ? (string) $value : Money::format( $value, $this->currency_row( $currency ) ),
			);
		}

		return $out;
	}

	/**
	 * Refusal with the customer's message.
	 *
	 * @param string $code  CartRuleValidator code.
	 * @param string $other Name of the rule in the way.
	 * @return array{ok:bool,message:string}
	 */
	private function refused( string $code, string $other = '' ): array {
		return array(
			'ok'      => false,
			'message' => CartRuleValidator::message( $code, $other ),
		);
	}

	/**
	 * Puts a rule in a cart, with its free gift.
	 *
	 * @param Cart     $cart Cart.
	 * @param CartRule $rule Rule.
	 */
	private function link( Cart $cart, CartRule $rule ): bool {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- custom table; INSERT IGNORE keeps one row per cart and rule when two requests meet.
		$added = $this->db->query( $this->db->prepare( 'INSERT IGNORE INTO %i (id_cart, id_cart_rule) VALUES (%d, %d)', $this->table( 'cart_cart_rule' ), $cart->id(), $rule->id() ) );
		if ( false === $added ) {
			self::log( 'Adding cart rule ' . $rule->id() . ' to cart ' . $cart->id() . ' failed: ' . $this->db->last_error );
			return false;
		}
		// No second gift when another request put the rule in the cart first.
		if ( $added > 0 && (int) $rule->get( 'gift_product' ) > 0 ) {
			$this->change_gift( $cart, $rule, 1 );
		}

		return true;
	}

	/**
	 * Adds or takes away one unit of a rule's free gift.
	 *
	 * @param Cart     $cart  Cart.
	 * @param CartRule $rule  Rule.
	 * @param int      $units +1 or -1.
	 */
	private function change_gift( Cart $cart, CartRule $rule, int $units ): void {
		$product   = (int) $rule->get( 'gift_product' );
		$attribute = (int) $rule->get( 'gift_product_attribute' );
		$quantity  = CartProduct::quantity( $cart->id(), $product, $attribute );
		if ( ( $units > 0 || $quantity > 0 ) && ! CartProduct::set( $cart, $product, $attribute, $quantity + $units ) ) {
			self::log( 'Changing the free gift of cart rule ' . $rule->id() . ' in cart ' . $cart->id() . ' failed.' );
		}
	}

	/**
	 * Rules in a cart, in priority order.
	 *
	 * @param int $id_cart Cart.
	 * @return CartRule[]
	 */
	private function rules_in_cart( int $id_cart ): array {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- custom tables; a cart must be read fresh.
		$rows = $this->db->get_results( $this->db->prepare( 'SELECT cr.* FROM %i ccr INNER JOIN %i cr ON cr.id_cart_rule = ccr.id_cart_rule WHERE ccr.id_cart = %d ORDER BY cr.priority, cr.id_cart_rule', $this->table( 'cart_cart_rule' ), CartRule::table(), $id_cart ), ARRAY_A );

		return array_map( static fn( array $row ): CartRule => new CartRule( $row ), is_array( $rows ) ? $rows : array() );
	}

	/**
	 * Rules without a code that may apply by themselves and are not in the cart, in priority order. The validator
	 * makes the remaining checks.
	 *
	 * @param int $id_cart Cart.
	 * @return CartRule[]
	 */
	private function automatic_candidates( int $id_cart ): array {
		$now = current_time( 'mysql' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- custom tables; a cart must be read fresh.
		$rows = $this->db->get_results( $this->db->prepare( "SELECT cr.* FROM %i cr WHERE cr.active = 1 AND cr.code = '' AND cr.quantity > 0 AND (cr.date_from IS NULL OR cr.date_from <= %s) AND (cr.date_to IS NULL OR cr.date_to < '1000-01-01' OR cr.date_to >= %s) AND NOT EXISTS (SELECT 1 FROM %i ccr WHERE ccr.id_cart_rule = cr.id_cart_rule AND ccr.id_cart = %d) ORDER BY cr.priority, cr.id_cart_rule LIMIT %d", CartRule::table(), $now, $now, $this->table( 'cart_cart_rule' ), $id_cart, self::MAX_AUTOMATIC ), ARRAY_A );

		return array_map( static fn( array $row ): CartRule => new CartRule( $row ), is_array( $rows ) ? $rows : array() );
	}

	/**
	 * CartRuleValidator::check() with the uses of this rule by the cart's customer.
	 *
	 * @param CartRule            $rule            Rule.
	 * @param array<string,mixed> $facts           Facts about the cart.
	 * @param bool                $already_in_cart Whether the rule is in the cart already.
	 * @return array{code:string,name:string,remove:int[]}
	 */
	private function check( CartRule $rule, array $facts, bool $already_in_cart = false ): array {
		$customer = (int) $facts['id_customer'];
		$facts    = array( 'uses_by_customer' => $customer > 0 ? $this->uses_by_customer( $rule->id(), $customer ) : 0 ) + $facts;

		return CartRuleValidator::check( $this->rule_data( $rule ), $facts, $already_in_cart );
	}

	/**
	 * A rule as CartRuleValidator / CartRuleCalculator read it: its columns, id and conditions.
	 *
	 * @param CartRule $rule Rule.
	 * @return array<string,mixed>
	 */
	private function rule_data( CartRule $rule ): array {
		$key = 'conditions-' . $rule->id();
		if ( ! isset( $this->cache[ $key ] ) ) {
			$this->cache[ $key ] = $this->conditions->load( $rule->id() );
		}
		$data = array( 'id_cart_rule' => $rule->id() ) + $this->cache[ $key ];
		foreach ( array_keys( CartRule::definition()['fields'] ) as $field ) {
			$data[ $field ] = $rule->get( $field );
		}

		return $data;
	}

	/**
	 * Facts about a cart for CartRuleValidator (see its class description).
	 *
	 * @param Cart $cart Cart.
	 * @return array<string,mixed>
	 */
	private function facts( Cart $cart ): array {
		$carts       = $this->cart_service( $cart );
		$totals      = $carts->totals();
		$id_customer = (int) $cart->get( 'id_customer' );
		$address     = (int) $cart->get( 'id_address_delivery' ) > 0 ? Address::find( (int) $cart->get( 'id_address_delivery' ) ) : null;
		$carrier     = (int) $totals['id_carrier'] > 0 ? Carrier::find( (int) $totals['id_carrier'] ) : null;
		$in_cart     = array();
		foreach ( $this->rules_in_cart( $cart->id() ) as $rule ) {
			$in_cart[] = array(
				'id_cart_rule'           => $rule->id(),
				'name'                   => (string) $rule->get( 'name' ),
				'priority'               => (int) $rule->get( 'priority' ),
				'cart_rule_restriction'  => (int) $rule->get( 'cart_rule_restriction' ),
				'gift_product'           => (int) $rule->get( 'gift_product' ),
				'gift_product_attribute' => (int) $rule->get( 'gift_product_attribute' ),
			);
		}

		return array(
			'feature_active'       => $this->feature_active(),
			'now'                  => current_time( 'mysql' ),
			'id_customer'          => $id_customer,
			'logged_in'            => $id_customer > 0,
			'group_ids'            => $this->group_ids( $id_customer ),
			'id_country'           => null === $address ? 0 : (int) $address->get( 'id_country' ),
			'id_carrier_reference' => null === $carrier ? 0 : (int) $carrier->get( 'id_reference' ),
			'id_shop'              => (int) $cart->get( 'id_shop' ),
			'multistore'           => $this->multistore(),
			'products_excl'        => (float) $totals['products_excl'],
			'products_incl'        => (float) $totals['products_incl'],
			'shipping_excl'        => (float) $totals['shipping_excl'],
			'shipping_incl'        => (float) $totals['shipping_incl'],
			'lines'                => $this->lines( $carts->priced_items() ),
			'in_cart'              => $in_cart,
		) + $this->prices_of( $cart )['cart'];
	}

	/**
	 * Lines with the facts the product rules read: categories, attribute values, brand, supplier.
	 *
	 * @param array<int,array<string,mixed>> $items CartService::priced_items().
	 * @return array<int,array<string,mixed>>
	 */
	private function lines( array $items ): array {
		$products = array_values( array_unique( array_map( 'intval', array_column( $items, 'id_product' ) ) ) );
		if ( array() === $products ) {
			return array();
		}
		$in = implode( ',', array_fill( 0, count( $products ), '%d' ) );
		// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- custom tables; $in holds only placeholders.
		$categories = $this->db->get_results( $this->db->prepare( "SELECT id_product, id_category FROM %i WHERE id_product IN ({$in})", $this->table( 'category_product' ), ...$products ), ARRAY_A );
		$brands     = $this->db->get_results( $this->db->prepare( "SELECT id_product, id_manufacturer, id_supplier FROM %i WHERE id_product IN ({$in})", $this->table( 'product' ), ...$products ), ARRAY_A );
		$attributes = $this->db->get_results( $this->db->prepare( "SELECT pac.id_product_attribute, pac.id_attribute FROM %i pac INNER JOIN %i pa ON pa.id_product_attribute = pac.id_product_attribute WHERE pa.id_product IN ({$in})", $this->table( 'product_attribute_combination' ), $this->table( 'product_attribute' ), ...$products ), ARRAY_A );
		// phpcs:enable
		$brands = array_column( is_array( $brands ) ? $brands : array(), null, 'id_product' );
		$lines  = array();
		foreach ( $items as $item ) {
			$id      = (int) $item['id_product'];
			$lines[] = $item + array(
				'categories'      => $this->ids_where( $categories, 'id_product', $id, 'id_category' ),
				'attributes'      => $this->ids_where( $attributes, 'id_product_attribute', (int) $item['id_product_attribute'], 'id_attribute' ),
				'id_manufacturer' => (int) ( $brands[ $id ]['id_manufacturer'] ?? 0 ),
				'id_supplier'     => (int) ( $brands[ $id ]['id_supplier'] ?? 0 ),
			);
		}

		return $lines;
	}

	/**
	 * Values of one column of the rows whose other column holds an id.
	 *
	 * @param mixed  $rows   Query result.
	 * @param string $column Column compared.
	 * @param int    $id     Id looked for.
	 * @param string $wanted Column returned.
	 * @return int[]
	 */
	private function ids_where( $rows, string $column, int $id, string $wanted ): array {
		$ids = array();
		foreach ( is_array( $rows ) ? $rows : array() as $row ) {
			if ( (int) $row[ $column ] === $id ) {
				$ids[] = (int) $row[ $wanted ];
			}
		}

		return $ids;
	}

	/**
	 * Currency facts of a cart and the calculator's rounding settings.
	 *
	 * @param Cart $cart Cart.
	 * @return array{cart:array{id_currency:int,rates:array<int,float>},settings:array<string,int>}
	 */
	private function prices_of( Cart $cart ): array {
		if ( ! isset( $this->cache['rates'] ) ) {
			$rates = array();
			foreach ( Currency::paginate( array( 'per_page' => 500 ) )['rows'] as $currency ) {
				$rates[ $currency->id() ] = (float) $currency->get( 'conversion_rate' );
			}
			$this->cache['rates'] = $rates;
		}
		$currency = Currency::find( (int) $cart->get( 'id_currency' ) );

		return array(
			'cart'     => array(
				'id_currency' => (int) $cart->get( 'id_currency' ),
				'rates'       => $this->cache['rates'],
			),
			'settings' => array(
				'precision'  => null === $currency ? 2 : ( 1 === (int) $currency->get( 'decimals' ) ? (int) $currency->get( 'decimal_places' ) : 0 ),
				'round_mode' => (int) $this->config->get( 'BS_PRICE_ROUND_MODE', (string) Money::ROUND_HALF_UP ),
				'round_type' => (int) $this->config->get( 'BS_ROUND_TYPE', (string) CartCalculator::ROUND_LINE ),
			),
		);
	}

	/**
	 * Cart service bound to one cart: the cart's own cookie value and its customer's WordPress user.
	 *
	 * @param Cart $cart Cart.
	 */
	private function cart_service( Cart $cart ): CartService {
		$customer = (int) $cart->get( 'id_customer' ) > 0 ? Customer::find( (int) $cart->get( 'id_customer' ) ) : null;

		return ( $this->carts )( $cart->id() . ':' . $cart->get( 'secure_key' ), null === $customer ? 0 : (int) $customer->get( 'id_user' ) );
	}

	/**
	 * Customer groups: the customer's groups, or the visitors' group.
	 *
	 * @param int $id_customer Customer, 0 for a visitor.
	 * @return int[]
	 */
	private function group_ids( int $id_customer ): array {
		$visitors = array( (int) $this->config->get( 'BS_UNIDENTIFIED_GROUP', '1' ) );
		$customer = $id_customer > 0 ? Customer::find( $id_customer ) : null;
		if ( null === $customer ) {
			return $visitors;
		}
		$groups = Association::ids( 'customer_group', 'id_customer', $id_customer, 'id_group' );

		return array() === $groups ? array( (int) $customer->get( 'id_default_group' ) ) : $groups;
	}

	/**
	 * Active rule with this code, case-insensitive; an active one first.
	 *
	 * @param string $code Code.
	 */
	private function find_by_code( string $code ): ?CartRule {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- custom table; must be fresh.
		$row = $this->db->get_row( $this->db->prepare( 'SELECT * FROM %i WHERE LOWER(code) = LOWER(%s) ORDER BY active DESC, id_cart_rule DESC LIMIT 1', CartRule::table(), $code ), ARRAY_A );

		return is_array( $row ) ? new CartRule( $row ) : null;
	}

	/**
	 * Orders of a customer that used a rule (orders in the error state do not count), 0 while the order tables do
	 * not exist.
	 *
	 * @param int $id_cart_rule Rule.
	 * @param int $id_customer  Customer.
	 */
	private function uses_by_customer( int $id_cart_rule, int $id_customer ): int {
		if ( ! $this->has_table( 'orders' ) || ! $this->has_table( 'order_cart_rule' ) ) {
			return 0;
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- custom tables; must be fresh.
		return (int) $this->db->get_var( $this->db->prepare( 'SELECT COUNT(*) FROM %i o INNER JOIN %i ocr ON ocr.id_order = o.id_order WHERE o.id_customer = %d AND ocr.id_cart_rule = %d AND o.current_state <> %d', $this->table( 'orders' ), $this->table( 'order_cart_rule' ), $id_customer, $id_cart_rule, (int) $this->config->get( 'BS_OS_ERROR', '7' ) ) );
	}

	/**
	 * Currency and totals of an order, null when it does not exist.
	 *
	 * @param int $id_order Order.
	 * @return array<string,string>|null
	 */
	private function order_row( int $id_order ): ?array {
		if ( ! $this->has_table( 'orders' ) ) {
			return null;
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- custom table; must be fresh.
		$row = $this->db->get_row( $this->db->prepare( 'SELECT id_currency, total_products, total_products_wt, total_shipping_tax_incl, total_shipping_tax_excl FROM %i WHERE id_order = %d', $this->table( 'orders' ), $id_order ), ARRAY_A );

		return is_array( $row ) ? $row : null;
	}

	/**
	 * Value of the order's vouchers recorded before this rule's (order_cart_rule rows are written in priority order).
	 *
	 * @param int  $id_order     Order.
	 * @param int  $id_cart_rule Rule.
	 * @param bool $incl         With tax.
	 */
	private function vouchers_before( int $id_order, int $id_cart_rule, bool $incl ): float {
		if ( ! $this->has_table( 'order_cart_rule' ) ) {
			return 0.0;
		}
		$table = $this->table( 'order_cart_rule' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- custom table; must be fresh.
		return (float) $this->db->get_var( $this->db->prepare( 'SELECT COALESCE(SUM(%i), 0) FROM %i WHERE id_order = %d AND id_order_cart_rule < (SELECT MIN(id_order_cart_rule) FROM %i WHERE id_order = %d AND id_cart_rule = %d)', $incl ? 'value' : 'value_tax_excl', $table, $id_order, $table, $id_order, $id_cart_rule ) );
	}

	/**
	 * An amount converted between two currencies.
	 *
	 * @param float $amount Amount.
	 * @param int   $from   Its currency.
	 * @param int   $to     Wanted currency.
	 */
	private function in_currency( float $amount, int $from, int $to ): float {
		$from_row = $from === $to ? null : Currency::find( $from );
		$to_row   = $from === $to ? null : Currency::find( $to );

		return null === $from_row || null === $to_row ? $amount : Money::convert( $amount, (float) $from_row->get( 'conversion_rate' ), (float) $to_row->get( 'conversion_rate' ) );
	}

	/**
	 * Creates the voucher for the rest of a partly used one.
	 *
	 * @param CartRule $rule        Rule used.
	 * @param int      $id_customer Customer, 0 for a guest.
	 * @param int      $id_order    Order.
	 * @param array{0:float,1:int} $rest Amount left and its currency (the order's).
	 * @return CartRule|null The new voucher, null when it could not be saved.
	 */
	private function create_remainder( CartRule $rule, int $id_customer, int $id_order, array $rest ): ?CartRule {
		$copy = new CartRule( array_diff_key( $this->rule_data( $rule ), array( 'id_cart_rule' => 0 ) ) );
		$code = (string) $rule->get( 'code' );
		$copy->set( 'code', '' === $code ? strtoupper( substr( md5( $id_order . '-' . $id_customer . '-' . $rule->id() ), 0, 16 ) ) : self::next_code( $code ) );
		$copy->set( 'reduction_amount', $rest[0] );
		$copy->set( 'reduction_currency', $rest[1] );
		$copy->set( 'id_customer', $id_customer );
		$copy->set( 'quantity', 1 );
		$copy->set( 'quantity_per_user', 1 );
		$copy->set( 'free_shipping', 0 );
		$copy->set( 'active', 1 );
		if ( ! $copy->save() || ! $this->conditions->copy( $rule->id(), $copy->id() ) ) {
			self::log( 'Creating the remainder voucher of cart rule ' . $rule->id() . ' for order ' . $id_order . ' failed.' );
			return null;
		}

		return $copy;
	}

	/**
	 * Code of the next remainder voucher: CODE -> CODE-2 -> CODE-3.
	 *
	 * @param string $code Code of the voucher used.
	 */
	private static function next_code( string $code ): string {
		if ( 1 === preg_match( '/^(.*)-([0-9]{1,3})$/', $code, $match ) ) {
			return $match[1] . '-' . ( (int) $match[2] + 1 );
		}

		return mb_substr( $code, 0, 250 ) . '-2';
	}

	/**
	 * Currency row in the shape Money::format() reads.
	 *
	 * @param Currency $currency Currency.
	 * @return array<string,mixed>
	 */
	private function currency_row( Currency $currency ): array {
		$row = array();
		foreach ( array( 'format', 'sign', 'blank', 'decimals', 'decimal_places' ) as $field ) {
			$row[ $field ] = $currency->get( $field );
		}

		return $row;
	}

	/**
	 * Whether vouchers are switched on.
	 */
	private function feature_active(): bool {
		return '1' === $this->config->get( 'BS_CART_RULE_FEATURE_ACTIVE', '1' );
	}

	/**
	 * Whether multistore is on.
	 */
	private function multistore(): bool {
		return '1' === $this->config->get( 'BS_MULTISHOP_FEATURE_ACTIVE', '0' );
	}

	/**
	 * Whether a table of another store section exists yet.
	 *
	 * @param string $name Table without prefix.
	 */
	private function has_table( string $name ): bool {
		$key = 'table-' . $name;
		if ( ! array_key_exists( $key, $this->cache ) ) {
			$table = $this->table( $name );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- checks for the table of another store section.
			$this->cache[ $key ] = $this->db->get_var( $this->db->prepare( 'SHOW TABLES LIKE %s', $this->db->esc_like( $table ) ) ) === $table;
		}

		return $this->cache[ $key ];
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
