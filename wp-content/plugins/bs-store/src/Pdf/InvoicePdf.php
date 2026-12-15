<?php
/**
 * Invoice PDF: what thirty bees' invoice shows, as data for templates/pdf/invoice.php.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Pdf;

use BlazingSun\Store\Model\Order;
use BlazingSun\Store\Model\OrderInvoice;
use BlazingSun\Store\Model\OrderPayment;
use BlazingSun\Store\Service\Configuration;
use BlazingSun\Store\Service\OrderMath;
use BlazingSun\Store\Service\OrderPresenter;
use Closure;

/**
 * Amounts on the invoice are without tax, with the tax breakdown per rate and the totals with tax, as in thirty bees.
 */
final class InvoicePdf {

	/**
	 * Constructor.
	 *
	 * @param Configuration $config Store settings.
	 */
	public function __construct( private readonly Configuration $config ) {}

	/**
	 * Template data of an invoice.
	 *
	 * @param OrderInvoice $invoice Invoice (with a number).
	 * @param Order        $order   Its order.
	 * @return array<string,mixed>
	 */
	public function data( OrderInvoice $invoice, Order $order ): array {
		$money   = PdfCommon::money( $order );
		$images  = '1' === $this->config->get( 'BS_PDF_IMG_INVOICE', '0' );
		$details = PdfCommon::details( $order, $images );
		$totals  = array();
		foreach ( array_keys( OrderInvoice::definition()['fields'] ) as $column ) {
			$totals[ $column ] = $invoice->get( $column );
		}
		$products = (float) $invoice->get( 'total_products' );
		$ratio    = $products > 0 ? (float) $invoice->get( 'total_discount_tax_excl' ) / $products : 0.0;
		$taxes    = self::tax_breakdown( self::tax_lines( $details ), $ratio, self::extras( $invoice, $order ), OrderPresenter::precision( (int) $order->get( 'id_currency' ) ) );
		$block    = PdfCommon::order_block( $order );

		return PdfCommon::frame( $this->config, __( 'Invoice', 'bs-store' ), self::number( (string) $this->config->get( 'BS_INVOICE_PREFIX', '#IN' ), (int) $invoice->get( 'number' ) ), (string) $invoice->get( 'date_add' ), (string) $this->config->get( 'BS_INVOICE_FREE_TEXT', '' ) ) + array(
			'meta'             => $block['meta'],
			'delivery_address' => self::address( (string) $invoice->get( 'delivery_address' ), $block['delivery_address'] ),
			'invoice_address'  => self::address( (string) $invoice->get( 'invoice_address' ), $block['invoice_address'] ),
			'rows'             => self::product_rows( $details, $money ),
			'images'           => $images,
			'taxes'            => self::formatted_taxes( $taxes['rows'], $money ),
			'totals'           => self::totals( $totals, $money ),
			'payments'         => self::payments( $order, $money ),
			'legal'            => (string) $this->config->get( 'BS_INVOICE_LEGAL_FREE_TEXT', '' ),
		);
	}

	/**
	 * Printed invoice number.
	 *
	 * @param string $prefix Prefix.
	 * @param int    $number Number.
	 */
	public static function number( string $prefix, int $number ): string {
		return OrderMath::document_number( $prefix, $number );
	}

