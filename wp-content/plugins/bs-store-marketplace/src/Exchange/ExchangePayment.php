<?php
/**
 * Paying the difference of an exchange through the store: a cart with one "Exchange surcharge" line, the store's
 * payment methods, a normal store order.
 *
 * @package BlazingSun\StoreMarketplace
 */

declare(strict_types=1);

namespace BlazingSun\StoreMarketplace\Exchange;

use BlazingSun\Store\Model\Association;
use BlazingSun\Store\Model\Cart;
use BlazingSun\Store\Model\CartProduct;
use BlazingSun\Store\Model\Product;
use BlazingSun\Store\Payment\PaymentResult;
use BlazingSun\Store\Service\CartRules;
use BlazingSun\Store\Service\CartService;
use BlazingSun\Store\Service\Configuration;
use BlazingSun\Store\Service\CustomizationService;
use BlazingSun\Store\Service\OrderServices;
use BlazingSun\Store\Service\PriceService;
use BlazingSun\Store\Service\ProductRepository;
use BlazingSun\Store\Service\ShopContext;
use BlazingSun\Store\Service\StockService;
use BlazingSun\StoreMarketplace\Model\Seller;
use BlazingSun\StoreMarketplace\Service\Log;
use Closure;
use wpdb;

/**
 * Like BS Booking: the line carries a personalisation entry ("Exchange #12: … for …"), so the cart, the order, its
 * emails and invoice show what was paid for; the price comes from a specific price of that cart only. The surcharge
 * product is a hidden virtual product the plugin creates once (price 0, not in the catalogue or search). Nothing is
 * shipped, so no carrier is charged, and cash on delivery / payment in the shop are never offered for it.
 */
final class ExchangePayment {

	/** Option holding the surcharge product id. */
	public const PRODUCT_OPTION = 'bs_store_mp_exchange_product';

	/** Payment methods never offered for a surcharge: nobody delivers anything, nobody comes to the shop. */
	private const NOT_FOR_SURCHARGE = array( 'cashondelivery', 'storepayment' );

	/**
	 * Constructor.
	 *
	 * @param wpdb          $db     WordPress database.
	 * @param Configuration $config Store settings.
	 * @param ShopContext   $shop   Current shop.
	 * @param Closure       $orders fn(): OrderServices — the store's order and payment services.
	 */
	public function __construct(
		private readonly wpdb $db,
		private readonly Configuration $config,
		private readonly ShopContext $shop,
		private readonly Closure $orders
	) {}

	/**
	 * Methods a surcharge may be paid with.
	 *
	 * @param array<string,mixed> $methods Methods by id.
	 * @return array<string,mixed>
	 */
	public static function allowed( array $methods ): array {
		return array_diff_key( $methods, array_flip( self::NOT_FOR_SURCHARGE ) );
	}

	/**
	 * Filter bs_store_payment_methods: an exchange cart keeps only the methods allowed for a surcharge (also when the
	 * payer reaches the cart through the store's own checkout).
	 *
	 * @param mixed $methods Methods by id.
	 * @param mixed $cart    Cart.
	 * @return mixed
	 */
	public function filter_methods( $methods, $cart ) {
		return is_array( $methods ) && $cart instanceof Cart && $this->is_exchange_cart( $cart->id() ) ? self::allowed( $methods ) : $methods;
	}

	/**
	 * Whether a cart holds the surcharge line.
	 *
	 * @param int $id_cart Cart.
	 */
	public function is_exchange_cart( int $id_cart ): bool {
		$product = $this->product_id( false );

		return $product > 0 && CartProduct::quantity( $id_cart, $product, 0 ) > 0;
	}

	/**
	 * The surcharge product; created when missing and $create.
	 *
	 * @param bool $create Create it when it does not exist.
	 */
	public function product_id( bool $create = true ): int {
		$id = (int) get_option( self::PRODUCT_OPTION, 0 );
		if ( $id > 0 && null !== Product::find( $id ) ) {
			return $id;
		}

		return $create ? $this->create_product() : 0;
	}

