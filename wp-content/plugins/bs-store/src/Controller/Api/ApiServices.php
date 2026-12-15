<?php
/**
 * Services of one store API request (checkout, account, orders), built on first use — the same ones the checkout and
 * account pages use (Controller\CheckoutController).
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Controller\Api;

use BlazingSun\Store\Controller\CartController;
use BlazingSun\Store\Controller\PdfController;
use BlazingSun\Store\Model\Cart;
use BlazingSun\Store\Model\Order;
use BlazingSun\Store\Service\AccountPages;
use BlazingSun\Store\Service\AccountService;
use BlazingSun\Store\Service\CartRuleService;
use BlazingSun\Store\Service\CheckoutActions;
use BlazingSun\Store\Service\CheckoutPages;
use BlazingSun\Store\Service\CheckoutService;
use BlazingSun\Store\Service\Configuration;
use BlazingSun\Store\Service\OrderServices;
use BlazingSun\Store\Service\StoreLinks;
use Closure;
use WP_Error;
use WP_REST_Response;
use wpdb;

/**
 * Build it after the permission check: the services are made for the user signed in at that moment.
 */
final class ApiServices {

	/**
	 * Services built so far.
	 *
	 * @var array<string,object>
	 */
	private array $built = array();

	/**
	 * Constructor.
	 *
	 * @param wpdb            $db       WordPress database.
	 * @param Configuration   $config   Store settings.
	 * @param CartController  $cart_api Cart API (the request's cart service).
	 * @param CartRuleService $rules    Vouchers.
	 * @param Closure         $orders   fn(): OrderServices.
	 */
	public function __construct(
		private readonly wpdb $db,
		private readonly Configuration $config,
		public readonly CartController $cart_api,
		public readonly CartRuleService $rules,
		private readonly Closure $orders
	) {}

	/**
	 * Store settings.
	 */
	public function config(): Configuration {
		return $this->config;
	}

	/**
	 * Checkout of the request's cart (the signed-in user's customer was made by ApiAccess).
	 */
	public function checkout(): CheckoutService {
		$this->built['checkout'] ??= new CheckoutService(
			$this->config,
			$this->cart_api->service(),
			$this->accounts(),
			static fn( Cart $cart ): array => array_values( array_filter( (array) apply_filters( 'bs_store_cart_discounts', array(), $cart ), 'is_array' ) ),
			get_current_user_id()
		);

		return $this->built['checkout'];
	}

	/**
	 * Customer's own rows.
	 */
	public function accounts(): AccountService {
		$this->built['accounts'] ??= new AccountService( $this->db, $this->config );

		return $this->built['accounts'];
	}

	/**
	 * fn(): OrderServices, built once.
	 */
	public function orders(): Closure {
		return function (): OrderServices {
			$this->built['orders'] ??= ( $this->orders )();

			return $this->built['orders'];
		};
	}

	/**
	 * Form runner shared with the storefront.
	 */
	public function actions(): CheckoutActions {
		$this->built['actions'] ??= new CheckoutActions( $this->config, StoreLinks::current(), $this->checkout(), $this->accounts(), $this->rules, $this->orders() );

		return $this->built['actions'];
	}

	/**
	 * Checkout views.
	 */
	public function checkout_pages(): CheckoutPages {
		$this->built['checkout_pages'] ??= new CheckoutPages( $this->config, StoreLinks::current(), $this->checkout(), $this->accounts(), $this->rules, $this->orders() );

		return $this->built['checkout_pages'];
	}

	/**
	 * Account views.
	 */
	public function account_pages(): AccountPages {
		$this->built['account_pages'] ??= new AccountPages( $this->config, StoreLinks::current(), $this->accounts(), $this->checkout_pages(), $this->rules, $this->orders(), static fn( Order $order ): string => self::invoice_url( $order ) );

		return $this->built['account_pages'];
	}

	/**
	 * Invoice PDF of an order (opened with the order's key, no login needed), '' when it has none yet; same filter as
	 * the account pages.
	 *
	 * @param Order $order Order of the caller.
	 */
	public static function invoice_url( Order $order ): string {
		$url = (int) $order->get( 'invoice_number' ) > 0 ? PdfController::customer_url( 'invoice', $order ) : '';

		/** This filter is documented in src/Controller/CheckoutController.php */
		return (string) apply_filters( 'bs_store_invoice_url', $url, $order );
	}

	/**
	 * A refused form as an API error: 422 with the field messages in data.errors.
	 *
	 * @param array<string,string> $errors Field => message.
	 */
	public static function invalid( array $errors ): WP_Error {
		$first = (string) reset( $errors );

		return new WP_Error(
			'bs_store_invalid',
			'' !== $first ? $first : __( 'Please check the form.', 'bs-store' ),
			array(
				'status' => 422,
				'errors' => (object) $errors,
			)
		);
	}

	/**
	 * A response that browsers and proxies must not keep.
	 *
	 * @param mixed $data   Data.
	 * @param int   $status Status.
	 */
	public static function fresh( $data, int $status = 200 ): WP_REST_Response {
		$response = new WP_REST_Response( $data, $status );
		foreach ( array_filter( wp_get_nocache_headers() ) as $name => $value ) {
			$response->header( $name, (string) $value );
		}

		return $response;
	}
}
