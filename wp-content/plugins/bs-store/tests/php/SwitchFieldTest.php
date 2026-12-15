<?php
/**
 * The yes / no switch: one real checkbox (so forms post exactly what they did) dressed as thirty bees' YES | NO pill.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Tests;

use BlazingSun\Store\Admin\SwitchField;
use PHPUnit\Framework\TestCase;

final class SwitchFieldTest extends TestCase {

	public function test_on_switch_is_a_ticked_checkbox_posting_one(): void {
		$html = SwitchField::html( 'bs-store-x', 'BS_X', true, 'bs-store-x-help' );

		$this->assertSame( 1, substr_count( $html, '<input' ), 'exactly one input, so the posted fields do not change' );
		$this->assertStringContainsString( 'type="checkbox" id="bs-store-x" name="BS_X" value="1" checked="checked" aria-describedby="bs-store-x-help"', $html );
		$this->assertStringContainsString( 'class="bs-store-switch"', $html );
		$this->assertStringContainsString( '<span class="bs-store-switch__yes" aria-hidden="true">Yes</span>', $html );
		$this->assertStringContainsString( '<span class="bs-store-switch__no" aria-hidden="true">No</span>', $html );
	}

	public function test_off_switch_and_escaping(): void {
		$html = SwitchField::html( 'a"b', 'settings[x"y]', false );

		$this->assertStringNotContainsString( 'checked', $html );
		$this->assertStringNotContainsString( 'aria-describedby', $html );
		$this->assertStringContainsString( 'id="a&quot;b" name="settings[x&quot;y]"', $html );
	}

	public function test_extra_attributes_are_escaped_and_keys_cleaned(): void {
		$html = SwitchField::html(
			'i',
			'n',
			false,
			'',
			array(
				'data-bs-x' => '"><b>',
				'on"click'  => 'x',
			)
		);

		$this->assertStringContainsString( 'data-bs-x="&quot;&gt;&lt;b&gt;"', $html );
		$this->assertStringNotContainsString( 'on"click', $html );
		$this->assertStringContainsString( 'onclick="x"', $html, 'the key keeps only safe characters' );
	}
}
