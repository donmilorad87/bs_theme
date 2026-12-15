<?php
/**
 * The visitor's shopping cart: finding it, changing its lines, its prices, totals and carriers.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Service;

use BlazingSun\Store\Service\Images\StoreImages;
use BlazingSun\Store\Model\Address;
use BlazingSun\Store\Model\Association;
use BlazingSun\Store\Model\Cart;
use BlazingSun\Store\Model\CartProduct;
use BlazingSun\Store\Model\Country;
use BlazingSun\Store\Model\Customer;
use BlazingSun\Store\Model\Customization;
use BlazingSun\Store\Model\Product;
use BlazingSun\Store\Model\State;
use Closure;
use wpdb;

/**
 * Keep one instance per request. No hooks and no superglobals: the controller passes the cookie value and the user
 * id in, and reads cookie_value() back to set the cookie. Methods that change the cart return the error messages
 * for the customer (an empty list when it worked). The rules themselves are in CartRules.
 */
final class CartService {

	/**
	 * Cart of this request, resolved once.
	 *
	 * @var Cart|null
	 */
	private ?Cart $cart = null;

	/**
	 * Whether current() already looked for the cart.
	 *
	 * @var bool
	 */
	private bool $resolved = false;

	/**
	 * Rows read in this request: combinations per product, priced lines, carriers.
	 *
	 * @var array<string,mixed>
	 */
	private array $cache = array();

	/**
	 * Constructor.
	 *
	 * @param wpdb              $db          WordPress database object.
	 * @param Configuration     $config      Store settings of the current shop.
	 * @param ShopContext       $shop        Current shop.
	 * @param PriceService      $prices      Prices.
	 * @param ProductRepository $products    Products.
	 * @param StockService      $stock       Stock.
	 * @param string            $cookie      Value of the cart cookie sent by the browser ('' for none).
	 * @param int               $user_id     Logged-in WordPress user, 0 for a visitor.
	 * @param Closure|null      $product_url Builds the URL of a product page (fn( Product ): string); null = from the route settings.
	 */
	public function __construct(
		private readonly wpdb $db,
		private readonly Configuration $config,
		private readonly ShopContext $shop,
		private readonly PriceService $prices,
		private readonly ProductRepository $products,
		private readonly StockService $stock,
		private readonly string $cookie = '',
		private readonly int $user_id = 0,
		private readonly ?Closure $product_url = null
	) {}

	/**
	 * The visitor's cart: a logged-in customer's last cart not turned into an order, else the cart of the cookie.
	 * A visitor's cart joins the customer's cart after login (quantities of the same line add up).
	 *
	 * @param bool $create Create a cart when there is none.
	 */
	public function current( bool $create = false ): ?Cart {
		if ( ! $this->resolved ) {
			$this->cart     = $this->resolve();
			$this->resolved = true;
		}
		if ( null === $this->cart && $create ) {
			$this->cart = $this->create();
		}

		return $this->cart;
	}

	/**
	 * Value the cart cookie must hold ("<id>:<key>"), '' when there is no cart.
	 */
	public function cookie_value(): string {
		$cart = $this->current();

		return null === $cart ? '' : $cart->id() . ':' . $cart->get( 'secure_key' );
	}

	/**
	 * Adds a quantity of a product; a product with combinations without one given gets its default combination.
	 *
	 * @param int $id_product           Product.
	 * @param int $id_product_attribute Combination, 0 for none / the default one.
	 * @param int $quantity             Quantity to add.
	 * @param int $id_customization     Customization the customer filled in for this product, 0 for none.
	 * @return string[] Errors.
	 */
	public function add( int $id_product, int $id_product_attribute, int $quantity, int $id_customization = 0 ): array {
		$product     = $this->products->find( $id_product );
		$combination = null === $product ? null : $this->combination( $id_product, $id_product_attribute, true );
		if ( null === $product || false === $combination || ! $this->visible_to_customer( $id_product ) ) {
			return array( $this->message( CartRules::ERROR_UNAVAILABLE, null, 0 ) );
		}
		$id_product_attribute = null === $combination ? 0 : (int) $combination['id_product_attribute'];
		$existing             = $this->current();
		$current              = null === $existing ? 0 : CartProduct::quantity( $existing->id(), $id_product, $id_product_attribute );
		$customization        = $id_customization > 0 ? Customization::find( $id_customization ) : null;
		if ( $id_customization > 0 && ! $this->customization_fits( $customization, $id_product, $id_product_attribute ) ) {
			return array( $this->message( CartRules::ERROR_UNAVAILABLE, $product, 0 ) );
		}
		$errors = $this->check( $product, $combination, $current, CartRules::target( $current, max( 1, $quantity ), CartRules::OP_UP ), null !== $customization );
		if ( array() !== $errors ) {
			return $errors;
		}
		$cart = $this->current( true );
		if ( null === $cart || ! CartProduct::set( $cart, $id_product, $id_product_attribute, $current + max( 1, $quantity ) ) ) {
			return array( __( 'Your cart could not be saved. Please try again.', 'bs-store' ) );
		}
		if ( null !== $customization ) {
			$customization->set( 'id_cart', $cart->id() );
			$customization->set( 'in_cart', 1 );
			$customization->set( 'quantity', (int) $customization->get( 'quantity' ) + max( 1, $quantity ) );
			$customization->save();
		}

		return $this->touch( $cart );
	}

