<?php
/**
 * The marketplace services of the current request, built once from the store's own services.
 *
 * @package BlazingSun\StoreMarketplace
 */

declare(strict_types=1);

namespace BlazingSun\StoreMarketplace;

use BlazingSun\Store\Service\Configuration;
use BlazingSun\Store\Service\CustomizationService;
use BlazingSun\Store\Service\ShopContext;
use BlazingSun\Store\Service\StockService;
use BlazingSun\StoreMarketplace\Service\MediaUploads;
use BlazingSun\StoreMarketplace\Service\SellerCatalog;
use BlazingSun\StoreMarketplace\Service\SellerMailer;
use BlazingSun\StoreMarketplace\Service\SellerOrders;
use BlazingSun\StoreMarketplace\Service\SellerProducts;
use BlazingSun\StoreMarketplace\Service\SellerService;
use LogicException;
use wpdb;

/**
 * Store screens build their pages with a fixed constructor (CustomScreenInterface), so they read the services here.
 */
final class Marketplace {

	/**
	 * Services of this request.
	 *
	 * @var self|null
	 */
	private static ?self $current = null;

	/**
	 * Constructor.
	 *
	 * @param Configuration  $config   Store settings.
	 * @param SellerService  $sellers  Sellers.
	 * @param SellerProducts $products Sellers' products.
	 * @param SellerOrders   $orders   Sellers' order parts.
	 * @param SellerCatalog  $catalog  Public reads.
	 * @param SellerMailer   $mailer   Emails.
	 */
	public function __construct(
		public readonly Configuration $config,
		public readonly SellerService $sellers,
		public readonly SellerProducts $products,
		public readonly SellerOrders $orders,
		public readonly SellerCatalog $catalog,
		public readonly SellerMailer $mailer
	) {}

	/**
	 * Builds the services for the current shop and keeps them for the request.
	 *
	 * @param wpdb          $db     WordPress database.
	 * @param Configuration $config Store settings of the current shop.
	 * @param ShopContext   $shop   Current shop.
	 */
	public static function boot( wpdb $db, Configuration $config, ShopContext $shop ): self {
		$uploads  = new MediaUploads( new CustomizationService( $db ), max( 1, (int) $config->get( 'BS_MP_IMAGE_MAX_KB', '4096' ) ) * 1024 );
		$mailer   = new SellerMailer( WP_PLUGIN_DIR . '/bs-store/templates/email/layout.php' );
		$products = new SellerProducts( $db, $config, new StockService( $db, $config, $shop ), $uploads );

		self::$current = new self( $config, new SellerService( $config, $products, $uploads, $mailer ), $products, new SellerOrders( $db, $config, $mailer ), new SellerCatalog( $db, $config ), $mailer );

		return self::$current;
	}

	/**
	 * Services of this request.
	 *
	 * @throws LogicException Before the store has started (the add-on is off).
	 */
	public static function get(): self {
		if ( null === self::$current ) {
			throw new LogicException( 'BS Marketplace is not running.' );
		}

		return self::$current;
	}
}
