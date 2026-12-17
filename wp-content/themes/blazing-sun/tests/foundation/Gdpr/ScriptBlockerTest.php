<?php

declare(strict_types=1);

namespace BlazingSun\Tests\Foundation\Gdpr;

use BlazingSun\Gdpr\GdprSettings;
use BlazingSun\Gdpr\ScriptBlocker;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/GdprFakes.php';

// phpcs:disable WordPress.WP.EnqueuedResources.NonEnqueuedScript, WordPress.WP.EnqueuedResources.NonEnqueuedStylesheet -- the tags are test input for the blocker, nothing is printed.
final class ScriptBlockerTest extends TestCase {

	private ScriptBlocker $blocker;

	protected function setUp(): void {
		$GLOBALS['bs_test_options'] = array();
		$GLOBALS['bs_test_filters'] = array();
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

	private static function page( string $head, string $body = '' ): string {
		return "<!DOCTYPE html>\n<html lang=\"en\"><head><meta charset=\"utf-8\">{$head}</head><body>{$body}</body></html>";
	}

	public function test_a_listed_script_waits_for_its_sub_option_and_inline_scripts_stay(): void {
		$src  = 'https://www.googletagmanager.com/gtag/js?id=G-1';
		$held = $this->blocker->html( self::page( "<script>var before=1;</script><script type=\"module\" src=\"{$src}\" id=\"ga-js\"></script>" ) );

		$this->assertStringContainsString( '<script>var before=1;</script>', $held );
		$this->assertStringContainsString( '<script type="text/plain" src="' . $src . '" id="ga-js" data-bs-consent="ga" data-bs-type="module">', $held );
	}

	public function test_hard_coded_tags_anywhere_in_the_page_are_covered(): void {
		$own  = \home_url( '/wp-content/plugins/tracker/t.js' );
		$held = $this->blocker->html( self::page( '', '<footer><script src="' . $own . '"></script><script src="https://unknown.example.org/w.js"></script></footer>' ) );

		$this->assertStringContainsString( 'src="' . $own . '" data-bs-consent="ga"', $held, 'A listed path on this site is held back too.' );
		$this->assertStringContainsString( 'src="https://unknown.example.org/w.js" data-bs-consent="third_party"', $held );
	}

	public function test_own_scripts_and_necessary_domains_load_straight_away_and_the_page_is_untouched(): void {
		$page = self::page( '<script src="' . \home_url( '/app.js' ) . '"></script><script src="https://cdn.example.net/lib.js"></script>' );

		$this->assertSame( $page, $this->blocker->html( $page ) );
		$this->assertSame( '', $this->blocker->key_for( '/relative/file.js' ) );
	}

	public function test_other_domains_load_when_the_admin_switched_that_blocking_off(): void {
		\update_option( GdprSettings::OPTION, array( 'block_external' => false ) );

		$this->assertSame( '', $this->blocker->key_for( 'https://unknown.example.org/widget.js' ) );
	}

	public function test_nothing_is_held_back_while_gdpr_is_off_or_for_fragments(): void {
		\update_option( GdprSettings::OPTION_ENABLED, '0' );
		$page = self::page( '<script src="https://www.googletagmanager.com/gtag/js"></script>' );

		$this->assertSame( $page, $this->blocker->html( $page ) );

		\update_option( GdprSettings::OPTION_ENABLED, '1' );
		$this->assertSame( '{"a":1}', $this->blocker->html( '{"a":1}' ), 'JSON and other non-pages pass through.' );
	}

	public function test_iframes_lose_their_src_until_allowed(): void {
		$held = $this->blocker->html( self::page( '', '<p>Hi</p><iframe width="560" src="https://www.youtube.com/embed/x?a=1&amp;b=2" title="Video"></iframe><iframe src="' . \home_url( '/own.html' ) . '"></iframe>' ) );

		$this->assertStringContainsString( '<iframe width="560" title="Video" data-bs-consent="third_party" data-bs-src="https://www.youtube.com/embed/x?a=1&amp;b=2"></iframe>', $held );
		$this->assertStringContainsString( '<iframe src="' . \home_url( '/own.html' ) . '"></iframe>', $held );
	}

	public function test_tracking_pixels_and_listed_fonts_are_held_back_but_normal_images_are_not(): void {
		$held = $this->blocker->html(
			self::page(
				'<link rel="stylesheet" href="https://googletagmanager.com/fonts.css"><link rel="preconnect" href="https://other.example"><link rel="icon" href="https://googletagmanager.com/x.ico">',
				'<img src="https://px.tracker.net/p.gif" width="1" height="1" alt=""><img src="https://cdn.example.org/photo.jpg" width="800" height="600" srcset="a.jpg 1x" alt="Photo"><img src="' . \home_url( '/spacer.gif' ) . '" width="1" height="1" alt="">'
			)
		);

		$this->assertStringContainsString( '<img width="1" height="1" alt="" data-bs-consent="third_party" data-bs-src="https://px.tracker.net/p.gif">', $held );
		$this->assertStringContainsString( 'src="https://cdn.example.org/photo.jpg"', $held );
		$this->assertStringContainsString( 'src="' . \home_url( '/spacer.gif' ) . '"', $held );
		$this->assertStringContainsString( '<link rel="stylesheet" data-bs-consent="ga" data-bs-src="https://googletagmanager.com/fonts.css">', $held );
		$this->assertStringContainsString( '<link rel="preconnect" href="https://other.example">', $held, 'Unlisted links stay.' );
		$this->assertStringContainsString( '<link rel="icon" href="https://googletagmanager.com/x.ico">', $held, 'Only styles, fonts and hints are held back.' );
	}

	public function test_already_held_back_and_template_content_is_left_alone(): void {
		$page = self::page( '', '<script type="text/plain" data-bs-consent="marketing" src="https://ads.example/a.js"></script><template data-bs-consent="ga"><script src="https://www.googletagmanager.com/gtag/js"></script></template>' );

		$this->assertSame( $page, $this->blocker->html( $page ) );
	}

	/** @return array<int,string> URLs a browser loads from evil.com although parse_url sees no host, or another one. */
	public static function bypass_urls(): array {
		return array(
			'backslashes after the scheme' => array( 'https:\\\\evil.com/x.js' ),
			'slash backslash'              => array( '/\\evil.com/x.js' ),
			'two backslashes'              => array( '\\\\evil.com/x.js' ),
			'tab inside the scheme'        => array( "ht\ttps://evil.com/x.js" ),
			'newline inside the host'      => array( "https://ev\nil.com/x.js" ),
			'backslash before userinfo'    => array( 'https://evil.com\\@example.com/x.js' ),
			'scheme without slashes'       => array( 'https:evil.com/x.js' ),
			'protocol-relative'            => array( '//evil.com/x.js' ),
			'own host as userinfo'         => array( 'https://example.com@evil.com/x.js' ),
			'upper-case scheme'            => array( 'HTTPS://EVIL.COM/x.js' ),
		);
	}

	#[DataProvider( 'bypass_urls' )]
	public function test_other_origin_urls_are_read_as_a_browser_reads_them( string $url ): void {
		$held = $this->blocker->html( self::page( '', '<script src="' . htmlspecialchars( $url ) . '"></script><iframe src="' . htmlspecialchars( $url ) . '"></iframe>' ) );

		$this->assertSame( 2, substr_count( $held, 'data-bs-consent="third_party"' ), $url );
		$this->assertStringNotContainsString( '<iframe src=', $held );
	}

	public function test_own_urls_written_in_browser_forms_stay_own(): void {
		$page = self::page( '', '<script src="https:\\\\example.com/a.js"></script><script src="//cdn2.example.com/b.js"></script><script src="/c.js"></script><script src="data:text/javascript,1"></script><script src="https://example.com./d.js"></script>' );

		$this->assertSame( $page, $this->blocker->html( $page ) );
	}

	public function test_media_embeds_objects_and_srcsets_are_held_back_too(): void {
		$held = $this->blocker->html(
			self::page(
				'',
				'<img src="' . \home_url( '/a.png' ) . '" srcset="https://www.googletagmanager.com/a.png 2x" alt="">'
				. '<video src="https://videos.example.org/v.mp4"></video>'
				. '<video><source src="https://videos.example.org/v.webm" type="video/webm"></video>'
				. '<audio src="https://audio.example.org/a.mp3"></audio>'
				. '<embed src="https://flash.example.org/e.swf">'
				. '<object data="https://docs.example.org/d.pdf"></object>'
				. '<picture><source srcset="https://cdn.example.org/a.webp"><img src="https://cdn.example.org/a.jpg" alt=""></picture>'
			)
		);

		$this->assertStringContainsString( 'data-bs-consent="ga" data-bs-srcset="https://www.googletagmanager.com/a.png 2x" data-bs-src="' . \home_url( '/a.png' ) . '"', $held, 'A listed srcset holds the whole image.' );
		$this->assertStringContainsString( '<video data-bs-consent="third_party" data-bs-src="https://videos.example.org/v.mp4">', $held );
		$this->assertStringContainsString( '<source type="video/webm" data-bs-consent="third_party" data-bs-src="https://videos.example.org/v.webm">', $held );
		$this->assertStringContainsString( '<audio data-bs-consent="third_party" data-bs-src="https://audio.example.org/a.mp3">', $held );
		$this->assertStringContainsString( '<embed data-bs-consent="third_party" data-bs-src="https://flash.example.org/e.swf">', $held );
		$this->assertStringContainsString( '<object data-bs-consent="third_party" data-bs-data="https://docs.example.org/d.pdf">', $held );
		$this->assertStringContainsString( '<picture><source srcset="https://cdn.example.org/a.webp"><img src="https://cdn.example.org/a.jpg" alt=""></picture>', $held, 'Unlisted pictures are images.' );
	}


	public function test_a_blocking_error_fails_closed_and_logs_no_url(): void {
		$GLOBALS['bs_test_filters']['bs_gdpr_services'] = array(
			static function (): array {
				throw new \RuntimeException( 'broken at /secret-path?token=abc' );
			},
		);
		$page = self::page( '<script src="https://evil.example/x.js?id=1" async></script><script src="/own.js"></script>', "<iframe src='https://evil.example/frame'></iframe><iframe src=\"" . \home_url( '/own.html' ) . '"></iframe>' );

		$held = '';
		$log  = ErrorLog::during(
			function () use ( $page, &$held ): void {
				$held = $this->blocker->html( $page );
			}
		);

		$this->assertStringContainsString( '<script type="text/plain" data-bs-src="https://evil.example/x.js?id=1" async></script>', $held );
		$this->assertStringContainsString( '<script src="/own.js"></script>', $held );
		$this->assertStringContainsString( "<iframe data-bs-src='https://evil.example/frame'></iframe>", $held );
		$this->assertStringContainsString( '<iframe src="' . \home_url( '/own.html' ) . '"></iframe>', $held );
		$this->assertStringContainsString( 'Blazing Sun GDPR', $log );
		$this->assertStringNotContainsString( 'secret-path', $log );
		$this->assertStringNotContainsString( 'evil.example', $log );
	}

	public function test_fail_open_is_an_explicit_choice(): void {
		$GLOBALS['bs_test_filters']['bs_gdpr_services']           = array(
			static function (): array {
				throw new \RuntimeException( 'broken' );
			},
		);
		$GLOBALS['bs_test_filters']['bs_gdpr_blocking_fail_open'] = array( static fn(): bool => true );
		$page = self::page( '<script src="https://evil.example/x.js"></script>' );

		ErrorLog::during(
			function () use ( $page ): void {
				$this->assertSame( $page, $this->blocker->html( $page ) );
			}
		);
	}
}