	/**
	 * Changes the quantity of a line already in the cart.
	 *
	 * @param int    $id_product           Product.
	 * @param int    $id_product_attribute Combination.
	 * @param int    $quantity             Quantity of the change, or the new quantity for CartRules::OP_SET.
	 * @param string $op                   CartRules::OP_UP, OP_DOWN or OP_SET.
	 * @return string[] Errors.
	 */
	public function update_quantity( int $id_product, int $id_product_attribute, int $quantity, string $op = CartRules::OP_SET ): array {
		$cart    = $this->current();
		$current = null === $cart ? 0 : CartProduct::quantity( $cart->id(), $id_product, $id_product_attribute );
		if ( null === $cart || 0 === $current ) {
			return array( __( 'This product is not in your cart.', 'bs-store' ) );
		}
		$target = CartRules::target( $current, $quantity, $op );
		if ( 0 === $target ) {
			return $this->remove( $id_product, $id_product_attribute );
		}
		$product     = $this->products->find( $id_product );
		$combination = null === $product ? null : $this->combination( $id_product, $id_product_attribute, false );
		if ( false === $combination && $target > $current ) {
			return array( $this->message( CartRules::ERROR_UNAVAILABLE, $product, 0 ) );
		}
		$errors = $this->check( $product, false === $combination ? null : $combination, $current, $target, true );
		if ( array() !== $errors ) {
			return $errors;
		}
		if ( ! CartProduct::set( $cart, $id_product, $id_product_attribute, $target ) ) {
			return array( __( 'Your cart could not be saved. Please try again.', 'bs-store' ) );
		}

		return $this->touch( $cart );
	}

	/**
	 * Removes a line with its customizations.
	 *
	 * @param int $id_product           Product.
	 * @param int $id_product_attribute Combination.
	 * @return string[] Errors.
	 */
	public function remove( int $id_product, int $id_product_attribute ): array {
		$cart = $this->current();
		if ( null === $cart || 0 === CartProduct::quantity( $cart->id(), $id_product, $id_product_attribute ) ) {
			return array( __( 'This product is not in your cart.', 'bs-store' ) );
		}
		$done = CartProduct::remove( $cart->id(), $id_product, $id_product_attribute );
		$done = Customization::remove_for_line( $cart->id(), $id_product, $id_product_attribute ) && $done;
		if ( ! $done ) {
			return array( __( 'Your cart could not be saved. Please try again.', 'bs-store' ) );
		}

		return $this->touch( $cart );
	}

	/**
	 * Lines as the storefront shows them (the "items" of the cart summary).
	 *
	 * @return array<int,array<string,mixed>>
	 */
	public function lines(): array {
		$items  = array();
		$cart   = $this->current();
		$custom = null === $cart ? array() : ( new CustomizationService( $this->db ) )->for_cart( $cart->id() );
		foreach ( $this->priced_lines() as $line ) {
			$product  = $line['product'];
			$total    = $this->calculator()->line_total( $line['price'], $line['quantity'] );
			$total    = $this->display_tax_incl() ? $total['incl'] : $total['excl'];
			$unit     = $line['price']->price();
			$image_id = $this->products->cover_attachment_id( $product->id() );
			$image    = StoreImages::current()->src( $image_id, 'cart' );
			$items[]  = array(
				'key'                  => CartRules::line_key( $product->id(), $line['id_product_attribute'] ),
				'id_product'           => $product->id(),
				'id_product_attribute' => $line['id_product_attribute'],
				'name'                 => (string) $product->get( 'name' ),
				'attributes'           => $this->attribute_text( $line['id_product_attribute'] ),
				'image'                => $image['url'] ?? '',
				'image_width'          => $image['width'] ?? 0,
				'image_height'         => $image['height'] ?? 0,
				'url'                  => $this->url( $product ),
				'quantity'             => $line['quantity'],
				'minimal_quantity'     => $line['minimal_quantity'],
				'unit_price'           => $unit,
				'unit_price_formatted' => $this->prices->format( $unit, $this->context() ),
				'total'                => $total,
				'total_formatted'      => $this->prices->format( $total, $this->context() ),
				'available'            => '' === $this->line_error( $line ),
				'customizations'       => self::customization_texts( $custom[ CartRules::line_key( $product->id(), $line['id_product_attribute'] ) ] ?? array() ),
			);
		}

		return $items;
	}

	/**
	 * Personalisation of a line as the customer sees it: field name and text (an image is named, not shown).
	 *
	 * @param array<int,array{product:string,name:string,type:int,value:string}> $values Values (CustomizationService::for_cart()).
	 * @return array<int,array{product:string,name:string,value:string}>
	 */
	public static function customization_texts( array $values ): array {
		return array_map(
			static fn( array $value ): array => array(
				'product' => $value['product'],
				'name'    => $value['name'],
				'value'   => CustomizationService::TYPE_FILE === $value['type'] ? __( 'Image added', 'bs-store' ) : $value['value'],
			),
			$values
		);
	}

