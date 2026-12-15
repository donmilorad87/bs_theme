<?php
/**
 * Exchange routes of the store API (bs-store-front/v1), next to the marketplace's seller routes.
 *
 * @package BlazingSun\StoreMarketplace
 */

declare(strict_types=1);

namespace BlazingSun\StoreMarketplace\Exchange;

use BlazingSun\Store\Controller\CartController;
use BlazingSun\Store\Payment\PaymentResult;
use BlazingSun\Store\Service\OrderPresenter;
use BlazingSun\StoreMarketplace\Controller\MarketplaceApiController;
use BlazingSun\StoreMarketplace\Model\Seller;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;

/**
 * Same permissions as the seller routes: reads need a seller, changes the REST nonce or a token and an open shop.
 * An exchange of others answers 404 bs_store_mp_not_found, exactly like a missing one.
 */
final class ExchangeApiController {

	/**
	 * Constructor.
	 *
	 * @param Exchanges                $exchanges Exchange services.
	 * @param MarketplaceApiController $api       Marketplace routes (permission checks).
	 * @param ExchangeController       $pages     Dashboard data (lists).
	 */
	public function __construct(
		private readonly Exchanges $exchanges,
		private readonly MarketplaceApiController $api,
		private readonly ExchangeController $pages
	) {}

	/**
	 * Hooks into WordPress.
	 */
	public function register(): void {
		add_action( 'rest_api_init', array( $this, 'routes' ) );
	}

	/**
	 * Registers the routes.
	 */
	public function routes(): void {
		$base    = '/seller/exchanges';
		$one     = $base . '/(?P<id>[1-9][0-9]{0,9})';
		$reader  = array( $this->api, 'can_seller_read' );
		$changer = array( $this->api, 'can_seller_change' );
		$this->route( $base, 'GET', 'index', $reader );
		$this->route( $base, 'POST', 'propose', $changer );
		$this->route( $one, 'GET', 'show', $reader );
		$this->route( $one . '/(?P<move>accept|reject|counter|withdraw)', 'POST', 'answer', $changer );
		$this->route( $one . '/address', 'PUT', 'address', $changer );
		$this->route( $one . '/checkout', 'GET', 'checkout', $reader );
		$this->route( $one . '/checkout', 'POST', 'pay', $changer );
		$this->route( $one . '/ship', 'POST', 'ship', $changer );
		$this->route( $one . '/receive', 'POST', 'receive', $changer );
	}

	/**
	 * One route.
	 *
	 * @param string   $path       Path.
	 * @param string   $method     HTTP method.
	 * @param string   $callback   Method of this class.
	 * @param callable $permission Permission check.
	 */
	private function route( string $path, string $method, string $callback, callable $permission ): void {
		register_rest_route(
			CartController::API_NAMESPACE,
			$path,
			array(
				'methods'             => $method,
				'callback'            => array( $this, $callback ),
				'permission_callback' => $permission,
			)
		);
	}

	/**
	 * GET /seller/exchanges: {incoming, outgoing, active, history}.
	 */
	public function index(): WP_REST_Response {
		$this->exchanges->service->expire_due( current_time( 'mysql' ) );

		return new WP_REST_Response( $this->pages->lists( $this->caller() ) );
	}