	/**
	 * Tax amounts per rate: products (less the discount share), then shipping and gift wrapping.
	 *
	 * @param array<int,array{tax_rate:float,total_excl:float,total_incl:float}> $lines          Lines.
	 * @param float                                                              $discount_ratio Discount without tax / products without tax (0 to 1).
	 * @param array<int,array{type:string,rate:float,excl:float,incl:float}>     $extras         Shipping and wrapping.
	 * @param int                                                                $precision      Decimals.
	 * @return array{rows:array<int,array{type:string,rate:float,base:float,tax:float}>,base:float,tax:float}
	 */
	public static function tax_breakdown( array $lines, float $discount_ratio, array $extras, int $precision ): array {
		$keep    = 1 - min( 1.0, max( 0.0, $discount_ratio ) );
		$by_rate = array();
		foreach ( $lines as $line ) {
			$rate = (float) $line['tax_rate'];
			if ( $rate <= 0.0 ) {
				continue;
			}
			$key                      = (string) $rate;
			$by_rate[ $key ]        ??= array(
				'type' => 'products',
				'rate' => $rate,
				'base' => 0.0,
				'tax'  => 0.0,
			);
			$by_rate[ $key ]['base'] += (float) $line['total_excl'] * $keep;
			$by_rate[ $key ]['tax']  += ( (float) $line['total_incl'] - (float) $line['total_excl'] ) * $keep;
		}
		$rows = array_values( $by_rate );
		foreach ( $extras as $extra ) {
			if ( (float) $extra['rate'] > 0.0 && (float) $extra['incl'] > (float) $extra['excl'] ) {
				$rows[] = array(
					'type' => (string) $extra['type'],
					'rate' => (float) $extra['rate'],
					'base' => (float) $extra['excl'],
					'tax'  => (float) $extra['incl'] - (float) $extra['excl'],
				);
			}
		}
		foreach ( $rows as $i => $row ) {
			$rows[ $i ]['base'] = round( $row['base'], $precision );
			$rows[ $i ]['tax']  = round( $row['tax'], $precision );
		}

		return array(
			'rows' => $rows,
			'base' => round( array_sum( array_column( $rows, 'base' ) ), $precision ),
			'tax'  => round( array_sum( array_column( $rows, 'tax' ) ), $precision ),
		);
	}

	/**
	 * Product rows, prices without tax.
	 *
	 * @param array<int,array<string,mixed>> $details Order line columns (+ image).
	 * @param Closure                        $money   fn( float ): string.
	 * @return array<int,array<string,string>>
	 */
	public static function product_rows( array $details, Closure $money ): array {
		$rows = array();
		foreach ( $details as $detail ) {
			$rows[] = array(
				'reference' => (string) $detail['product_reference'],
				'name'      => (string) $detail['product_name'],
				'tax_rate'  => PdfCommon::rate( (float) $detail['tax_rate'] ),
				'base'      => $money( (float) $detail['product_price'] ),
				'unit'      => $money( (float) $detail['unit_price_tax_excl'] ),
				'quantity'  => (string) (int) $detail['product_quantity'],
				'total'     => $money( (float) $detail['total_price_tax_excl'] ),
				'image'     => (string) ( $detail['image'] ?? '' ),
			);
		}

		return $rows;
	}

	/**
	 * Totals, label => amount.
	 *
	 * @param array<string,mixed> $invoice Invoice columns.
	 * @param Closure             $money   fn( float ): string.
	 * @return array<string,string>
	 */
	public static function totals( array $invoice, Closure $money ): array {
		$totals = array( __( 'Total products (tax excl.)', 'bs-store' ) => $money( (float) $invoice['total_products'] ) );
		if ( (float) $invoice['total_discount_tax_excl'] > 0 ) {
			$totals[ __( 'Discounts (tax excl.)', 'bs-store' ) ] = '-' . $money( (float) $invoice['total_discount_tax_excl'] );
		}
		if ( (float) $invoice['total_wrapping_tax_excl'] > 0 ) {
			$totals[ __( 'Gift wrapping (tax excl.)', 'bs-store' ) ] = $money( (float) $invoice['total_wrapping_tax_excl'] );
		}
		$shipping = (float) $invoice['total_shipping_tax_excl'];

		$totals[ __( 'Shipping (tax excl.)', 'bs-store' ) ] = $shipping > 0 ? $money( $shipping ) : __( 'Free', 'bs-store' );
		$totals[ __( 'Total (tax excl.)', 'bs-store' ) ]    = $money( (float) $invoice['total_paid_tax_excl'] );
		$totals[ __( 'Total tax', 'bs-store' ) ]            = $money( round( (float) $invoice['total_paid_tax_incl'] - (float) $invoice['total_paid_tax_excl'], 6 ) );
		$totals[ __( 'Total (tax incl.)', 'bs-store' ) ]    = $money( (float) $invoice['total_paid_tax_incl'] );

		return $totals;
	}

