<?php
/**
 * Tests for the data the PDF documents hand to their templates.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Tests;

use BlazingSun\Store\Pdf\CreditSlipPdf;
use BlazingSun\Store\Pdf\DeliverySlipPdf;
use BlazingSun\Store\Pdf\InvoicePdf;
use BlazingSun\Store\Pdf\OrderReturnPdf;
use BlazingSun\Store\Pdf\PdfCommon;
use Closure;
use PHPUnit\Framework\TestCase;

final class PdfDocumentsTest extends TestCase {

	private static function money(): Closure {
		return static fn( float $amount ): string => number_format( $amount, 2 ) . ' EUR';
	}

	public function testNumbersCarryThePrefixAndSixDigits(): void {
		$this->assertSame( '#IN000012', InvoicePdf::number( '#IN', 12 ) );
		$this->assertSame( '#DE000003', DeliverySlipPdf::number( '#DE', 3 ) );
		$this->assertSame( '#CS000045', CreditSlipPdf::number( '#CS', 45 ) );
		$this->assertSame( '#RE000007', OrderReturnPdf::number( '#RE', 7 ) );
	}

	public function testTaxBreakdownGroupsLinesByRateAndAddsShipping(): void {
		$lines    = array(
			array(
				'tax_rate'   => 20.0,
				'total_excl' => 100.0,
				'total_incl' => 120.0,
			),
			array(
				'tax_rate'   => 20.0,
				'total_excl' => 50.0,
				'total_incl' => 60.0,
			),
			array(
				'tax_rate'   => 10.0,
				'total_excl' => 30.0,
				'total_incl' => 33.0,
			),
			array(
				'tax_rate'   => 0.0,
				'total_excl' => 5.0,
				'total_incl' => 5.0,
			),
		);
		$shipping = array(
			array(
				'type' => 'shipping',
				'rate' => 20.0,
				'excl' => 10.0,
				'incl' => 12.0,
			),
		);
		$found    = InvoicePdf::tax_breakdown( $lines, 0.0, $shipping, 2 );

		$this->assertSame(
			array(
				array(
					'type' => 'products',
					'rate' => 20.0,
					'base' => 150.0,
					'tax'  => 30.0,
				),
				array(
					'type' => 'products',
					'rate' => 10.0,
					'base' => 30.0,
					'tax'  => 3.0,
				),
				array(
					'type' => 'shipping',
					'rate' => 20.0,
					'base' => 10.0,
					'tax'  => 2.0,
				),
			),
			$found['rows']
		);
		$this->assertSame( 190.0, $found['base'] );
		$this->assertSame( 35.0, $found['tax'] );
	}

	public function testTaxBreakdownTakesTheDiscountOffTheProductBases(): void {
		$lines = array(
			array(
				'tax_rate'   => 20.0,
				'total_excl' => 100.0,
				'total_incl' => 120.0,
			),
		);
		$found = InvoicePdf::tax_breakdown( $lines, 0.1, array(), 2 );

		$this->assertSame( 90.0, $found['rows'][0]['base'] );
		$this->assertSame( 18.0, $found['rows'][0]['tax'] );
		$this->assertSame( 18.0, $found['tax'] );
	}

	public function testTaxBreakdownSkipsEmptyExtras(): void {
		$found = InvoicePdf::tax_breakdown(
			array(),
			0.0,
			array(
				array(
					'type' => 'wrapping',
					'rate' => 20.0,
					'excl' => 0.0,
					'incl' => 0.0,
				),
			),
			2
		);
		$this->assertSame( array(), $found['rows'] );
		$this->assertSame( 0.0, $found['tax'] );
	}

	public function testInvoiceRowsShowPricesWithoutTax(): void {
		$rows = InvoicePdf::product_rows(
			array(
				array(
					'product_reference'    => 'REF-1',
					'product_name'         => 'Majica - Size: M',
					'tax_rate'             => 20.0,
					'product_price'        => 12.5,
					'unit_price_tax_excl'  => 10.0,
					'product_quantity'     => 3,
					'total_price_tax_excl' => 30.0,
					'image'                => '',
				),
			),
			self::money()
		);

		$this->assertSame(
			array(
				array(
					'reference' => 'REF-1',
					'name'      => 'Majica - Size: M',
					'tax_rate'  => '20 %',
					'base'      => '12.50 EUR',
					'unit'      => '10.00 EUR',
					'quantity'  => '3',
					'total'     => '30.00 EUR',
					'image'     => '',
				),
			),
			$rows
		);
	}

	public function testInvoiceTotalsListOnlyWhatTheOrderHas(): void {
		$totals = InvoicePdf::totals(
			array(
				'total_products'          => 100.0,
				'total_discount_tax_excl' => 0.0,
				'total_shipping_tax_excl' => 10.0,
				'total_wrapping_tax_excl' => 0.0,
				'total_paid_tax_excl'     => 110.0,
				'total_paid_tax_incl'     => 132.0,
			),
			self::money()
		);

		$this->assertSame(
			array(
				'Total products (tax excl.)' => '100.00 EUR',
				'Shipping (tax excl.)'       => '10.00 EUR',
				'Total (tax excl.)'          => '110.00 EUR',
				'Total tax'                  => '22.00 EUR',
				'Total (tax incl.)'          => '132.00 EUR',
			),
			$totals
		);

		$with = InvoicePdf::totals(
			array(
				'total_products'          => 100.0,
				'total_discount_tax_excl' => 5.0,
				'total_shipping_tax_excl' => 0.0,
				'total_wrapping_tax_excl' => 2.0,
				'total_paid_tax_excl'     => 97.0,
				'total_paid_tax_incl'     => 116.4,
			),
			self::money()
		);
		$this->assertSame( '-5.00 EUR', $with['Discounts (tax excl.)'] );
		$this->assertSame( '2.00 EUR', $with['Gift wrapping (tax excl.)'] );
		$this->assertSame( 'Free', $with['Shipping (tax excl.)'] );
	}

	public function testCreditSlipRowsAndTotals(): void {
		$rows = CreditSlipPdf::product_rows(
			array(
				array(
					'product_reference'    => 'R',
					'product_name'         => 'Šolja',
					'tax_rate'             => 20.0,
					'unit_price_tax_excl'  => 5.0,
					'product_quantity'     => 2,
					'total_price_tax_excl' => 10.0,
				),
			),
			self::money()
		);
		$this->assertSame( '10.00 EUR', $rows[0]['total'] );
		$this->assertSame( '2', $rows[0]['quantity'] );
		$this->assertSame( '20 %', $rows[0]['tax_rate'] );

		$totals = CreditSlipPdf::totals(
			array(
				'total_products_tax_excl' => 10.0,
				'total_products_tax_incl' => 12.0,
				'total_shipping_tax_excl' => 5.0,
				'total_shipping_tax_incl' => 6.0,
			),
			self::money()
		);
		$this->assertSame(
			array(
				'Total products (tax excl.)' => '10.00 EUR',
				'Shipping (tax excl.)'       => '5.00 EUR',
				'Total (tax excl.)'          => '15.00 EUR',
				'Total tax'                  => '3.00 EUR',
				'Total refunded (tax incl.)' => '18.00 EUR',
			),
			$totals
		);
	}

	public function testDeliveryAndReturnRowsHaveNoPrices(): void {
		$detail = array(
			'product_reference' => 'R',
			'product_name'      => 'Чаша',
			'product_quantity'  => 4,
			'image'             => '',
		);
		$this->assertSame(
			array(
				array(
					'reference' => 'R',
					'name'      => 'Чаша',
					'quantity'  => '4',
					'image'     => '',
				),
			),
			DeliverySlipPdf::product_rows( array( $detail ) )
		);
		$this->assertSame( '4', OrderReturnPdf::product_rows( array( $detail ) )[0]['quantity'] );
	}

	public function testShopLinesSkipEmptySettings(): void {
		$this->assertSame(
			array( 'Shop d.o.o.', 'Main 1', '11000 Beograd', 'Srbija' ),
			PdfCommon::shop_lines(
				array(
					'BS_SHOP_NAME'    => 'Shop d.o.o.',
					'BS_SHOP_ADDR1'   => 'Main 1',
					'BS_SHOP_ADDR2'   => '',
					'BS_SHOP_CODE'    => '11000',
					'BS_SHOP_CITY'    => 'Beograd',
					'BS_SHOP_COUNTRY' => 'Srbija',
				)
			)
		);
	}

	public function testDateRangeIsCheckedAndOrdered(): void {
		$this->assertSame( array( '2026-01-01 00:00:00', '2026-01-31 23:59:59' ), PdfCommon::date_range( '2026-01-01', '2026-01-31' ) );
		$this->assertSame( array( '2026-01-01 00:00:00', '2026-01-31 23:59:59' ), PdfCommon::date_range( '2026-01-31', '2026-01-01' ) );
		$this->assertNull( PdfCommon::date_range( '2026-13-01', '2026-01-31' ) );
		$this->assertNull( PdfCommon::date_range( '', '2026-01-31' ) );
	}

	public function test_accent_colour_is_a_safe_hex_and_its_tint_is_light(): void {
		$this->assertSame( '#ff6b35', PdfCommon::accent( '#FF6B35' ) );
		$this->assertSame( '#ff6b35', PdfCommon::accent( 'red;}<b>' ), 'anything else falls back to the theme default' );
		$this->assertSame( '#aabbcc', PdfCommon::accent( '#abc' ) );
		// 15 % of the colour over white: light enough for dark text on table headings.
		$this->assertSame( '#ffe9e1', PdfCommon::tint( '#ff6b35', 0.15 ) );
		$this->assertSame( '#ffffff', PdfCommon::tint( '#ff6b35', 0.0 ) );
	}
}
