<?php
/**
 * The small rules behind the Preferences settings added for thirty bees parity.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Tests;

use BlazingSun\Store\Pdf\PdfCommon;
use BlazingSun\Store\Service\CustomerService;
use BlazingSun\Store\Service\FriendlyUrl;
use BlazingSun\Store\Service\OrderConversion;
use BlazingSun\Store\Service\ProductPresenter;
use BlazingSun\Store\Service\StoreHtml;
use BlazingSun\Store\Service\StoreLocator;
use PHPUnit\Framework\TestCase;

final class PreferencesParityTest extends TestCase {

	public function test_friendly_url_keeps_or_drops_non_latin_letters(): void {
		$this->assertSame( 'blue-dress', FriendlyUrl::make( 'Blue Dress', false ) );
		$this->assertSame( 'blue-dress', FriendlyUrl::make( 'Blue Dress', true ) );
		// WordPress' sanitize_title() percent-encodes letters it cannot turn into Latin ones; "off" drops them.
		$this->assertSame( 'a-b', FriendlyUrl::ascii_only( 'a-%d0%b0-b' ) );
		$this->assertSame( 'ab', FriendlyUrl::ascii_only( 'a%D0%B0b' ) );
		$this->assertSame( '', FriendlyUrl::ascii_only( '%d0%b0' ) );
		$this->assertSame( '', FriendlyUrl::make( '', false ) );
	}

	public function test_iframes_are_allowed_only_when_switched_on(): void {
		$this->assertArrayNotHasKey( 'iframe', StoreHtml::allowed( false ) );
		$allowed = StoreHtml::allowed( true );
		$this->assertArrayHasKey( 'iframe', $allowed );
		$this->assertArrayHasKey( 'src', $allowed['iframe'] );
		$this->assertArrayNotHasKey( 'srcdoc', $allowed['iframe'], 'no inline documents' );
		$this->assertArrayNotHasKey( 'onload', $allowed['iframe'] );
		$this->assertArrayHasKey( 'p', $allowed, 'the usual post tags stay' );
	}

	public function test_list_name_is_full_or_initial(): void {
		$this->assertSame( 'John Doe', CustomerService::list_name( 'John', 'Doe', true ) );
		$this->assertSame( 'J. Doe', CustomerService::list_name( 'John', 'Doe', false ) );
		$this->assertSame( 'Ž. Đukić', CustomerService::list_name( 'Željko', 'Đukić', false ), 'multibyte first letter' );
		$this->assertSame( 'Doe', CustomerService::list_name( '', 'Doe', false ) );
	}

	public function test_quantity_is_added_to_the_availability_text_when_shown(): void {
		$state = array(
			'state'     => 'in_stock',
			'text'      => 'In stock',
			'orderable' => true,
		);
		$this->assertSame( 'In stock (5 items)', ProductPresenter::with_quantity( $state, 5, true )['text'] );
		$this->assertSame( 'In stock (1 item)', ProductPresenter::with_quantity( $state, 1, true )['text'] );
		$this->assertSame( 'In stock', ProductPresenter::with_quantity( $state, 5, false )['text'], 'setting off' );
		$this->assertSame( 'In stock', ProductPresenter::with_quantity( $state, 0, true )['text'], 'nothing to count' );
		$out = array( 'state' => 'out_of_stock' ) + $state;
		$this->assertSame( 'In stock', ProductPresenter::with_quantity( $out, 5, true )['text'], 'only for products in stock' );
	}

	public function test_store_hours_from_lines_or_imported_json(): void {
		$lines = StoreLocator::hours( "09:00 - 19:00\n09:00 - 17:00\n\n\n\n10:00 - 14:00\n" );
		$this->assertCount( 7, $lines );
		$this->assertSame( array( 'Monday', '09:00 - 19:00' ), array( $lines[0]['day'], $lines[0]['hours'] ) );
		$this->assertSame( 'Closed', $lines[2]['hours'] );
		$this->assertSame( array( 'Saturday', '10:00 - 14:00' ), array( $lines[5]['day'], $lines[5]['hours'] ) );

		$json = StoreLocator::hours( '["09:00 - 19:00","09:00 - 19:00","","","","",""]' );
		$this->assertSame( '09:00 - 19:00', $json[1]['hours'] );
		$this->assertSame( 'Closed', $json[6]['hours'] );

		$this->assertSame( array(), StoreLocator::hours( '' ), 'no hours, no table' );
		$this->assertSame( array(), StoreLocator::hours( "\n\n" ) );
	}

	public function test_map_markers_skip_stores_without_a_position(): void {
		$markers = StoreLocator::markers(
			array(
				array(
					'name'      => 'A',
					'latitude'  => '45.25',
					'longitude' => '19.84',
					'address'   => 'Main 1',
				),
				array(
					'name'      => 'B',
					'latitude'  => '0',
					'longitude' => '0',
					'address'   => '',
				),
				array(
					'name'      => 'C',
					'latitude'  => '95',
					'longitude' => '10',
					'address'   => '',
				),
			)
		);
		$this->assertCount( 1, $markers );
		$this->assertSame( 45.25, $markers[0]['lat'] );
		$this->assertSame( 'A', $markers[0]['name'] );
	}

	public function test_shop_address_includes_the_state(): void {
		$this->assertSame(
			array( 'Shop', 'Main 1', '33101 Miami', 'Florida', 'United States' ),
			PdfCommon::shop_lines(
				array(
					'BS_SHOP_NAME'    => 'Shop',
					'BS_SHOP_ADDR1'   => 'Main 1',
					'BS_SHOP_CODE'    => '33101',
					'BS_SHOP_CITY'    => 'Miami',
					'BS_SHOP_STATE'   => 'Florida',
					'BS_SHOP_COUNTRY' => 'United States',
				)
			)
		);
	}

	public function test_order_confirmation_code_gets_its_variables_and_waits_for_consent(): void {
		$vars = array(
			'bought_products'     => array(
				array(
					'id_product' => 3,
					'name'       => 'Shoe </script><script>alert(1)',
					'price'      => 10.5,
					'quantity'   => 2,
				),
			),
			'total_paid_tax_incl' => 21.0,
			'currency'            => array( 'iso_code' => 'EUR' ),
		);
		$open = OrderConversion::script( $vars, 'track(total_paid_tax_incl);', false );
		$held = OrderConversion::script( $vars, 'track(total_paid_tax_incl);', true );

		$this->assertStringStartsWith( '<script>', $open );
		$this->assertStringContainsString( 'var total_paid_tax_incl = 21', $open );
		$this->assertStringContainsString( 'var currency = {"iso_code":"EUR"};', $open );
		$this->assertStringNotContainsString( '</script><script>alert', $open, 'data cannot close the script' );
		$this->assertStringEndsWith( "track(total_paid_tax_incl);\n</script>\n", $open );
		$this->assertStringStartsWith( '<script type="text/plain" data-bs-consent="statistics">', $held );
		$this->assertSame( '', OrderConversion::script( $vars, "  \n ", false ), 'no code, nothing printed' );
		$this->assertSame( 'track();', OrderConversion::strip_tags( '<script type="text/javascript">track();</script>' ), 'script tags typed around the code are dropped' );
	}
}
