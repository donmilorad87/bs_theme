<?php
/**
 * Credit slip PDF: the lines and shipping given back, with the tax breakdown.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Pdf;

use BlazingSun\Store\Model\Order;
use BlazingSun\Store\Model\OrderDetail;
use BlazingSun\Store\Model\OrderSlip;
use BlazingSun\Store\Service\Configuration;
use BlazingSun\Store\Service\OrderMath;
use BlazingSun\Store\Service\OrderPresenter;
use Closure;

/**
 * Data for templates/pdf/credit-slip.php. The slip number is its id with BS_CREDIT_SLIP_PREFIX, as in thirty bees.
 */
final class CreditSlipPdf {

	/**
	 * Constructor.
	 *
	 * @param Configuration $config Store settings.
	 */
	public function __construct( private readonly Configuration $config ) {}

	/**
	 * Template data of a credit slip.
	 *
	 * @param OrderSlip $slip  Credit slip.
	 * @param Order     $order Its order.
	 * @return array<string,mixed>
	 */
	public function data( OrderSlip $slip, Order $order ): array {
		$money  = PdfCommon::money( $order );
		$lines  = $this->lines( $slip );
		$totals = array();
		foreach ( array( 'total_products_tax_excl', 'total_products_tax_incl', 'total_shipping_tax_excl', 'total_shipping_tax_incl' ) as $column ) {
			$totals[ $column ] = (float) $slip->get( $column );
		}
		$taxes = InvoicePdf::tax_breakdown(
			InvoicePdf::tax_lines( $lines ),
			0.0,
			array(
				array(
					'type' => 'shipping',
					'rate' => (float) $order->get( 'carrier_tax_rate' ),
					'excl' => $totals['total_shipping_tax_excl'],
					'incl' => $totals['total_shipping_tax_incl'],
				),
			),
			OrderPresenter::precision( (int) $order->get( 'id_currency' ) )
		);

		return PdfCommon::frame( $this->config, __( 'Credit slip', 'bs-store' ), self::number( (string) $this->config->get( 'BS_CREDIT_SLIP_PREFIX', '#CS' ), $slip->id() ), (string) $slip->get( 'date_add' ) ) + PdfCommon::order_block( $order ) + array(
			'rows'   => self::product_rows( $lines, $money ),
			'taxes'  => InvoicePdf::formatted_taxes( $taxes['rows'], $money ),
			'totals' => self::totals( $totals, $money ),
		);
	}

	/**
	 * Printed credit slip number.
	 *
	 * @param string $prefix Prefix.
	 * @param int    $id     Slip id.
	 */
	public static function number( string $prefix, int $id ): string {
		return OrderMath::document_number( $prefix, $id );
	}

	/**
	 * Product rows, prices without tax.
	 *
	 * @param array<int,array<string,mixed>> $lines Slip lines with the order line's reference, name and tax rate.
	 * @param Closure                        $money fn( float ): string.
	 * @return array<int,array<string,string>>
	 */
	public static function product_rows( array $lines, Closure $money ): array {
		$rows = array();
		foreach ( $lines as $line ) {
			$rows[] = array(
				'reference' => (string) $line['product_reference'],
				'name'      => (string) $line['product_name'],
				'tax_rate'  => PdfCommon::rate( (float) $line['tax_rate'] ),
				'unit'      => $money( (float) $line['unit_price_tax_excl'] ),
				'quantity'  => (string) (int) $line['product_quantity'],
				'total'     => $money( (float) $line['total_price_tax_excl'] ),
			);
		}

		return $rows;
	}

	/**
	 * Totals, label => amount.
	 *
	 * @param array<string,float> $slip total_products_tax_excl/incl, total_shipping_tax_excl/incl.
	 * @param Closure             $money fn( float ): string.
	 * @return array<string,string>
	 */
	public static function totals( array $slip, Closure $money ): array {
		$excl   = $slip['total_products_tax_excl'] + $slip['total_shipping_tax_excl'];
		$incl   = $slip['total_products_tax_incl'] + $slip['total_shipping_tax_incl'];
		$totals = array( __( 'Total products (tax excl.)', 'bs-store' ) => $money( $slip['total_products_tax_excl'] ) );
		if ( $slip['total_shipping_tax_excl'] > 0 ) {
			$totals[ __( 'Shipping (tax excl.)', 'bs-store' ) ] = $money( $slip['total_shipping_tax_excl'] );
		}
		$totals[ __( 'Total (tax excl.)', 'bs-store' ) ]          = $money( $excl );
		$totals[ __( 'Total tax', 'bs-store' ) ]                  = $money( round( $incl - $excl, 6 ) );
		$totals[ __( 'Total refunded (tax incl.)', 'bs-store' ) ] = $money( $incl );

		return $totals;
	}

	/**
	 * Lines of the slip joined with their order line.
	 *
	 * @param OrderSlip $slip Credit slip.
	 * @return array<int,array<string,mixed>>
	 */
	private function lines( OrderSlip $slip ): array {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- custom tables.
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT s.product_quantity, s.unit_price_tax_excl, s.total_price_tax_excl, s.total_price_tax_incl, d.product_reference, d.product_name, d.tax_rate FROM %i s JOIN %i d ON d.id_order_detail = s.id_order_detail WHERE s.id_order_slip = %d ORDER BY s.id_order_detail', $wpdb->prefix . 'bs_store_order_slip_detail', OrderDetail::table(), $slip->id() ), ARRAY_A );

		return is_array( $rows ) ? $rows : array();
	}
}