	/**
	 * Lines with both unit prices and both line totals, for the cart rules (CartRuleService).
	 *
	 * @return array<int,array{id_product:int,id_product_attribute:int,quantity:int,price_excl:float,price_incl:float,total_excl:float,total_incl:float}>
	 */
	public function priced_items(): array {
		$items = array();
		foreach ( $this->priced_lines() as $line ) {
			$total   = $this->calculator()->line_total( $line['price'], $line['quantity'] );
			$items[] = array(
				'id_product'           => $line['product']->id(),
				'id_product_attribute' => $line['id_product_attribute'],
				'quantity'             => $line['quantity'],
				'price_excl'           => $line['price']->price_excl,
				'price_incl'           => $line['price']->price_incl,
				'total_excl'           => $total['excl'],
				'total_incl'           => $total['incl'],
			);
		}

		return $items;
	}

	/**
	 * Priced lines with their line total, in the order of lines(): what an order copies when it is placed.
	 *
	 * @return array<int,array<string,mixed>> priced line (product, id_product_attribute, quantity, price PriceResult, weight, is_virtual, …) + total {excl, incl}.
	 */
	public function order_lines(): array {
		return array_map(
			fn( array $line ): array => $line + array( 'total' => $this->calculator()->line_total( $line['price'], $line['quantity'] ) ),
			$this->priced_lines()
		);
	}

	/**
	 * Every total of the cart (CartCalculator::totals()) plus id_carrier: the carrier the shipping was priced with.
	 *
	 * @param array<int,array{name:string,value_tax_excl:float,value_tax_incl:float,free_shipping:bool}> $discounts Discounts (cart rules) already worked out.
	 * @return array<string,mixed>
	 */
	public function totals( array $discounts = array() ): array {
		$lines   = $this->priced_lines();
		$carrier = $this->chosen_carrier( $discounts );
		$cart    = $this->current();
		$gift    = null !== $cart && 1 === (int) $cart->get( 'gift' ) && '1' === $this->config->get( 'BS_GIFT_WRAPPING', '0' );

		return $this->calculator( null === $carrier ? 0.0 : (float) $carrier['tax_rate'] )->totals( $lines, null === $carrier ? 0.0 : (float) $carrier['price_excl'], $discounts, $gift )
			+ array( 'id_carrier' => null === $carrier ? 0 : (int) $carrier['id_carrier'] );
	}

	/**
	 * Carriers that can deliver the cart to its delivery address (else to the default country), with their price.
	 * Empty for a cart with nothing to ship.
	 *
	 * Carriers billed by price ranges use the products total before discounts, as thirty bees does.
	 *
	 * @param array<int,array<string,mixed>> $discounts Unused since ranges ignore discounts; kept for the callers.
	 * @return array<int,array{id_carrier:int,id_reference:int,name:string,delay:string,price_excl:float,price_incl:float,price:float,price_formatted:string,tax_rate:float}>
	 */
	public function available_carriers( array $discounts = array() ): array { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.Found -- kept for its six callers.
		$lines = $this->priced_lines();
		if ( array() === $lines || array() === array_filter( $lines, static fn( array $line ): bool => empty( $line['is_virtual'] ) ) ) {
			return array();
		}
		$context  = $this->context();
		$found    = ShippingCalculator::create( $this->config )->carriers_for( $this->zone(), $this->group_ids(), $this->calculator()->shipping_input( $lines ) );
		$allowed  = $this->allowed_carrier_references( $lines );
		$carriers = array();
		foreach ( $found as $carrier ) {
			if ( null !== $allowed && ! in_array( (int) $carrier['id_reference'], $allowed, true ) ) {
				continue;
			}
			$rate       = $this->prices->tax_rate( (int) $carrier['id_tax_rules_group'], $context );
			$excl       = Money::round( (float) $carrier['price'], $context->precision, $context->round_mode );
			$incl       = Money::round( $excl * ( 1 + $rate / 100 ), $context->precision, $context->round_mode );
			$shown      = $this->display_tax_incl() ? $incl : $excl;
			$carriers[] = array(
				'id_carrier'      => (int) $carrier['id_carrier'],
				'id_reference'    => (int) $carrier['id_reference'],
				'name'            => (string) $carrier['name'],
				'delay'           => (string) ( $carrier['delay'] ?? '' ),
				'price_excl'      => $excl,
				'price_incl'      => $incl,
				'price'           => $shown,
				'price_formatted' => $this->prices->format( $shown, $context ),
				'tax_rate'        => $rate,
			);
		}

		return $carriers;
	}

	/**
	 * Chooses the carrier.
	 *
	 * @param int $id_carrier Carrier; must be one of available_carriers().
	 * @return string[] Errors.
	 */
	public function set_carrier( int $id_carrier ): array {
		$cart = $this->current();
		if ( null === $cart || ! in_array( $id_carrier, array_column( $this->available_carriers(), 'id_carrier' ), true ) ) {
			return array( __( 'This carrier cannot deliver your cart.', 'bs-store' ) );
		}
		$cart->set( 'id_carrier', $id_carrier );
		$cart->set( 'delivery_option', (string) wp_json_encode( array( (string) $cart->get( 'id_address_delivery' ) => $id_carrier . ',' ) ) );

		return $this->touch( $cart );
	}