	/**
	 * Breakdown rows for printing.
	 *
	 * @param array<int,array{type:string,rate:float,base:float,tax:float}> $rows  Breakdown rows.
	 * @param Closure                                                       $money fn( float ): string.
	 * @return array<int,array<string,string>>
	 */
	public static function formatted_taxes( array $rows, Closure $money ): array {
		$labels = array(
			'products' => __( 'Products', 'bs-store' ),
			'shipping' => __( 'Shipping', 'bs-store' ),
			'wrapping' => __( 'Gift wrapping', 'bs-store' ),
		);

		return array_map(
			static fn( array $row ): array => array(
				'label' => $labels[ $row['type'] ] ?? $row['type'],
				'rate'  => PdfCommon::rate( $row['rate'] ),
				'base'  => $money( $row['base'] ),
				'tax'   => $money( $row['tax'] ),
			),
			$rows
		);
	}

	/**
	 * The amounts the tax breakdown needs from order lines.
	 *
	 * @param array<int,array<string,mixed>> $details Order line columns.
	 * @return array<int,array{tax_rate:float,total_excl:float,total_incl:float}>
	 */
	public static function tax_lines( array $details ): array {
		return array_values(
			array_map(
				static fn( array $detail ): array => array(
					'tax_rate'   => (float) $detail['tax_rate'],
					'total_excl' => (float) $detail['total_price_tax_excl'],
					'total_incl' => (float) $detail['total_price_tax_incl'],
				),
				$details
			)
		);
	}

	/**
	 * Shipping and wrapping of the invoice for the breakdown.
	 *
	 * @param OrderInvoice $invoice Invoice.
	 * @param Order        $order   Order (carrier tax rate).
	 * @return array<int,array{type:string,rate:float,excl:float,incl:float}>
	 */
	private static function extras( OrderInvoice $invoice, Order $order ): array {
		$wrap_excl = (float) $invoice->get( 'total_wrapping_tax_excl' );
		$wrap_incl = (float) $invoice->get( 'total_wrapping_tax_incl' );

		return array(
			array(
				'type' => 'shipping',
				'rate' => (float) $order->get( 'carrier_tax_rate' ),
				'excl' => (float) $invoice->get( 'total_shipping_tax_excl' ),
				'incl' => (float) $invoice->get( 'total_shipping_tax_incl' ),
			),
			array(
				'type' => 'wrapping',
				'rate' => $wrap_excl > 0 ? round( ( $wrap_incl / $wrap_excl - 1 ) * 100, 3 ) : 0.0,
				'excl' => $wrap_excl,
				'incl' => $wrap_incl,
			),
		);
	}

	/**
	 * Address lines stored on the invoice when it was made, else the current ones.
	 *
	 * @param string   $stored  Lines kept on the invoice, one per line.
	 * @param string[] $current Current address lines.
	 * @return string[]
	 */
	private static function address( string $stored, array $current ): array {
		$lines = array_values( array_filter( array_map( 'trim', explode( "\n", $stored ) ) ) );

		return array() === $lines ? $current : $lines;
	}

	/**
	 * Payments of the order: method, date and amount.
	 *
	 * @param Order   $order Order.
	 * @param Closure $money fn( float ): string.
	 * @return array<int,array<string,string>>
	 */
	private static function payments( Order $order, Closure $money ): array {
		$rows = array();
		foreach ( OrderPayment::paginate(
			array(
				'where'    => array( 'order_reference' => (string) $order->get( 'reference' ) ),
				'per_page' => 100,
			)
		)['rows'] as $payment ) {
			$rows[] = array(
				'method' => (string) $payment->get( 'payment_method' ),
				'date'   => PdfCommon::date( (string) $payment->get( 'date_add' ) ),
				'amount' => $money( (float) $payment->get( 'amount' ) ),
			);
		}

		return $rows;
	}
}
