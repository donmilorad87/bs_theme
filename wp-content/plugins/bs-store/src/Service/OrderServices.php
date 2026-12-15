<?php
/**
 * Builds the order and payment services together, once per request.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Service;

use BlazingSun\Store\Controller\CartController;
use BlazingSun\Store\Model\Cart;
use BlazingSun\Store\Model\Customer;
use BlazingSun\Store\Model\Order;
use BlazingSun\Store\Payment\Methods\BankWire;
use BlazingSun\Store\Payment\Methods\CashOnDelivery;
use BlazingSun\Store\Payment\Methods\PayPal;
use BlazingSun\Store\Payment\Methods\StorePayment;
use BlazingSun\Store\Payment\Methods\Stripe;
use BlazingSun\Store\Payment\PaymentUrls;
use wpdb;

/**
 * Usage: $services = OrderServices::build( $wpdb, $config, $shop ); then $services->orders, ->payments, ->states, …
 * Building does no database work.
 */
final class OrderServices {

	/**
	 * Constructor.
	 *
	 * @param OrderService        $orders         Places orders.
	 * @param OrderStateService   $states         Changes order statuses.
	 * @param PaymentService      $payments       Payment methods.
	 * @param OrderPaymentService $order_payments Payments of an order.
	 * @param OrderSlipService    $slips          Credit slips.
	 * @param OrderReturnService  $returns        Merchandise returns.
	 * @param OrderMessageService $messages       Order messages.
	 * @param OrderStock          $stock          Order quantities for the stock screens.
	 * @param OrderMailer         $mailer         Emails.
	 * @param StockService        $stock_service  Quantities for sale of the current shop.
	 * @param OrderEditor         $editor         Back-office changes to placed orders.
	 */
	private function __construct(
		public readonly OrderService $orders,
		public readonly OrderStateService $states,
		public readonly PaymentService $payments,
		public readonly OrderPaymentService $order_payments,
		public readonly OrderSlipService $slips,
		public readonly OrderReturnService $returns,
		public readonly OrderMessageService $messages,
		public readonly OrderStock $stock,
		public readonly OrderMailer $mailer,
		public readonly StockService $stock_service,
		public readonly OrderEditor $editor
	) {}

	/**
	 * Builds everything.
	 *
	 * @param wpdb          $db         WordPress database object.
	 * @param Configuration $config     Store settings of the current shop.
	 * @param ShopContext   $shop       Current shop.
	 * @param object|null   $cart_rules Service\CartRuleService (vouchers); null: orders have no vouchers.
	 */
	public static function build( wpdb $db, Configuration $config, ShopContext $shop, ?object $cart_rules = null ): self {
		$order_stock    = new OrderStock( $db );
		$manager        = new StockManager( $db, $config, array( $order_stock, 'client_orders' ) );
		$stock          = new StockService( $db, $config, $shop, $manager );
		$payments       = null;
		$mailer         = new OrderMailer(
			$config,
			dirname( __DIR__, 2 ) . '/templates/email/layout.php',
			static function ( Order $order ) use ( &$payments ): array {
				return $payments instanceof PaymentService ? $payments->instructions( $order ) : array(
					'text'    => '',
					'details' => array(),
				);
			}
		);
		$taxes          = new OrderTaxes( $db );
		$order_payments = new OrderPaymentService( $db );
		$states         = new OrderStateService( $db, $config, $stock, $manager, $order_payments, $mailer, $taxes );
		$messages       = new OrderMessageService( $mailer, (int) $config->get( 'BS_MAIL_EMAIL_MESSAGE', '0' ) );
		$orders         = new OrderService( $db, $config, self::carts( $db, $config, $shop, $stock ), $stock, $states, $order_payments, new CartRuleSource( $cart_rules ), $mailer, $taxes, $messages );
		$urls           = new PaymentUrls( rest_url( CartController::API_NAMESPACE . '/' ), StoreLinks::current()->cart() );
		$payments       = new PaymentService(
			$db,
			$config,
			array(
				new CashOnDelivery( $config, $orders, $urls ),
				new StorePayment( $config, $orders, $urls ),
				new BankWire( $config, $orders, $urls ),
				new Stripe( $config, $orders, $urls ),
				new PayPal( $config, $orders, $urls ),
			)
		);

		return new self(
			$orders,
			$states,
			$payments,
			$order_payments,
			new OrderSlipService( $db, $stock, $states, $mailer ),
			new OrderReturnService( $db, $config, $states, $mailer ),
			$messages,
			$order_stock,
			$mailer,
			$stock,
			new OrderEditor( $db, $config, $stock, $states, $taxes, $mailer )
		);
	}

	/**
	 * fn( Cart ): CartService — the cart service of one cart, priced for the cart's customer.
	 *
	 * @param wpdb          $db     WordPress database object.
	 * @param Configuration $config Store settings.
	 * @param ShopContext   $shop   Current shop.
	 * @param StockService  $stock  Quantities.
	 */
	private static function carts( wpdb $db, Configuration $config, ShopContext $shop, StockService $stock ): \Closure {
		return static function ( Cart $cart ) use ( $db, $config, $shop, $stock ): CartService {
			$customer = Customer::find( (int) $cart->get( 'id_customer' ) );
			$user     = null === $customer ? 0 : (int) $customer->get( 'id_user' );
			$prices   = new PriceService( $db, $config, $shop->shop_id() );
			// PriceService takes the customer group from the current user; a payment webhook has none, so the
			// prices are worked out once as the cart's customer, then the request goes back to its own user.
			$previous = get_current_user_id();
			if ( $previous !== $user ) {
				wp_set_current_user( $user );
			}
			$prices->default_context();
			if ( $previous !== $user ) {
				wp_set_current_user( $previous );
			}

			return new CartService( $db, $config, $shop, $prices, new ProductRepository( $db ), $stock, $cart->id() . ':' . $cart->get( 'secure_key' ), $user );
		};
	}
}