	/**
	 * Sets the delivery and invoice addresses; both must belong to the logged-in customer.
	 *
	 * @param int $id_address_delivery Delivery address.
	 * @param int $id_address_invoice  Invoice address, 0 = the delivery address.
	 * @return string[] Errors.
	 */
	public function set_addresses( int $id_address_delivery, int $id_address_invoice = 0 ): array {
		$cart               = $this->current();
		$id_address_invoice = $id_address_invoice > 0 ? $id_address_invoice : $id_address_delivery;
		$customer_id        = null === $cart ? 0 : (int) $cart->get( 'id_customer' );
		foreach ( array( $id_address_delivery, $id_address_invoice ) as $id_address ) {
			$address = Address::find( $id_address );
			if ( 0 === $customer_id || null === $address || $customer_id !== (int) $address->get( 'id_customer' ) || 1 === (int) $address->get( 'deleted' ) ) {
				return array( __( 'This address cannot be used.', 'bs-store' ) );
			}
		}
		$cart->set( 'id_address_delivery', $id_address_delivery );
		$cart->set( 'id_address_invoice', $id_address_invoice );
		$this->cache = array();

		return CartProduct::set_address( $cart ) ? $this->touch( $cart ) : array( __( 'Your cart could not be saved. Please try again.', 'bs-store' ) );
	}

	/**
	 * Problems that stop the cart from being ordered: products no longer sold, out of stock, below their minimal quantity.
	 *
	 * @return string[] Errors.
	 */
	public function check_quantities(): array {
		$errors = array();
		foreach ( $this->priced_lines() as $line ) {
			$code = $this->line_error( $line );
			if ( '' !== $code ) {
				$errors[] = $this->message( $code, $line['product'], $line['minimal_quantity'] );
			}
		}

		return $errors;
	}

	/**
	 * The cart summary every storefront API response returns.
	 *
	 * @param string[]                       $errors    Errors of the request.
	 * @param array<int,array<string,mixed>> $discounts Discounts (cart rules) already worked out.
	 * @return array<string,mixed>
	 */
	public function summary( array $errors = array(), array $discounts = array() ): array {
		$items     = $this->lines();
		$totals    = $this->totals( $discounts );
		$incl      = $this->display_tax_incl();
		$context   = $this->context();
		$shown     = array(
			'products'  => $incl ? $totals['products_incl'] : $totals['products_excl'],
			'discounts' => $incl ? $totals['discounts_incl'] : $totals['discounts_excl'],
			'shipping'  => $incl ? $totals['shipping_incl'] : $totals['shipping_excl'],
			'wrapping'  => $incl ? $totals['wrapping_incl'] : $totals['wrapping_excl'],
			'tax'       => $totals['tax'],
			'total'     => $totals['paid_incl'],
		);
		$formatted = array();
		foreach ( array( 'products', 'discounts', 'shipping', 'tax', 'total' ) as $key ) {
			$formatted[ $key . '_formatted' ] = $this->prices->format( $shown[ $key ], $context );
		}
		if ( array() !== $items && ! $totals['is_virtual'] && 0 === $totals['id_carrier'] ) {
			$errors[] = __( 'No carrier can deliver this cart to your address.', 'bs-store' );
		}

		return array(
			'count'              => (int) array_sum( array_column( $items, 'quantity' ) ),
			'is_virtual'         => $totals['is_virtual'],
			'items'              => $items,
			'totals'             => $shown + $formatted,
			'prices_include_tax' => $incl,
			'errors'             => array_values( array_unique( array_map( 'strval', $errors ) ) ),
		);
	}

	/**
	 * Finds the cart of the request without creating one.
	 */
	private function resolve(): ?Cart {
		$from_cookie = $this->cookie_cart();
		$customer    = $this->user_id > 0 ? Customer::find_by_user( $this->user_id ) : null;
		if ( null === $customer ) {
			// A customer's cart is never reachable from a logged-out browser: it may hold their addresses. A guest's
			// cart is: the guest checkout gave it to the browser holding this cookie (guests never log in).
			return null !== $from_cookie && ( 0 === (int) $from_cookie->get( 'id_customer' ) || self::is_guest_cart( $from_cookie ) ) ? $from_cookie : null;
		}
		if ( null !== $from_cookie && $customer->id() === (int) $from_cookie->get( 'id_customer' ) ) {
			return $from_cookie;
		}
		// BS_CART_FOLLOWING: a customer who signs in finds the cart left on another visit; off, the cart stays with the browser.
		$last = '1' === $this->config->get( 'BS_CART_FOLLOWING', '0' ) ? $this->last_cart( $customer->id() ) : null;
		if ( null === $from_cookie || 0 !== (int) $from_cookie->get( 'id_customer' ) ) {
			return $last;
		}
		if ( null !== $last ) {
			if ( CartProduct::merge( $from_cookie->id(), $last ) ) {
				$from_cookie->delete();
			}

			return $last;
		}
		$this->attach( $from_cookie, $customer );

		return $from_cookie;
	}

	/**
	 * Whether a cart belongs to a guest customer (checkout without an account) who is not deleted.
	 *
	 * @param Cart $cart Cart.
	 */
	private static function is_guest_cart( Cart $cart ): bool {
		$customer = Customer::find( (int) $cart->get( 'id_customer' ) );

		return null !== $customer && 1 === (int) $customer->get( 'is_guest' ) && 0 === (int) $customer->get( 'deleted' );
	}

	/**
	 * The cart named by the cookie, when its secure key matches and it is not an order yet.
	 */
	private function cookie_cart(): ?Cart {
		$parsed = CartRules::parse_cookie( $this->cookie );
		$cart   = null === $parsed ? null : Cart::find( $parsed[0] );
		if ( null === $cart || ! CartRules::key_matches( (string) $cart->get( 'secure_key' ), $parsed[1] ) || (int) $cart->get( 'id_shop' ) !== $this->shop->shop_id() || $this->ordered( $cart->id() ) ) {
			return null;
		}

		return $cart;
	}

