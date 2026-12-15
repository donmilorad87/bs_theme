<?php
/**
 * Default texts of the six reminders (abandoned cart 1–3, abandoned checkout 1–3), registered with the store's
 * message templates; the owner edits them on Notifications → Message templates.
 *
 * @package BlazingSun\StoreRecovery
 */

declare(strict_types=1);

namespace BlazingSun\StoreRecovery\Service;

/**
 * Template key: recovery_<kind>_<position>.
 */
final class TemplateTexts {

	/**
	 * Filter bs_store_notification_templates.
	 *
	 * @param mixed $templates Templates so far.
	 * @return array<string,array<string,mixed>>
	 */
	public static function register( $templates ): array {
		$templates = is_array( $templates ) ? $templates : array();
		foreach ( array( 'cart', 'checkout' ) as $kind ) {
			foreach ( array( 1, 2, 3 ) as $position ) {
				$templates[ 'recovery_' . $kind . '_' . $position ] = self::texts( $kind, $position ) + array(
					'group'        => __( 'Abandoned carts', 'bs-store-recovery' ),
					'event'        => 'cart' === $kind ? 'cart_abandoned' : 'checkout_abandoned',
					'placeholders' => self::placeholders(),
				);
			}
		}

		return $templates;
	}

	/**
	 * Placeholders of every reminder.
	 *
	 * @return array<string,string>
	 */
	public static function placeholders(): array {
		return array(
			'firstname'       => __( 'Customer\'s first name (empty for a visitor)', 'bs-store-recovery' ),
			'shop'            => __( 'Shop name', 'bs-store-recovery' ),
			'cart_url'        => __( 'Link that brings the cart back', 'bs-store-recovery' ),
			'cart_total'      => __( 'Cart total', 'bs-store-recovery' ),
			'products'        => __( 'Products, one per line', 'bs-store-recovery' ),
			'voucher_code'    => __( 'Voucher code (steps with a voucher)', 'bs-store-recovery' ),
			'voucher_value'   => __( 'Voucher value, for example 10%', 'bs-store-recovery' ),
			'voucher_expires' => __( 'Last day of the voucher', 'bs-store-recovery' ),
			'unsubscribe_url' => __( 'Unsubscribe link (added to every email anyway)', 'bs-store-recovery' ),
		);
	}

	/**
	 * Texts of one reminder.
	 *
	 * @param string $kind     cart or checkout.
	 * @param int    $position 1–3.
	 * @return array<string,string>
	 */
	private static function texts( string $kind, int $position ): array {
		$cart   = 'cart' === $kind;
		$button = '<p><a href="{cart_url}">' . ( $cart ? __( 'Back to my cart', 'bs-store-recovery' ) : __( 'Finish my order', 'bs-store-recovery' ) ) . '</a></p>';
		$list   = '<p>{products}</p><p>' . __( 'Total: {cart_total}', 'bs-store-recovery' ) . '</p>';
		if ( 3 === $position ) {
			return array(
				'label'      => $cart ? __( 'Abandoned cart, reminder 3 (voucher)', 'bs-store-recovery' ) : __( 'Abandoned checkout, reminder 3 (voucher)', 'bs-store-recovery' ),
				'subject'    => __( '{voucher_value} off your order at {shop}', 'bs-store-recovery' ),
				'html'       => '<p>' . __( 'Hello {firstname},', 'bs-store-recovery' ) . '</p><p>' . __( 'Your products are still waiting. Here is {voucher_value} off to help you decide: use the code {voucher_code} until {voucher_expires}.', 'bs-store-recovery' ) . '</p>' . $list . $button,
				'sms'        => __( '{shop}: {voucher_value} off your cart with code {voucher_code} until {voucher_expires}: {cart_url}', 'bs-store-recovery' ),
				'push_title' => __( '{voucher_value} off your cart', 'bs-store-recovery' ),
				'push_body'  => __( 'Use the code {voucher_code} until {voucher_expires}.', 'bs-store-recovery' ),
			);
		}
		if ( 2 === $position ) {
			return array(
				'label'      => $cart ? __( 'Abandoned cart, reminder 2', 'bs-store-recovery' ) : __( 'Abandoned checkout, reminder 2', 'bs-store-recovery' ),
				'subject'    => $cart ? __( 'Still thinking about it?', 'bs-store-recovery' ) : __( 'Need help finishing your order?', 'bs-store-recovery' ),
				'html'       => '<p>' . __( 'Hello {firstname},', 'bs-store-recovery' ) . '</p><p>' . ( $cart ? __( 'We kept your cart for you. Products sell out, so do not wait too long.', 'bs-store-recovery' ) : __( 'Your order stopped at checkout. If something did not work, just reply to this email and we will help.', 'bs-store-recovery' ) ) . '</p>' . $list . $button,
				'sms'        => __( '{shop}: your cart ({cart_total}) is still saved: {cart_url}', 'bs-store-recovery' ),
				'push_title' => $cart ? __( 'Your cart is still here', 'bs-store-recovery' ) : __( 'Your order is almost done', 'bs-store-recovery' ),
				'push_body'  => __( 'Total {cart_total}. Tap to continue.', 'bs-store-recovery' ),
			);
		}

		return array(
			'label'      => $cart ? __( 'Abandoned cart, reminder 1', 'bs-store-recovery' ) : __( 'Abandoned checkout, reminder 1', 'bs-store-recovery' ),
			'subject'    => $cart ? __( 'You left something in your cart', 'bs-store-recovery' ) : __( 'Your order is almost done', 'bs-store-recovery' ),
			'html'       => '<p>' . __( 'Hello {firstname},', 'bs-store-recovery' ) . '</p><p>' . ( $cart ? __( 'Your cart at {shop} is waiting for you:', 'bs-store-recovery' ) : __( 'You stopped just before the end of your order. Everything you chose is saved:', 'bs-store-recovery' ) ) . '</p>' . $list . $button,
			'sms'        => __( '{shop}: you left products in your cart ({cart_total}). Continue here: {cart_url}', 'bs-store-recovery' ),
			'push_title' => $cart ? __( 'You left something in your cart', 'bs-store-recovery' ) : __( 'Your order is almost done', 'bs-store-recovery' ),
			'push_body'  => __( 'Total {cart_total}. Tap to continue.', 'bs-store-recovery' ),
		);
	}
}
