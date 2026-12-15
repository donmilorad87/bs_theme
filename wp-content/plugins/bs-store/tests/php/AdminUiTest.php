<?php
/**
 * The small markup helpers of the store's admin screens (thirty bees' list and page elements in the Blazing Sun look):
 * every value they print is escaped, and their accessible names say what a control does.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Tests;

use BlazingSun\Store\Admin\Ui\Badge;
use BlazingSun\Store\Admin\Ui\EmptyState;
use BlazingSun\Store\Admin\Ui\FieldAddon;
use BlazingSun\Store\Admin\Ui\Kpi;
use BlazingSun\Store\Admin\Ui\RowMenu;
use BlazingSun\Store\Admin\Ui\StatusIcon;
use BlazingSun\Store\Admin\Ui\Toolbar;
use PHPUnit\Framework\TestCase;

final class AdminUiTest extends TestCase {

	public function test_count_badge(): void {
		$this->assertSame( '<span class="bs-store-count">244</span>', Badge::count( 244 ) );
	}

	public function test_status_badge_picks_the_readable_text_colour(): void {
		$this->assertSame( '#000000', Badge::text_color( '#32CD32' ), 'black on light green' );
		$this->assertSame( '#ffffff', Badge::text_color( '#8f0621' ), 'white on dark red' );
		$this->assertSame( '#ffffff', Badge::text_color( '#4169E1' ), 'white on royal blue' );
		$this->assertSame( '#000000', Badge::text_color( '#FF8C00' ), 'black on orange' );
		$this->assertSame( '#000000', Badge::text_color( '#fff' ), 'short form' );

		$html = Badge::status( 'Payment <b>error</b>', '#8f0621' );
		$this->assertStringContainsString( 'class="bs-store-status"', $html );
		$this->assertStringContainsString( 'style="--bs-store-status-bg:#8f0621;--bs-store-status-fg:#ffffff"', $html );
		$this->assertStringContainsString( 'Payment &lt;b&gt;error&lt;/b&gt;', $html );
	}

	public function test_status_badge_ignores_a_colour_that_is_not_hex(): void {
		$html = Badge::status( 'Odd', 'red;background:url(x)' );

		$this->assertStringNotContainsString( 'style=', $html );
		$this->assertStringContainsString( 'bs-store-status--plain', $html );
	}

	public function test_status_icon_states_and_link(): void {
		$on = StatusIcon::html( true );
		$this->assertStringContainsString( 'bs-store-status-icon--on', $on );
		$this->assertStringContainsString( 'role="img" aria-label="Yes"', $on );
		$this->assertStringNotContainsString( '<a ', $on );

		$off = StatusIcon::html( false, 'https://x.test/?a=1&b="2"' );
		$this->assertStringContainsString( 'bs-store-status-icon--off', $off );
		$this->assertStringContainsString( '<a class="bs-store-status-icon bs-store-status-icon--off" href="https://x.test/?a=1&amp;b=&quot;2&quot;"', $off );
		$this->assertStringContainsString( 'aria-label="No — click to switch on"', $off );
		$this->assertStringContainsString( 'aria-hidden="true"', $off, 'the drawing is hidden from screen readers' );
	}

	public function test_toolbar_button(): void {
		$html = Toolbar::button( 'Add <new>', 'https://x.test/a?b=1&c=2', 'plus-alt2', true );

		$this->assertStringContainsString( 'class="button button-primary bs-store-tool"', $html );
		$this->assertStringContainsString( 'href="https://x.test/a?b=1&amp;c=2"', $html );
		$this->assertStringContainsString( '<span class="dashicons dashicons-plus-alt2" aria-hidden="true"></span>', $html );
		$this->assertStringContainsString( 'Add &lt;new&gt;', $html );

		$plain = Toolbar::button( 'Help', '#', 'x" onclick="y' );
		$this->assertStringContainsString( 'class="button bs-store-tool"', $plain );
		$this->assertStringNotContainsString( 'onclick="', $plain, 'icon name keeps only safe characters' );
		$this->assertStringContainsString( 'dashicons-xonclicky"', $plain );
	}

	public function test_kpi_row(): void {
		$html = Kpi::row(
			array(
				array(
					'label' => 'Orders',
					'value' => '12',
					'sub'   => '30 days',
					'icon'  => 'cart',
					'tone'  => 'blue',
				),
				array(
					'label' => 'Sales <x>',
					'value' => '1 200,00 RSD',
					'tone'  => 'nope',
				),
			)
		);

		$this->assertStringStartsWith( '<ul class="bs-store-kpis" aria-label="Key figures">', $html );
		$this->assertSame( 2, substr_count( $html, '<li class="bs-store-kpi' ) );
		$this->assertStringContainsString( 'bs-store-kpi--blue', $html );
		$this->assertStringContainsString( 'bs-store-kpi--neutral', $html, 'an unknown tone falls back' );
		$this->assertStringContainsString( 'Sales &lt;x&gt;', $html );
		$this->assertStringContainsString( '<span class="bs-store-kpi__sub">30 days</span>', $html );
		$this->assertSame( '', Kpi::row( array() ) );
	}

	public function test_field_addon(): void {
		$html = FieldAddon::wrap( '<input id="f">', 'f', '€', '%' );

		$this->assertSame(
			'<span class="bs-store-addon"><span class="bs-store-addon__unit" id="f-prefix">€</span><input id="f"><span class="bs-store-addon__unit" id="f-suffix">%</span></span>',
			$html
		);
		$this->assertSame( '<input id="f">', FieldAddon::wrap( '<input id="f">', 'f', '', '' ), 'nothing to add' );
		$this->assertSame( 'f-suffix', FieldAddon::describedby( array( 'suffix' => 'kg' ), 'f' ) );
		$this->assertSame(
			'f-prefix f-suffix',
			FieldAddon::describedby(
				array(
					'prefix' => '€',
					'suffix' => 'kg',
				),
				'f'
			)
		);
		$this->assertStringContainsString( '&lt;b&gt;', FieldAddon::wrap( '<input>', 'g', '<b>', '' ) );
	}

	public function test_empty_state(): void {
		$html = EmptyState::html( 'No <orders> yet.', '<a class="button" href="#">Add</a>' );

		$this->assertStringContainsString( '<p class="bs-store-empty__text">No &lt;orders&gt; yet.</p>', $html );
		$this->assertStringContainsString( '<a class="button" href="#">Add</a>', $html, 'the button is passed already escaped' );
	}

	public function test_row_menu(): void {
		$html = RowMenu::html(
			'https://x.test/?id=1&a=edit',
			array( 'delete' => '<a href="#d">Delete</a>' ),
			'Candle'
		);

		$this->assertStringContainsString( '<a class="button button-small" href="https://x.test/?id=1&amp;a=edit">Edit<span class="screen-reader-text"> Candle</span></a>', $html );
		$this->assertStringContainsString( '<details class="bs-store-rowmenu__more">', $html );
		$this->assertStringContainsString( 'More actions for Candle', $html );
		$this->assertStringContainsString( '<li><a href="#d">Delete</a></li>', $html );

		$this->assertStringNotContainsString( '<details', RowMenu::html( '#', array(), 'X' ), 'no menu without extra actions' );
	}
}
