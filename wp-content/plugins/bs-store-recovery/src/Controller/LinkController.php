<?php
/**
 * The recovery link of a reminder: restores the cart in any browser (never logs anyone in), counts the click and
 * lands on the cart or on the checkout step the visitor left.
 *
 * @package BlazingSun\StoreRecovery
 */

declare(strict_types=1);

namespace BlazingSun\StoreRecovery\Controller;

use BlazingSun\Store\Controller\CartController;
use BlazingSun\Store\Model\Cart;
use BlazingSun\Store\Model\CartProduct;
use BlazingSun\Store\Model\Customer;
use BlazingSun\Store\Notify\NotificationFactory;
use BlazingSun\Store\Service\StoreLinks;
use BlazingSun\StoreRecovery\Service\Abandonment;
use BlazingSun\StoreRecovery\Service\RecoveryLink;
use BlazingSun\StoreRecovery\Service\Repository;
use wpdb;

/**
 * A guest's or visitor's cart comes back by its id and key (the store's cart cookie) or, when this browser already
 * has another cart with products or someone is signed in, its products are added to that cart. A customer's cart comes
 * back after they sign in (it may hold their addresses).
 */
final class LinkController {

	/** Cart cookie lifetime, as the store sets it. */
	private const COOKIE_LIFETIME = 480 * HOUR_IN_SECONDS;

	/**
	 * Constructor.
	 *
	 * @param wpdb           $db       WordPress database object.
	 * @param CartController $cart_api Cart of the request.
	 */
	public function __construct(
		private readonly wpdb $db,
		private readonly CartController $cart_api
	) {}

	/**
	 * Hooks into WordPress (before the store routes the request).
	 */
	public function register(): void {
		add_action( 'template_redirect', array( $this, 'handle' ), 0 );
	}

	/**
	 * Handles ?bs_store_recover=<token>.
	 */
	public function handle(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- the token is signed and expires (RecoveryLink).
		$token = isset( $_GET[ RecoveryLink::ARG ] ) ? sanitize_text_field( wp_unslash( $_GET[ RecoveryLink::ARG ] ) ) : '';
		if ( '' === $token ) {
			return;
		}
		$links  = StoreLinks::current();
		$parsed = RecoveryLink::parse( $token, time(), NotificationFactory::secret() );
		$repo   = new Repository( $this->db );
		$row    = null === $parsed ? null : $repo->find( $parsed['id_recovery_cart'] );
		$cart   = null === $row ? null : Cart::find( (int) $row['id_cart'] );
		if ( null === $row || null === $cart || in_array( (string) $row['status'], Abandonment::CLOSED, true ) ) {
			$this->go( $links->cart() );
		}
		$owner = Customer::find( (int) $cart->get( 'id_customer' ) );
		if ( null !== $owner && 0 === (int) $owner->get( 'is_guest' ) && get_current_user_id() !== (int) $owner->get( 'id_user' ) ) {
			// A customer's cart: sign in first (then this same link runs again); someone else signed in only gets the shop's cart.
			$this->go( is_user_logged_in() ? $links->cart() : wp_login_url( add_query_arg( RecoveryLink::ARG, $token, home_url( '/' ) ) ) );
		}
		$this->clicked( $repo, $row, $parsed['id_event'] );
		if ( null !== $owner && 0 === (int) $owner->get( 'is_guest' ) ) {
			$cart->save(); // Newest cart of the customer = the one the store shows.
		} else {
			$this->restore( $repo, $row, $cart );
		}
		$target = RecoveryLink::target( (string) $row['kind'], (string) $row['step'] );
		$this->go( 'cart' === $target ? $links->cart() : $links->checkout_step( $target ) );
	}

	/**
	 * Counts the click and remembers which reminder it was.
	 *
	 * @param Repository          $repo     Rows.
	 * @param array<string,mixed> $row      Row.
	 * @param int                 $id_event Reminder event from the link.
	 */
	private function clicked( Repository $repo, array $row, int $id_event ): void {
		$event = $id_event > 0 ? $repo->find_event( $id_event ) : null;
		$own   = null !== $event && (int) $event['id_recovery_cart'] === (int) $row['id_recovery_cart'];
		$repo->update(
			(int) $row['id_recovery_cart'],
			array( 'clicks' => (int) $row['clicks'] + 1 ) + ( $own ? array( 'id_event_click' => $id_event ) : array() )
		);
		$repo->event(
			(int) $row['id_recovery_cart'],
			'clicked',
			array(
				'position' => $own ? (int) $event['position'] : 0,
				'channel'  => $own ? (string) $event['channel'] : '',
			)
		);
	}

	/**
	 * Gives a guest's or visitor's cart back to this browser, or adds its products to the cart already here.
	 *
	 * @param Repository          $repo Rows.
	 * @param array<string,mixed> $row  Row.
	 * @param Cart                $cart Followed cart.
	 */
	private function restore( Repository $repo, array $row, Cart $cart ): void {
		$carts   = $this->cart_api->service();
		$current = $carts->current();
		$busy    = null !== $current && $current->id() !== $cart->id() && array() !== CartProduct::lines( $current->id() );
		if ( is_user_logged_in() || $busy ) {
			$target = $current ?? $carts->current( true );
			if ( null !== $target && $target->id() !== $cart->id() && CartProduct::merge( $cart->id(), $target ) ) {
				$repo->update( (int) $row['id_recovery_cart'], array( 'id_cart_merged' => $target->id() ) );
				$repo->event( (int) $row['id_recovery_cart'], 'merged', array( 'detail' => '#' . $target->id() ) );
			}
			return;
		}
		if ( ! headers_sent() ) {
			// phpcs:ignore WordPressVIPMinimum.Functions.RestrictedFunctions.cookies_setcookie -- the store's own cart cookie, on a redirect that is never cached.
			setcookie(
				CartController::COOKIE,
				$cart->id() . ':' . $cart->get( 'secure_key' ),
				array(
					'expires'  => time() + self::COOKIE_LIFETIME,
					'path'     => '/',
					'secure'   => is_ssl(),
					'httponly' => true,
					'samesite' => 'Lax',
				)
			);
		}
	}

	/**
	 * Redirects and stops.
	 *
	 * @param string $url Address.
	 */
	private function go( string $url ): void {
		nocache_headers();
		wp_safe_redirect( $url );
		exit;
	}
}