	/**
	 * Last cart of a customer in this shop that is not an order yet.
	 *
	 * @param int $id_customer Customer.
	 */
	private function last_cart( int $id_customer ): ?Cart {
		$orders = $this->orders_table();
		$cart   = Cart::table();
		$id     = null === $orders
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- custom table; must be fresh.
			? $this->db->get_var( $this->db->prepare( 'SELECT id_cart FROM %i WHERE id_customer = %d AND id_shop = %d ORDER BY date_upd DESC, id_cart DESC LIMIT 1', $cart, $id_customer, $this->shop->shop_id() ) )
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- custom tables; must be fresh.
			: $this->db->get_var( $this->db->prepare( 'SELECT c.id_cart FROM %i c WHERE c.id_customer = %d AND c.id_shop = %d AND NOT EXISTS (SELECT 1 FROM %i o WHERE o.id_cart = c.id_cart) ORDER BY c.date_upd DESC, c.id_cart DESC LIMIT 1', $cart, $id_customer, $this->shop->shop_id(), $orders ) );

		return null === $id ? null : Cart::find( (int) $id );
	}

	/**
	 * Gives a visitor's cart to the customer who just logged in, with their first address.
	 *
	 * @param Cart     $cart     Cart.
	 * @param Customer $customer Customer.
	 */
	private function attach( Cart $cart, Customer $customer ): void {
		$address = $this->first_address( $customer->id() );
		$cart->set( 'id_customer', $customer->id() );
		$cart->set( 'id_address_delivery', $address );
		$cart->set( 'id_address_invoice', $address );
		if ( $cart->save() ) {
			CartProduct::set_address( $cart );
		}
	}

	/**
	 * A new cart for the visitor, with a fresh secure key.
	 */
	private function create(): ?Cart {
		$customer = $this->user_id > 0 ? Customer::find_by_user( $this->user_id ) : null;
		$address  = null === $customer ? 0 : $this->first_address( $customer->id() );
		$cart     = new Cart(
			array(
				'id_shop'             => $this->shop->shop_id(),
				'id_shop_group'       => $this->shop->shop_group_id(),
				'id_currency'         => (int) $this->config->get( 'BS_CURRENCY_DEFAULT', '1' ),
				'id_customer'         => null === $customer ? 0 : $customer->id(),
				'id_address_delivery' => $address,
				'id_address_invoice'  => $address,
				'secure_key'          => wp_generate_password( CartRules::KEY_LENGTH, false, false ),
				'delivery_option'     => '',
				'gift_message'        => '',
			)
		);

		return $cart->save() ? $cart : null;
	}

	/**
	 * Saves the cart so its date shows it was used, and forgets what was read about it.
	 *
	 * @param Cart $cart Cart.
	 * @return string[] Errors.
	 */
	private function touch( Cart $cart ): array {
		$this->cache = array();
		if ( ! $cart->save() ) {
			return array( __( 'Your cart could not be saved. Please try again.', 'bs-store' ) );
		}
		StoreEvents::cart_changed( $cart, $this );

		return array();
	}

	/**
	 * Checks a change of a line with CartRules.
	 *
	 * @param Product|null             $product            Product, null when it does not exist.
	 * @param array<string,mixed>|null $combination        Combination row, null for none.
	 * @param int                      $current            Quantity in the cart now.
	 * @param int                      $target             Quantity after the change.
	 * @param bool                     $customization_done Whether a customization comes with the line.
	 * @return string[] Errors.
	 */
	private function check( ?Product $product, ?array $combination, int $current, int $target, bool $customization_done ): array {
		$minimal = $this->minimal_quantity( $product, $combination );
		$code    = CartRules::error(
			array(
				'found'               => null !== $product,
				'active'              => null !== $product && 1 === (int) $product->get( 'active' ),
				'available_for_order' => null !== $product && 1 === (int) $product->get( 'available_for_order' ),
				'catalog_mode'        => '1' === $this->config->get( 'BS_CATALOG_MODE', '0' ),
				'current'             => $current,
				'target'              => $target,
				'minimal_quantity'    => $minimal,
				'in_stock'            => null !== $product && $this->stock->is_available( $product->id(), null === $combination ? 0 : (int) $combination['id_product_attribute'], $target ),
				'needs_customization' => null !== $product && ! $customization_done && $this->has_required_customization( $product->id() ),
			)
		);

		return '' === $code || CartRules::ERROR_NOTHING === $code ? array() : array( $this->message( $code, $product, $minimal ) );
	}

	/**
	 * What stops a line already in the cart from being ordered, '' when nothing.
	 *
	 * @param array<string,mixed> $line Priced line.
	 */
	private function line_error( array $line ): string {
		$product = $line['product'];

		return CartRules::error(
			array(
				'found'               => true,
				'active'              => 1 === (int) $product->get( 'active' ),
				'available_for_order' => 1 === (int) $product->get( 'available_for_order' ),
				'catalog_mode'        => '1' === $this->config->get( 'BS_CATALOG_MODE', '0' ),
				'current'             => 0,
				'target'              => $line['quantity'],
				'minimal_quantity'    => $line['minimal_quantity'],
				'in_stock'            => $this->stock->is_available( $product->id(), $line['id_product_attribute'], $line['quantity'] ),
				'needs_customization' => false,
			)
		);
	}

