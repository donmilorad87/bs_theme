<?php
/**
 * Guards the "Abandoned carts" menu section the same way BS Store's ScreensTest guards the store's own sections, and
 * the reminder templates it registers.
 *
 * @package BlazingSun\StoreRecovery
 */

declare(strict_types=1);

namespace BlazingSun\StoreRecovery\Tests;

use BlazingSun\Store\Admin\CrudScreen;
use BlazingSun\Store\Admin\CustomScreen;
use BlazingSun\Store\Admin\CustomScreenInterface;
use BlazingSun\Store\Admin\Screens;
use BlazingSun\Store\Admin\SettingsScreen;
use BlazingSun\Store\Notify\Templates;
use BlazingSun\StoreRecovery\Admin\Sections\Recovery;
use BlazingSun\StoreRecovery\Controller\ExtensionController;
use BlazingSun\StoreRecovery\Service\TemplateTexts;
use PHPUnit\Framework\TestCase;

final class RecoverySectionTest extends TestCase {

	public function test_screens_follow_the_store_rules(): void {
		$section = Recovery::section();
		$this->assertSame( 33, $section['position'] );
		foreach ( $section['screens'] as $screen ) {
			$this->assertMatchesRegularExpression( '/^bs-store-recovery-[a-z-]+$/', $screen->slug );
			if ( $screen instanceof CustomScreen ) {
				$this->assertTrue( is_subclass_of( $screen->handler, CustomScreenInterface::class ), $screen->slug );
				continue;
			}
			if ( $screen instanceof SettingsScreen ) {
				foreach ( $screen->fields as $name => $spec ) {
					$this->assertStringStartsWith( 'BS_RECOVERY_', $name );
					$this->assertContains( $spec['type'], array( 'number', 'switch' ) );
				}
				continue;
			}
			$this->assertInstanceOf( CrudScreen::class, $screen );
			$fields = $screen->model::definition()['fields'];
			foreach ( array_keys( $screen->columns ) as $field ) {
				$this->assertArrayHasKey( $field, $fields, $screen->slug . ': ' . $field );
			}
			foreach ( $screen->fields as $field => $spec ) {
				$this->assertArrayHasKey( $field, $fields, $screen->slug . ': ' . $field );
				$this->assertSame( 'select' === $spec['type'], isset( $spec['options'] ), $screen->slug . ': ' . $field );
			}
		}
	}

	public function test_the_section_joins_the_store_menu_through_the_filter(): void {
		$extension = ( new \ReflectionClass( ExtensionController::class ) )->newInstanceWithoutConstructor();
		// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited, WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- BS Store's shared test filter registry.
		$GLOBALS['bs_test_filters']['bs_store_section_classes'] = array( array( $extension, 'section' ) );
		Screens::reset();
		try {
			$this->assertArrayHasKey( 'recovery', Screens::sections() );
			$this->assertNotNull( Screens::find( 'bs-store-recovery-carts' ) );
			$this->assertNotNull( Screens::find( 'bs-store-notify-channels' ), 'the store\'s Notifications section stays' );
		} finally {
			unset( $GLOBALS['bs_test_filters']['bs_store_section_classes'] );
			Screens::reset();
		}
	}

	public function test_six_reminder_templates_with_every_channel_text(): void {
		// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited, WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- BS Store's shared test filter registry.
		$GLOBALS['bs_test_filters']['bs_store_notification_templates'] = array( array( TemplateTexts::class, 'register' ) );
		try {
			$events = Templates::events();
		} finally {
			unset( $GLOBALS['bs_test_filters']['bs_store_notification_templates'] );
		}
		foreach ( array( 'cart', 'checkout' ) as $kind ) {
			foreach ( array( 1, 2, 3 ) as $position ) {
				$template = $events[ 'recovery_' . $kind . '_' . $position ];
				foreach ( Templates::FIELDS as $field ) {
					$this->assertNotSame( '', $template[ $field ], $kind . $position . ' ' . $field );
				}
				$this->assertStringContainsString( '{cart_url}', $template['html'] );
				$this->assertStringContainsString( '{cart_url}', $template['sms'] );
			}
		}
		$this->assertStringContainsString( '{voucher_code}', $events['recovery_cart_3']['html'] );
		$this->assertArrayHasKey( 'test', $events, 'the store\'s own template stays' );
	}

	public function test_a_reminder_renders_escaped_per_channel(): void {
		$template = TemplateTexts::register( array() )['recovery_cart_1'];
		$message  = Templates::render(
			'recovery_cart_1',
			$template,
			array(
				'firstname'  => '<Ana>',
				'shop'       => 'Shop & Co',
				'cart_url'   => 'https://shop.test/?bs_store_recover=a.b',
				'cart_total' => '10,00 €',
				'products'   => "1 × Candle\n2 × Mug",
			)
		);
		$this->assertStringContainsString( '&lt;Ana&gt;', $message->html );
		$this->assertStringContainsString( '1 × Candle<br>', $message->html );
		$this->assertStringContainsString( 'href="https://shop.test/?bs_store_recover=a.b"', $message->html );
		$this->assertStringContainsString( 'Shop & Co: you left products', $message->sms );
		$this->assertSame( 'https://shop.test/?bs_store_recover=a.b', $message->push_url );
		$this->assertSame( 'cart_abandoned', $message->event );
		$this->assertStringNotContainsString( '<p>', $message->text );
	}
}
