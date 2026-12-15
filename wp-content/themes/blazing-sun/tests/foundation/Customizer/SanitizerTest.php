<?php
/**
 * Tests for Customizer Sanitizer.
 *
 * @package BlazingSun\Tests\Foundation
 */

declare(strict_types=1);

namespace BlazingSun\Tests\Foundation\Customizer;

use BlazingSun\Customizer\Support\PositionChoices;
use BlazingSun\Customizer\Support\Sanitizer;
use PHPUnit\Framework\TestCase;

final class SanitizerTest extends TestCase {

	private Sanitizer $sanitizer;

	protected function setUp(): void {
		parent::setUp();
		$this->sanitizer = new Sanitizer( new PositionChoices() );
	}

	public function test_position_accepts_known_value(): void {
		$this->assertSame( 'header', $this->sanitizer->position( 'header' ) );
	}

	public function test_position_falls_back_to_top_header_for_unknown(): void {
		$this->assertSame( 'top_header', $this->sanitizer->position( 'garbage' ) );
	}

	public function test_toggle_position_falls_back_to_header_for_unknown(): void {
		$this->assertSame( 'header', $this->sanitizer->toggle_position( 'garbage' ) );
	}

	public function test_theme_mode_only_accepts_dark_or_light(): void {
		$this->assertSame( 'dark', $this->sanitizer->theme_mode( 'dark' ) );
		$this->assertSame( 'light', $this->sanitizer->theme_mode( 'light' ) );
		$this->assertSame( 'light', $this->sanitizer->theme_mode( 'other' ) );
	}

	public function test_checkbox(): void {
		$this->assertTrue( $this->sanitizer->checkbox( 'yes' ) );
		$this->assertTrue( $this->sanitizer->checkbox( 1 ) );
		$this->assertFalse( $this->sanitizer->checkbox( '' ) );
		$this->assertFalse( $this->sanitizer->checkbox( 0 ) );
	}

	public function test_float_coerces_to_float(): void {
		$this->assertSame( 1.5, $this->sanitizer->float( '1.5' ) );
		$this->assertSame( 0.0, $this->sanitizer->float( 'abc' ) );
	}

	public function test_contact_point_returns_empty_object_for_garbage_json(): void {
		$this->assertSame( '{}', $this->sanitizer->contact_point( 'not-json' ) );
	}

	public function test_contact_point_roundtrips_valid_payload(): void {
		$in  = wp_json_encode(
			array(
				'telephone'    => '+1 555 1234',
				'email'        => 'hello@example.com',
				'contact_type' => 'customer service',
				'address'      => array(
					'city'    => 'Portland',
					'country' => 'US',
				),
			),
		);
		$out = json_decode( $this->sanitizer->contact_point( $in ), true );
		$this->assertSame( '+1 555 1234', $out['telephone'] );
		$this->assertSame( 'hello@example.com', $out['email'] );
		$this->assertSame( 'Portland', $out['address']['city'] );
	}

	public function test_social_networks_returns_empty_list_for_garbage(): void {
		$this->assertSame( '[]', $this->sanitizer->social_networks( 'not-json' ) );
	}

	public function test_social_networks_filters_out_entries_without_name_or_url(): void {
		$in  = wp_json_encode(
			array(
				array(
					'name' => '',
					'url'  => 'https://x.example.com',
				),
				array(
					'name' => 'Twitter',
					'url'  => '',
				),
				array(
					'name' => 'GitHub',
					'url'  => 'https://github.com/x',
				),
			),
		);
		$out = json_decode( $this->sanitizer->social_networks( $in ), true );
		$this->assertCount( 1, $out );
		$this->assertSame( 'GitHub', $out[0]['name'] );
	}
}