	/**
	 * Message for the customer.
	 *
	 * @param string       $code    CartRules::ERROR_*.
	 * @param Product|null $product Product concerned.
	 * @param int          $minimal Minimal quantity.
	 */
	private function message( string $code, ?Product $product, int $minimal ): string {
		$name = null === $product ? '' : (string) $product->get( 'name' );

		return match ( $code ) {
			/* translators: %s: product name */
			CartRules::ERROR_UNAVAILABLE      => '' === $name ? __( 'This product is no longer available.', 'bs-store' ) : sprintf( __( '%s is no longer available.', 'bs-store' ), $name ),
			CartRules::ERROR_CATALOG_MODE     => __( 'Products cannot be ordered at the moment.', 'bs-store' ),
			CartRules::ERROR_CUSTOMIZATION    => __( 'Please fill in all of the required fields of this product first.', 'bs-store' ),
			/* translators: 1: minimal quantity, 2: product name */
			CartRules::ERROR_MINIMAL_QUANTITY => sprintf( __( 'You need to order at least %1$d of %2$s.', 'bs-store' ), $minimal, $name ),
			/* translators: %s: product name */
			default                           => sprintf( __( 'There are not enough of %s in stock.', 'bs-store' ), $name ),
		};
	}

	/**
	 * Lines of the cart with their product, unit price and the facts the totals need.
	 *
	 * @return array<int,array{product:Product,id_product_attribute:int,quantity:int,minimal_quantity:int,price:PriceResult,weight:float,width:float,height:float,depth:float,is_virtual:bool,additional_shipping_cost:float}>
	 */
	private function priced_lines(): array {
		if ( isset( $this->cache['lines'] ) ) {
			return $this->cache['lines'];
		}
		$cart  = $this->current();
		$rows  = null === $cart ? array() : CartProduct::lines( $cart->id() );
		$by    = array();
		$lines = array();
		foreach ( $rows as $row ) {
			$by[ $row['id_product'] ] = ( $by[ $row['id_product'] ] ?? 0 ) + $row['quantity'];
		}
		// shortcut: a few queries per line; fine for carts of a few dozen lines, batch them if carts grow larger.
		foreach ( $rows as $row ) {
			$product = $this->products->find( $row['id_product'] );
			if ( null === $product ) {
				self::log( 'Cart ' . $cart->id() . ' holds missing product ' . $row['id_product'] . '.' );
				continue;
			}
			$combination = $this->combination( $row['id_product'], $row['id_product_attribute'], false );
			$combination = is_array( $combination ) ? $combination : array();
			$lines[]     = array(
				'product'                  => $product,
				'id_product_attribute'     => $row['id_product_attribute'],
				'quantity'                 => $row['quantity'],
				'minimal_quantity'         => $this->minimal_quantity( $product, $combination ),
				'price'                    => $this->prices->price( $row['id_product'], $row['id_product_attribute'], $row['quantity'], $this->context( $by[ $row['id_product'] ] ) ),
				'weight'                   => (float) $product->get( 'weight' ) + (float) ( $combination['weight'] ?? 0 ),
				'width'                    => (float) $product->get( 'width' ),
				'height'                   => (float) $product->get( 'height' ),
				'depth'                    => (float) $product->get( 'depth' ),
				'is_virtual'               => 1 === (int) $product->get( 'is_virtual' ),
				'additional_shipping_cost' => (float) $product->get( 'additional_shipping_cost' ),
			);
		}
		$this->cache['lines'] = $lines;

		return $lines;
	}

	/**
	 * A combination of a product.
	 *
	 * @param int  $id_product           Product.
	 * @param int  $id_product_attribute Combination, 0 for none.
	 * @param bool $use_default          For 0, take the product's default combination (when it has combinations).
	 * @return array<string,mixed>|null|false The combination, null for a product used without one, false when the combination does not fit the product.
	 */
	private function combination( int $id_product, int $id_product_attribute, bool $use_default ) {
		$key = 'combinations-' . $id_product;
		if ( ! isset( $this->cache[ $key ] ) ) {
			$this->cache[ $key ] = array_column( $this->products->combinations( $id_product ), null, 'id_product_attribute' );
		}
		$combinations = $this->cache[ $key ];
		if ( 0 === $id_product_attribute ) {
			if ( array() === $combinations ) {
				return null;
			}
			if ( ! $use_default ) {
				return false;
			}
			$defaults = array_filter( $combinations, static fn( array $row ): bool => 1 === (int) $row['default_on'] );

			return array() === $defaults ? reset( $combinations ) : reset( $defaults );
		}

		return $combinations[ $id_product_attribute ] ?? false;
	}

	/**
	 * Minimal quantity of a product or of its combination.
	 *
	 * @param Product|null             $product     Product.
	 * @param array<string,mixed>|null $combination Combination.
	 */
	private function minimal_quantity( ?Product $product, ?array $combination ): int {
		if ( isset( $combination['minimal_quantity'] ) ) {
			return max( 1, (int) $combination['minimal_quantity'] );
		}

		return null === $product ? 1 : max( 1, (int) $product->get( 'minimal_quantity' ) );
	}

