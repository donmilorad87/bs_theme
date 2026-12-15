<?php
/**
 * Preferences → Custom Code: the shop's JavaScript for the order confirmation page (conversion tracking), with the
 * order's values as variables, as thirty bees' TB_CUSTOMCODE_ORDERCONF_JS.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Service;

use BlazingSun\Store\Model\Currency;
use BlazingSun\Store\Model\Order;
use BlazingSun\Store\Model\OrderDetail;

/**
 * The code is written by an administrator who may post unfiltered HTML (checked when it is saved); the order values
 * are printed as JSON, so they cannot end the script.
 */
final class OrderConversion {

	/** Setting holding the code. */
	public const SETTING = 'BS_CUSTOMCODE_ORDERCONF_JS';

	/** Order lines given to the code. */
	private const MAX_LINES = 200;

	/**
	 * The variables thirty bees gives the code: bought_products, the totals, id_customer and currency.iso_code.
	 *
	 * @param Order $order Order just placed.
	 * @return array<string,mixed>
	 */
	public static function variables( Order $order ): array {
		$products = array();
		foreach ( OrderDetail::paginate(
			array(
				'where'    => array( 'id_order' => $order->id() ),
				'per_page' => self::MAX_LINES,
			)
		)['rows'] as $line ) {
			$products[] = array(
				'id_product' => (int) $line->get( 'product_id' ),
				'name'       => (string) $line->get( 'product_name' ),
				'price'      => (float) $line->get( 'product_price' ),
				'quantity'   => (int) $line->get( 'product_quantity' ),
			);
		}
		$currency = Currency::find( (int) $order->get( 'id_currency' ) );
		$vars     = array( 'bought_products' => $products );
		foreach ( array(
			'total_products_wt'        => 'total_products_tax_incl',
			'total_products'           => 'total_products_tax_excl',
			'total_shipping_tax_incl'  => 'total_shipping_tax_incl',
			'total_shipping_tax_excl'  => 'total_shipping_tax_excl',
			'total_discounts_tax_incl' => 'total_discounts_tax_incl',
			'total_discounts_tax_excl' => 'total_discounts_tax_excl',
			'total_paid_tax_incl'      => 'total_paid_tax_incl',
			'total_paid_tax_excl'      => 'total_paid_tax_excl',
		) as $column => $name ) {
			$vars[ $name ] = (float) $order->get( $column );
		}

		return $vars + array(
			'id_customer' => (int) $order->get( 'id_customer' ),
			'currency'    => array( 'iso_code' => null === $currency ? '' : (string) $currency->get( 'iso_code' ) ),
		);
	}

	/**
	 * The script tag: variables first, then the shop's code. Held back until the visitor accepts statistics cookies
	 * when the theme's GDPR mode is on.
	 *
	 * @param array<string,mixed> $vars    Variables (name => value).
	 * @param string              $code    The shop's JavaScript, without script tags.
	 * @param bool                $consent Wait for consent.
	 */
	public static function script( array $vars, string $code, bool $consent ): string {
		$code = trim( self::strip_tags( $code ) );
		if ( '' === $code ) {
			return '';
		}
		$lines = '';
		foreach ( $vars as $name => $value ) {
			if ( 1 === preg_match( '/^[a-z_]+$/', (string) $name ) ) {
				$lines .= 'var ' . $name . ' = ' . wp_json_encode( $value, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT ) . ";\n";
			}
		}
		$open = $consent ? '<script type="text/plain" data-bs-consent="statistics">' : '<script>';

		return $open . "\n" . $lines . $code . "\n</script>\n";
	}

	/**
	 * Code without the script tags a shop owner may have typed around it.
	 *
	 * @param string $code Typed code.
	 */
	public static function strip_tags( string $code ): string {
		return trim( (string) preg_replace( '#</?script\b[^>]*>#i', '', $code ) );
	}
}
