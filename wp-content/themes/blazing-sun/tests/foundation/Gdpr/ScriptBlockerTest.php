<?php

declare(strict_types=1);

namespace BlazingSun\Tests\Foundation\Gdpr;

use BlazingSun\Gdpr\GdprSettings;
use BlazingSun\Gdpr\ScriptBlocker;
use PHPUnit\Framework\TestCase;

// phpcs:disable WordPress.WP.EnqueuedResources.NonEnqueuedScript -- the tags are test input for the blocker, nothing is printed.
final class ScriptBlockerTest extends TestCase {

	private ScriptBlocker $blocker;

	protected function setUp(): void {
		$GLOBALS['bs_test_options'] = array();
		\update_option( GdprSettings::OPTION_ENABLED, '1' );
		\update_option(
			GdprSettings::OPTION,
			array(
				'services' => array(
					array(
						'id'       => 'ga',
						'name'     => 'Google Analytics',
						'category' => 'statistics',
						'block'    => 'googletagmanager.com,/plugins/tracker/',
					),
					array(
						'id'       => 'cdn',
						'name'     => 'Our CDN',
						'category' => 'necessary',
						'block'    => 'cdn.example.net',
					),
				),
			)
		);
		$this->blocker = new ScriptBlocker();
	}

	public function test_a_listed_script_waits_for_its_sub_option(): void {
		$src = 'https://www.googletagmanager.com/gtag/js?id=G-1';
		$tag = "<script>var before=1;</script>\n<script type=\"module\" src=\"{$src}\" id=\"ga-js\"></script>\n";

		$held = $this->blocker->script_tag( $tag, 'ga', $src );

		$this->assertStringContainsString( '<script>var before=1;</script>', $held );
		$this->assertStringContainsString( '<script type="text/plain" data-bs-consent="ga" data-bs-type="module" src="' . $src . '" id="ga-js">', $held );
	}

	public function test_a_listed_path_on_this_site_is_held_back_too(): void {
		$src = \home_url( '/wp-content/plugins/tracker/t.js' );

		$this->assertStringContainsString( 'data-bs-consent="ga"', $this->blocker->script_tag( '<script src="' . $src . '"></script>', 't', $src ) );
	}

	public function test_scripts_from_other_domains_wait_for_third_party_consent(): void {
		$src = 'https://unknown.example.org/widget.js';

		$this->assertStringContainsString( 'data-bs-consent="third_party"', $this->blocker->script_tag( '<script src="' . $src . '"></script>', 'w', $src ) );
	}

	public function test_own_scripts_and_necessary_domains_load_straight_away(): void {
		$own = '<script src="' . \home_url( '/wp-content/themes/blazing-sun/app.js' ) . '"></script>';
		$cdn = '<script src="https://cdn.example.net/lib.js"></script>';

		$this->assertSame( $own, $this->blocker->script_tag( $own, 'app', \home_url( '/wp-content/themes/blazing-sun/app.js' ) ) );
		$this->assertSame( $cdn, $this->blocker->script_tag( $cdn, 'lib', 'https://cdn.example.net/lib.js' ) );
		$this->assertSame( '', $this->blocker->key_for( '/relative/file.js' ) );
	}

	public function test_other_domains_load_when_the_admin_switched_that_blocking_off(): void {
		\update_option( GdprSettings::OPTION, array( 'block_external' => false ) );

		$this->assertSame( '', $this->blocker->key_for( 'https://unknown.example.org/widget.js' ) );
	}

	public function test_nothing_is_held_back_while_gdpr_is_off(): void {
		\update_option( GdprSettings::OPTION_ENABLED, '0' );
		$tag = '<script src="https://www.googletagmanager.com/gtag/js"></script>';

		$this->assertSame( $tag, $this->blocker->script_tag( $tag, 'ga', 'https://www.googletagmanager.com/gtag/js' ) );
	}

	public function test_embedded_iframes_lose_their_src_until_allowed(): void {
		$html = '<p>Hi</p><iframe width="560" src="https://www.youtube.com/embed/x?a=1&amp;b=2" title="Video"></iframe><iframe src="' . \home_url( '/own.html' ) . '"></iframe>';

		$held = $this->blocker->iframes( $html );

		$this->assertStringContainsString( '<iframe width="560" data-bs-consent="third_party" data-bs-src="https://www.youtube.com/embed/x?a=1&amp;b=2" title="Video">', $held );
		$this->assertStringContainsString( '<iframe src="' . \home_url( '/own.html' ) . '">', $held );
	}
}