	/**
	 * Whether a product has customization fields that must be filled in.
	 *
	 * @param int $id_product Product.
	 */
	private function has_required_customization( int $id_product ): bool {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- custom table.
		return (int) $this->db->get_var( $this->db->prepare( 'SELECT COUNT(*) FROM %i WHERE id_product = %d AND %i = 1', $this->table( 'customization_field' ), $id_product, 'required' ) ) > 0;
	}

	/**
	 * Whether a customization was made for this product and is not in another cart.
	 *
	 * @param Customization|null $customization        Customization.
	 * @param int                $id_product           Product.
	 * @param int                $id_product_attribute Combination.
	 */
	private function customization_fits( ?Customization $customization, int $id_product, int $id_product_attribute ): bool {
		$cart = $this->current();

		return null !== $customization
			&& $id_product === (int) $customization->get( 'id_product' )
			&& $id_product_attribute === (int) $customization->get( 'id_product_attribute' )
			&& null !== $cart
			&& $cart->id() === (int) $customization->get( 'id_cart' );
	}

	/**
	 * "Group: value, Group: value" of a combination, in attribute group order.
	 *
	 * @param int $id_product_attribute Combination, 0 for none.
	 */
	private function attribute_text( int $id_product_attribute ): string {
		if ( 0 === $id_product_attribute ) {
			return '';
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- custom tables.
		$rows  = $this->db->get_results( $this->db->prepare( 'SELECT ag.public_name, ag.name AS group_name, a.name FROM %i pac JOIN %i a ON a.id_attribute = pac.id_attribute JOIN %i ag ON ag.id_attribute_group = a.id_attribute_group WHERE pac.id_product_attribute = %d ORDER BY ag.position, a.position', $this->table( 'product_attribute_combination' ), $this->table( 'attribute' ), $this->table( 'attribute_group' ), $id_product_attribute ), ARRAY_A );
		$parts = array();
		foreach ( is_array( $rows ) ? $rows : array() as $row ) {
			$parts[] = ( '' !== (string) $row['public_name'] ? $row['public_name'] : $row['group_name'] ) . ': ' . $row['name'];
		}

		return implode( ', ', $parts );
	}

	/**
	 * URL of a product page.
	 *
	 * @param Product $product Product.
	 */
	private function url( Product $product ): string {
		if ( null !== $this->product_url ) {
			return (string) ( $this->product_url )( $product );
		}
		// shortcut: {categories} is filled with the default category only; pass the storefront's URL builder as $product_url for full paths.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- custom table.
		$category = (string) $this->db->get_var( $this->db->prepare( 'SELECT link_rewrite FROM %i WHERE id_category = %d', $this->table( 'category' ), (int) $product->get( 'id_category_default' ) ) );
		$path     = RouteRules::build(
			(string) $this->config->get( 'BS_ROUTE_product_rule', '{categories:/}{rewrite}' ),
			array(
				'id'         => $product->id(),
				'rewrite'    => $product->get( 'link_rewrite' ),
				'reference'  => $product->get( 'reference' ),
				'category'   => $category,
				'categories' => $category,
			)
		);

		return home_url( '/' . $this->config->get( 'BS_STORE_BASE_SLUG', 'shop' ) . '/' . $path );
	}

	/**
	 * The carrier the shipping is priced with: the one chosen when it still can deliver, else the first one offered.
	 *
	 * @param array<int,array<string,mixed>> $discounts Discounts.
	 * @return array<string,mixed>|null
	 */
	private function chosen_carrier( array $discounts ): ?array {
		$carriers = $this->available_carriers( $discounts );
		$cart     = $this->current();
		$wanted   = null === $cart ? 0 : (int) $cart->get( 'id_carrier' );
		foreach ( $carriers as $carrier ) {
			if ( $carrier['id_carrier'] === $wanted ) {
				return $carrier;
			}
		}

		return $carriers[0] ?? null;
	}

	/**
	 * Carrier references every product of the cart may be shipped with; null when no product restricts it.
	 *
	 * @param array<int,array<string,mixed>> $lines Lines.
	 * @return int[]|null
	 */
	private function allowed_carrier_references( array $lines ): ?array {
		$allowed = null;
		foreach ( $lines as $line ) {
			$references = Association::ids( 'product_carrier', 'id_product', $line['product']->id(), 'id_carrier_reference' );
			if ( array() !== $references ) {
				$allowed = null === $allowed ? $references : array_values( array_intersect( $allowed, $references ) );
			}
		}

		return $allowed;
	}

	/**
	 * Zone of the delivery address (its state's zone first), else of the default country.
	 */
	private function zone(): int {
		$address = $this->delivery_address();
		if ( null !== $address && (int) $address->get( 'id_state' ) > 0 ) {
			$state = State::find( (int) $address->get( 'id_state' ) );
			if ( null !== $state && (int) $state->get( 'id_zone' ) > 0 ) {
				return (int) $state->get( 'id_zone' );
			}
		}
		$country = Country::find( null !== $address ? (int) $address->get( 'id_country' ) : (int) $this->config->get( 'BS_COUNTRY_DEFAULT', '0' ) );

		return null === $country ? 0 : (int) $country->get( 'id_zone' );
	}

	/**
	 * Whether the customer's groups may see the product (a category of it is open to one of them), as the shop pages
	 * check: a product hidden from the customer cannot be added through the API by its id either.
	 *
	 * @param int $id_product Product.
	 */
	private function visible_to_customer( int $id_product ): bool {
		$products = clone $this->products;
		$products->limit_to_groups( $this->group_ids() );

		return $products->visible( $id_product );
	}

	/**
	 * Customer groups of the visitor: the customer's groups, or the visitors' group.
	 *
	 * @return int[]
	 */
	private function group_ids(): array {
		$customer = $this->user_id > 0 ? Customer::find_by_user( $this->user_id ) : null;
		if ( null === $customer ) {
			return array( (int) $this->config->get( 'BS_UNIDENTIFIED_GROUP', '1' ) );
		}
		$groups = Association::ids( 'customer_group', 'id_customer', $customer->id(), 'id_group' );

		return array() === $groups ? array( (int) $customer->get( 'id_default_group' ) ) : $groups;
	}

	/**
	 * Delivery address of the cart, null when none is set.
	 */
	private function delivery_address(): ?Address {
		if ( ! array_key_exists( 'address', $this->cache ) ) {
			$cart                   = $this->current();
			$id                     = null === $cart ? 0 : (int) $cart->get( 'id_address_delivery' );
			$this->cache['address'] = $id > 0 ? Address::find( $id ) : null;
		}

		return $this->cache['address'];
	}

	/**
	 * First address of a customer that is not deleted, 0 for none.
	 *
	 * @param int $id_customer Customer.
	 */
	private function first_address( int $id_customer ): int {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- custom table.
		return (int) $this->db->get_var( $this->db->prepare( 'SELECT id_address FROM %i WHERE id_customer = %d AND deleted = 0 AND active = 1 ORDER BY id_address LIMIT 1', Address::table(), $id_customer ) );
	}

	/**
	 * Price context of the cart: the default one with the delivery address, the cart and the quantity already in it.
	 *
	 * @param int $cart_quantity Quantity of the product (all its combinations) in the cart.
	 */
	private function context( int $cart_quantity = 0 ): PriceContext {
		$base    = $this->prices->default_context();
		$address = $this->delivery_address();
		$cart    = $this->current();

		return new PriceContext(
			id_shop: $base->id_shop,
			id_currency: $base->id_currency,
			default_currency: $base->default_currency,
			conversion_rate: $base->conversion_rate,
			id_country: null === $address ? $base->id_country : (int) $address->get( 'id_country' ),
			id_state: null === $address ? $base->id_state : (int) $address->get( 'id_state' ),
			postcode: null === $address ? $base->postcode : (string) $address->get( 'postcode' ),
			id_group: $base->id_group,
			group_reduction: $base->group_reduction,
			price_display_method: $base->price_display_method,
			id_customer: $base->id_customer,
			id_cart: null === $cart ? 0 : $cart->id(),
			cart_quantity: $cart_quantity,
			qty_discount_on_combination: $base->qty_discount_on_combination,
			use_tax: $base->use_tax,
			use_ecotax: $base->use_ecotax,
			priorities: $base->priorities,
			precision: $base->precision,
			round_mode: $base->round_mode,
			now: $base->now
		);
	}

	/**
	 * Whether the customer group sees prices with tax.
	 */
	private function display_tax_incl(): bool {
		return PriceContext::DISPLAY_TAX_EXCL !== $this->prices->default_context()->price_display_method;
	}

	/**
	 * Calculator with the shop's rounding and gift-wrapping settings.
	 *
	 * @param float $shipping_tax_rate Tax rate of the chosen carrier, in percent.
	 */
	private function calculator( float $shipping_tax_rate = 0.0 ): CartCalculator {
		$context = $this->prices->default_context();

		return new CartCalculator(
			array(
				'precision'         => $context->precision,
				'round_mode'        => $context->round_mode,
				'round_type'        => (int) $this->config->get( 'BS_ROUND_TYPE', (string) CartCalculator::ROUND_LINE ),
				'display_tax_incl'  => $this->display_tax_incl(),
				'shipping_tax_rate' => $shipping_tax_rate,
				'wrapping_price'    => (float) $this->config->get( 'BS_GIFT_WRAPPING_PRICE', '0' ),
				'wrapping_tax_rate' => $this->prices->tax_rate( (int) $this->config->get( 'BS_GIFT_WRAPPING_TAX_RULES_GROUP', '0' ), $this->context() ),
			)
		);
	}

	/**
	 * Whether a cart became an order.
	 *
	 * @param int $id_cart Cart.
	 */
	private function ordered( int $id_cart ): bool {
		$orders = $this->orders_table();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- custom table; must be fresh.
		return null !== $orders && (int) $this->db->get_var( $this->db->prepare( 'SELECT COUNT(*) FROM %i WHERE id_cart = %d', $orders, $id_cart ) ) > 0;
	}

	/**
	 * Name of the orders table, null while the orders section has not created it.
	 */
	private function orders_table(): ?string {
		if ( ! array_key_exists( 'orders_table', $this->cache ) ) {
			$orders = $this->table( 'orders' );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- checks for the table of another store section.
			$this->cache['orders_table'] = $this->db->get_var( $this->db->prepare( 'SHOW TABLES LIKE %s', $this->db->esc_like( $orders ) ) ) === $orders ? $orders : null;
		}

		return $this->cache['orders_table'];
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