	/**
	 * Creates the hidden surcharge product in the home category (so every customer group may buy it).
	 */
	private function create_product(): int {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- custom table; once.
		$home    = (int) $this->db->get_var( $this->db->prepare( 'SELECT id_category FROM %i WHERE is_root_category = 1 ORDER BY id_category LIMIT 1', $this->db->prefix . 'bs_store_category' ) );
		$home    = $home > 0 ? $home : 2;
		$product = new Product(
			array(
				'name'                => __( 'Exchange surcharge', 'bs-store-marketplace' ),
				'link_rewrite'        => 'exchange-surcharge',
				'price'               => 0,
				'is_virtual'          => 1,
				'active'              => 1,
				'available_for_order' => 1,
				'show_price'          => 1,
				'visibility'          => 'none',
				'condition'           => 'new',
				'id_category_default' => $home,
				'id_tax_rules_group'  => 0,
			)
		);
		if ( ! $product->save() || ! Association::replace( 'category_product', 'id_product', $product->id(), 'id_category', array( $home ) ) ) {
			Log::write( 'The exchange surcharge product could not be created.' );
			return 0;
		}
		( new StockService( $this->db, $this->config, $this->shop ) )->set_out_of_stock( $product->id(), StockService::OUT_OF_STOCK_ALLOW );
		update_option( self::PRODUCT_OPTION, $product->id(), false );

		return $product->id();
	}

	/**
	 * The payer's cart of an exchange: the one already made (not ordered yet), or a new one with the surcharge line.
	 *
	 * @param Exchange $exchange Accepted exchange whose payer is $payer.
	 * @param Seller   $payer    Payer.
	 * @return Cart|null Null when it cannot be made (logged).
	 */
	public function cart( Exchange $exchange, Seller $payer ): ?Cart {
		$address = (int) $exchange->of( 'id_address', (string) $exchange->get( 'payer' ) );
		$cart    = Cart::find( (int) $exchange->get( 'id_cart' ) );
		if ( null !== $cart && (int) $cart->get( 'id_customer' ) === (int) $payer->get( 'id_customer' ) && null === ( $this->orders )()->orders->find_by_cart( $cart->id() ) ) {
			$cart->set( 'id_address_delivery', $address );
			$cart->set( 'id_address_invoice', $address );
			if ( ! $cart->save() || ! CartProduct::set_address( $cart ) ) {
				Log::write( 'Exchange ' . $exchange->id() . ': the address of cart ' . $cart->id() . ' was not changed.' );
			}
			$this->price( $exchange, $cart );
			return $cart;
		}
		$product = $this->product_id();
		$cart    = new Cart(
			array(
				'id_shop'             => $this->shop->shop_id(),
				'id_shop_group'       => $this->shop->shop_group_id(),
				'id_currency'         => (int) $exchange->get( 'id_currency' ),
				'id_customer'         => (int) $payer->get( 'id_customer' ),
				'id_address_delivery' => $address,
				'id_address_invoice'  => $address,
				'secure_key'          => wp_generate_password( CartRules::KEY_LENGTH, false, false ),
				'delivery_option'     => '',
				'gift_message'        => '',
			)
		);
		if ( 0 === $product || ! $cart->save() ) {
			Log::write( 'Exchange ' . $exchange->id() . ': the payment cart could not be made.' );
			return null;
		}

		return $this->fill( $exchange, $cart, $payer, $product ) ? $cart : null;
	}

	/**
	 * Adds the personalised surcharge line, prices it and links the cart to the exchange.
	 *
	 * @param Exchange $exchange Exchange.
	 * @param Cart     $cart     New cart.
	 * @param Seller   $payer    Payer.
	 * @param int      $product  Surcharge product.
	 */
	private function fill( Exchange $exchange, Cart $cart, Seller $payer, int $product ): bool {
		$this->price( $exchange, $cart );
		$custom = new CustomizationService( $this->db );
		/* translators: 1: exchange number, 2: product given, 3: product received. */
		$label  = sprintf( __( 'Exchange #%1$d: %2$s for %3$s', 'bs-store-marketplace' ), $exchange->id(), ExchangeMail::product_name( (int) $exchange->get( 'id_product_a' ) ), ExchangeMail::product_name( (int) $exchange->get( 'id_product_b' ) ) );
		$id     = $custom->save( $cart->id(), $product, 0, array( $this->field() => mb_substr( $label, 0, 255 ) ), array() );
		$carts  = new CartService( $this->db, $this->config, $this->shop, new PriceService( $this->db, $this->config, $this->shop->shop_id() ), new ProductRepository( $this->db ), new StockService( $this->db, $this->config, $this->shop ), $cart->id() . ':' . $cart->get( 'secure_key' ), (int) $payer->get( 'id_user' ) );
		$errors = 0 === $id ? array( 'personalisation' ) : $carts->add( $product, 0, 1, $id );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- custom table; the cart only goes to an exchange still waiting for payment.
		$linked = 1 === (int) $this->db->query( $this->db->prepare( 'UPDATE %i SET id_cart = %d WHERE id_exchange = %d AND state = %s AND id_order = 0', Exchange::table(), $cart->id(), $exchange->id(), ExchangeRules::ACCEPTED ) );
		if ( array() !== $errors || ! $linked ) {
			Log::write( 'Exchange ' . $exchange->id() . ': the payment cart ' . $cart->id() . ' was not filled: ' . implode( ' ', $errors ) );
			return false;
		}
		$exchange->set( 'id_cart', $cart->id() );

		return true;
	}

