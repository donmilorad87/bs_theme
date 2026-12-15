<?php
/**
 * The exchange services of the current request, built once from the store's and the marketplace's services.
 *
 * @package BlazingSun\StoreMarketplace
 */

declare(strict_types=1);

namespace BlazingSun\StoreMarketplace\Exchange;

use BlazingSun\Store\Service\Configuration;
use BlazingSun\Store\Service\PriceService;
use BlazingSun\Store\Service\ShopContext;
use BlazingSun\Store\Service\StockService;
use BlazingSun\StoreMarketplace\Service\SellerMailer;
use Closure;
use LogicException;
use wpdb;

/**
 * Store screens build their pages with a fixed constructor (CustomScreenInterface), so they read the services here.
 */
final class Exchanges {

	/**
	 * Services of this request.
	 *
	 * @var self|null
	 */
	private static ?self $current = null;

	/**
	 * Constructor.
	 *
	 * @param ExchangeService  $service  Negotiation and steps.
	 * @param ExchangePayment  $payment  Payment of the difference.
	 * @param ExchangeCheckout $checkout Checkout page and API.
	 * @param PriceService     $prices   Prices of the current visitor.
	 */
	public function __construct(
		public readonly ExchangeService $service,
		public readonly ExchangePayment $payment,
		public readonly ExchangeCheckout $checkout,
		public readonly PriceService $prices
	) {}

	/**
	 * Builds the services and keeps them for the request.
	 *
	 * @param wpdb          $db     WordPress database.
	 * @param Configuration $config Store settings.
	 * @param ShopContext   $shop   Current shop.
	 * @param Closure       $orders fn(): OrderServices of the store.
	 * @param SellerMailer  $mailer Marketplace mailer.
	 */
	public static function boot( wpdb $db, Configuration $config, ShopContext $shop, Closure $orders, SellerMailer $mailer ): self {
		$stock   = new ExchangeStock( $db, new StockService( $db, $config, $shop ), '1' === $config->get( 'BS_STOCK_MANAGEMENT', '1' ) );
		$service = new ExchangeService( $db, $config, $stock, new ExchangeMail( $mailer ) );
		$payment = new ExchangePayment( $db, $config, $shop, $orders );

		self::$current = new self( $service, $payment, new ExchangeCheckout( $service, $payment, $config ), new PriceService( $db, $config, $shop->shop_id() ) );

		return self::$current;
	}

	/**
	 * Services of this request.
	 *
	 * @throws LogicException Before the store has started.
	 */
	public static function get(): self {
		if ( null === self::$current ) {
			throw new LogicException( 'BS Exchange is not running.' );
		}

		return self::$current;
	}
}
