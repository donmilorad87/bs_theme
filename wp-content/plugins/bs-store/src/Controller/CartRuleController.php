<?php
/**
 * Vouchers in the public cart API (namespace bs-store-front/v1) and cart rules in the cart totals.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Controller;

use BlazingSun\Store\Model\Cart;
use BlazingSun\Store\Service\CartRuleService;
use WP_REST_Request;
use WP_REST_Response;

/**
 * POST /cart/vouchers {code} and DELETE /cart/vouchers/<id_cart_rule> answer with the same cart summary as
 * CartController (same nonce rule); every summary gains "vouchers". Rules without a code are added and rules that
 * stopped being valid are removed each time the cart's discounts are worked out (bs_store_cart_discounts).
 */
final class CartRuleController {

	/** Longest code accepted (the column's size). */
	private const MAX_CODE = 254;

	/**
	 * Constructor.
	 *
	 * @param CartController  $cart_api Cart API: its summary response and the request's cart service.
	 * @param CartRuleService $rules    Cart rules.
	 */
	public function __construct(
		private readonly CartController $cart_api,
		private readonly CartRuleService $rules
	) {}

	/**
	 * Hooks into WordPress.
	 */
	public function register(): void {
		add_action( 'rest_api_init', array( $this, 'routes' ) );
		add_filter( 'bs_store_cart_discounts', array( $this, 'discounts' ), 10, 2 );
		add_filter( 'bs_store_cart_summary', array( $this, 'summary' ), 10, 2 );
	}

	/**
	 * Registers the routes.
	 */
	public function routes(): void {
		$change = array( $this->cart_api, 'can_change' );
		register_rest_route(
			CartController::API_NAMESPACE,
			'/cart/vouchers',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'add_voucher' ),
				'permission_callback' => $change,
				'args'                => array(
					'code' => array(
						'type'      => 'string',
						'required'  => true,
						'minLength' => 1,
						'maxLength' => self::MAX_CODE,
					),
				),
			)
		);
		register_rest_route(
			CartController::API_NAMESPACE,
			'/cart/vouchers/(?P<id_cart_rule>[1-9][0-9]{0,9})',
			array(
				'methods'             => 'DELETE',
				'callback'            => array( $this, 'remove_voucher' ),
				'permission_callback' => $change,
			)
		);
	}

	/**
	 * POST /cart/vouchers.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public function add_voucher( WP_REST_Request $request ): WP_REST_Response {
		$carts = $this->cart_api->service();
		$cart  = $carts->current();
		if ( null === $cart ) {
			return $this->cart_api->respond( $carts, array( __( 'Your cart is empty.', 'bs-store' ) ), false );
		}
		$result = $this->rules->add_to_cart( $cart->id(), sanitize_text_field( (string) $request['code'] ) );

		return $this->cart_api->respond( $carts, $result['ok'] ? array() : array( $result['message'] ), false );
	}

	/**
	 * DELETE /cart/vouchers/<id_cart_rule>.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public function remove_voucher( WP_REST_Request $request ): WP_REST_Response {
		$carts = $this->cart_api->service();
		$cart  = $carts->current();
		if ( null !== $cart ) {
			$this->rules->remove_from_cart( $cart->id(), absint( $request['id_cart_rule'] ) );
		}

		return $this->cart_api->respond( $carts, array(), false );
	}

	/**
	 * Filter bs_store_cart_discounts: brings the automatic rules up to date, then adds the value of every rule in the cart.
	 *
	 * @param mixed $discounts Discounts so far.
	 * @param mixed $cart      Cart.
	 * @return array<int,array<string,mixed>>
	 */
	public function discounts( $discounts, $cart ): array {
		$discounts = is_array( $discounts ) ? $discounts : array();
		if ( ! $cart instanceof Cart ) {
			return $discounts;
		}
		$this->rules->auto_add( $cart->id() );

		return array_merge( $discounts, $this->rules->discounts_for_cart( $cart->id() ) );
	}

	/**
	 * Filter bs_store_cart_summary: adds "vouchers" (id_cart_rule, name, code, value_formatted).
	 *
	 * @param mixed $summary Summary.
	 * @param mixed $cart    Cart.
	 * @return array<string,mixed>
	 */
	public function summary( $summary, $cart ): array {
		$summary = is_array( $summary ) ? $summary : array();
		if ( $cart instanceof Cart ) {
			$summary['vouchers'] = $this->rules->vouchers( $cart->id(), ! empty( $summary['prices_include_tax'] ) );
		}

		return $summary;
	}
}