	/**
	 * Sets the price of the surcharge line in this cart only (a specific price of the cart), replacing an older one.
	 *
	 * @param Exchange $exchange Exchange.
	 * @param Cart     $cart     Cart.
	 */
	private function price( Exchange $exchange, Cart $cart ): void {
		$table   = $this->db->prefix . 'bs_store_specific_price';
		$product = $this->product_id();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- custom table.
		$this->db->delete(
			$table,
			array(
				'id_cart'    => $cart->id(),
				'id_product' => $product,
			),
			array( '%d', '%d' )
		);
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- custom table.
		$done = $this->db->insert(
			$table,
			array(
				'id_cart'        => $cart->id(),
				'id_product'     => $product,
				'id_shop'        => 0,
				'price'          => (float) $exchange->get( 'amount' ),
				'from_quantity'  => 1,
				'reduction'      => 0,
				'reduction_type' => 'amount',
			),
			array( '%d', '%d', '%d', '%f', '%d', '%f', '%s' )
		);
		if ( false === $done ) {
			Log::write( 'Exchange ' . $exchange->id() . ': the price of cart ' . $cart->id() . ' was not set: ' . $this->db->last_error );
		}
	}

	/**
	 * Methods the payer may choose for the cart: id => [title, description].
	 *
	 * @param Cart $cart Exchange cart.
	 * @return array<string,array{title:string,description:string}>
	 */
	public function methods( Cart $cart ): array {
		$services = ( $this->orders )();
		$out      = array();
		foreach ( $services->payments->available_methods( $cart, $services->orders->totals_for( $cart ) ) as $id => $method ) {
			$out[ $id ] = array(
				'title'       => $method->title(),
				'description' => $method->description(),
			);
		}

		return $out;
	}

	/**
	 * Starts the payment with a method, like the store's "Place order".
	 *
	 * @param Exchange $exchange Exchange.
	 * @param Cart     $cart     Its cart.
	 * @param string   $method   Method id.
	 */
	public function start( Exchange $exchange, Cart $cart, string $method ): PaymentResult {
		$services = ( $this->orders )();
		$totals   = $services->orders->totals_for( $cart );
		if ( abs( (float) $totals['paid_incl'] - (float) $exchange->get( 'amount' ) ) >= 0.005 ) {
			Log::write( 'Exchange ' . $exchange->id() . ': cart ' . $cart->id() . ' totals ' . (float) $totals['paid_incl'] . ' instead of ' . (float) $exchange->get( 'amount' ) . '.' );
			return PaymentResult::failed( array( __( 'The amount to pay could not be prepared. Please contact us.', 'bs-store-marketplace' ) ) );
		}

		return $services->payments->start( $method, $cart, $totals );
	}

	/**
	 * Services of the store's orders.
	 */
	public function orders(): OrderServices {
		return ( $this->orders )();
	}

	/**
	 * The order line of the surcharge in the payment order (0 when there is none).
	 *
	 * @param int $id_order Order.
	 */
	public function detail_of( int $id_order ): int {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- custom table.
		return $id_order > 0 ? (int) $this->db->get_var( $this->db->prepare( 'SELECT id_order_detail FROM %i WHERE id_order = %d AND product_id = %d ORDER BY id_order_detail LIMIT 1', $this->db->prefix . 'bs_store_order_detail', $id_order, $this->product_id( false ) ) ) : 0;
	}

	/**
	 * The personalisation field the surcharge line uses (made once, like BS Booking's).
	 */
	private function field(): int {
		$table = $this->db->prefix . 'bs_store_customization_field';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- custom table.
		$id = (int) $this->db->get_var( $this->db->prepare( 'SELECT id_customization_field FROM %i WHERE id_product = 0 AND name = %s ORDER BY id_customization_field LIMIT 1', $table, 'Exchange' ) );
		if ( $id > 0 ) {
			return $id;
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- custom table.
		$done = $this->db->insert(
			$table,
			array(
				'id_product' => 0,
				'type'       => 1,
				'required'   => 0,
				'name'       => 'Exchange',
			),
			array( '%d', '%d', '%d', '%s' )
		);
		if ( false === $done ) {
			Log::write( 'Creating the exchange personalisation field failed: ' . $this->db->last_error );
			return 0;
		}

		return (int) $this->db->insert_id;
	}
}