	/**
	 * POST /seller/exchanges {id_product, id_product_attribute, my_product, my_product_attribute, payer, amount, message}.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function propose( WP_REST_Request $request ) {
		$result = $this->exchanges->service->propose( $this->caller(), $request->get_params(), get_current_user_id() );

		return array() === $result['errors'] ? $this->detail( $result['id'], 201 ) : self::invalid( $result['errors'] );
	}

	/**
	 * GET /seller/exchanges/{id}.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function show( WP_REST_Request $request ) {
		return $this->detail( (int) $request['id'] );
	}

	/**
	 * POST /seller/exchanges/{id}/accept|reject|counter|withdraw {payer, amount (counter), message}.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function answer( WP_REST_Request $request ) {
		$found = $this->found( $request );
		if ( null === $found ) {
			return self::not_found();
		}
		$move  = (string) $request['move'];
		$error = $this->exchanges->service->answer( $found[0]->id(), $found[1], $move, $request->get_params(), get_current_user_id() );

		return '' === $error ? $this->detail( $found[0]->id() ) : self::invalid( array( 'counter' === $move ? 'amount' : 'form' => $error ) );
	}

	/**
	 * PUT /seller/exchanges/{id}/address {id_address}: where the caller receives the other's item.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function address( WP_REST_Request $request ) {
		$found = $this->found( $request );
		if ( null === $found ) {
			return self::not_found();
		}
		$error = $this->exchanges->checkout->confirm( $found[0], $found[1], absint( $request['id_address'] ), get_current_user_id() );

		return '' === $error ? $this->detail( $found[0]->id() ) : self::invalid( array( 'id_address' => $error ) );
	}

	/**
	 * GET /seller/exchanges/{id}/checkout: the exchange plus addresses (own), payment_methods, shipping_rule.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function checkout( WP_REST_Request $request ) {
		$found = $this->found( $request );
		if ( null === $found ) {
			return self::not_found();
		}
		$data              = $this->exchanges->checkout->data( $found[0], $found[1], $this->caller(), $this->exchanges->prices );
		$data['addresses'] = array_map(
			static fn( int $id, array $lines ): array => array(
				'id'    => $id,
				'lines' => $lines,
			),
			array_keys( $data['addresses'] ),
			array_values( $data['addresses'] )
		);
		$data['methods']   = array_map( static fn( string $id, array $m ): array => array( 'id' => $id ) + $m, array_keys( $data['methods'] ), array_values( $data['methods'] ) );

		return self::no_store( new WP_REST_Response( $data ) );
	}

	/**
	 * POST /seller/exchanges/{id}/checkout {payment_method, id_address?}: like POST /checkout/order — status placed
	 * (order, instructions), redirect (url), pending, or error (errors).
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function pay( WP_REST_Request $request ) {
		$found = $this->found( $request );
		if ( null === $found ) {
			return self::not_found();
		}
		$paid   = $this->exchanges->checkout->pay( $found[0], $found[1], $this->caller(), sanitize_key( (string) $request['payment_method'] ), absint( $request['id_address'] ), get_current_user_id() );
		$result = $paid['result'];
		$data   = array(
			'ok'     => null !== $result,
			'errors' => (object) $paid['errors'],
			'status' => null === $result ? 'error' : $result->type,
		);
		if ( null !== $result && PaymentResult::REDIRECT === $result->type ) {
			$data['url'] = $result->url;
		}
		if ( null !== $result && null !== $result->order ) {
			$data['order']        = array(
				'id'  => $result->order->id(),
				'key' => (string) $result->order->get( 'secure_key' ),
			) + OrderPresenter::present( $result->order );
			$data['instructions'] = $this->exchanges->payment->orders()->payments->instructions( $result->order );
		}

		return self::no_store( new WP_REST_Response( $data, null === $result ? 422 : 200 ) );
	}

	/**
	 * POST /seller/exchanges/{id}/ship {tracking}.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function ship( WP_REST_Request $request ) {
		$found = $this->found( $request );
		if ( null === $found ) {
			return self::not_found();
		}
		$error = $this->exchanges->service->ship( $found[0]->id(), $found[1], (string) $request['tracking'], get_current_user_id() );

		return '' === $error ? $this->detail( $found[0]->id() ) : self::invalid( array( 'tracking' => $error ) );
	}

	/**
	 * POST /seller/exchanges/{id}/receive.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function receive( WP_REST_Request $request ) {
		$found = $this->found( $request );
		if ( null === $found ) {
			return self::not_found();
		}
		$error = $this->exchanges->service->receive( $found[0]->id(), $found[1], get_current_user_id(), $this->exchanges->payment->detail_of( (int) $found[0]->get( 'id_order' ) ) );

		return '' === $error ? $this->detail( $found[0]->id() ) : self::invalid( array( 'form' => $error ) );
	}

	/**
	 * The exchange as the caller sees it.
	 *
	 * @param int $id     Exchange.
	 * @param int $status HTTP status.
	 * @return WP_REST_Response|WP_Error
	 */
	private function detail( int $id, int $status = 200 ) {
		$found = ExchangeService::find_for( $this->caller(), $id );

		return null === $found ? self::not_found() : self::no_store( new WP_REST_Response( ExchangeView::detail( $found[0], $found[1], $this->exchanges->prices ), $status ) );
	}

	/**
	 * The exchange of the request with the caller's side, or null.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return array{0:Exchange,1:string}|null
	 */
	private function found( WP_REST_Request $request ): ?array {
		return ExchangeService::find_for( $this->caller(), (int) $request['id'] );
	}

	/**
	 * The caller's seller (the permission check made sure there is one).
	 */
	private function caller(): Seller {
		return Seller::for_user( get_current_user_id() ) ?? new Seller();
	}

	/**
	 * Personal answers are never cached.
	 *
	 * @param WP_REST_Response $response Response.
	 */
	private static function no_store( WP_REST_Response $response ): WP_REST_Response {
		$response->header( 'Cache-Control', 'no-store' );

		return $response;
	}

	/**
	 * 404, the same for an exchange of others as for a missing one.
	 */
	private static function not_found(): WP_Error {
		return new WP_Error( 'bs_store_mp_not_found', __( 'Not found.', 'bs-store-marketplace' ), array( 'status' => 404 ) );
	}

	/**
	 * 400 with the errors by field.
	 *
	 * @param array<string,string> $errors Errors.
	 */
	private static function invalid( array $errors ): WP_Error {
		return new WP_Error(
			'bs_store_mp_invalid',
			__( 'Please check the fields.', 'bs-store-marketplace' ),
			array(
				'status' => 400,
				'fields' => $errors,
			)
		);
	}
}
