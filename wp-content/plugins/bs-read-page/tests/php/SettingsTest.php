<?php
/**
 * Settings sanitising.
 *
 * @package BlazingSun\ReadPage
 */

declare(strict_types=1);

use BlazingSun\ReadPage\Service\Settings;
use PHPUnit\Framework\TestCase;

/**
 * Covers Settings.
 */
// phpcs:disable WordPress.PHP.DiscouragedPHPFunctions.runtime_configuration_putenv -- the tests set and clear the environment key on purpose.
final class SettingsTest extends TestCase {

	protected function setUp(): void {
		$GLOBALS['bs_read_page_test_options'] = array();
	}

	public function test_defaults_are_openai_with_the_echo_voice(): void {
		$settings = Settings::get();

		$this->assertSame( 'openai', $settings['engine'] );
		$this->assertSame( 'echo', $settings['openai_voice'] );
		$this->assertSame( '', $settings['api_key'] );
		$this->assertSame( 1.0, $settings['browser_rate'] );
	}

	public function test_unknown_engine_and_voice_fall_back_to_defaults(): void {
		$clean = Settings::sanitize(
			array(
				'engine'       => 'evil',
				'openai_voice' => '"; DROP',
			)
		);

		$this->assertSame( 'openai', $clean['engine'] );
		$this->assertSame( 'echo', $clean['openai_voice'] );
	}

	public function test_browser_engine_voice_rate_and_pitch_are_kept_within_range(): void {
		$clean = Settings::sanitize(
			array(
				'engine'        => 'browser',
				'browser_voice' => 'Google UK English Female <b>',
				'browser_rate'  => '9',
				'browser_pitch' => 'abc',
			)
		);

		$this->assertSame( 'browser', $clean['engine'] );
		$this->assertSame( 'Google UK English Female', $clean['browser_voice'] );
		$this->assertSame( 2.0, $clean['browser_rate'] );
		$this->assertSame( 1.0, $clean['browser_pitch'] );
	}

	public function test_an_empty_key_field_keeps_the_stored_key(): void {
		$GLOBALS['bs_read_page_test_options'][ Settings::OPTION ] = array( 'api_key' => 'sk-stored' );

		$this->assertSame( 'sk-stored', Settings::sanitize( array( 'api_key' => '' ) )['api_key'] );
		$this->assertSame( 'sk-new', Settings::sanitize( array( 'api_key' => " sk-new\n" ) )['api_key'] );
		$this->assertSame( '', Settings::sanitize( array( 'remove_api_key' => '1' ) )['api_key'] );
	}

	public function test_instructions_are_plain_text_and_capped(): void {
		$clean = Settings::sanitize( array( 'openai_instructions' => '<script>x</script>Calm, warm female narrator.' . str_repeat( 'a', 5000 ) ) );

		$this->assertStringNotContainsString( '<script>', $clean['openai_instructions'] );
		$this->assertStringContainsString( 'Calm, warm female narrator.', $clean['openai_instructions'] );
		$this->assertLessThanOrEqual( 4096, mb_strlen( $clean['openai_instructions'] ) );
	}

	public function test_the_stored_key_is_used_when_no_constant_or_environment_key_exists(): void {
		putenv( 'OPENAI_API_KEY' );
		$GLOBALS['bs_read_page_test_options'][ Settings::OPTION ] = array( 'api_key' => 'sk-stored' );

		$this->assertSame( 'sk-stored', Settings::api_key() );
		$this->assertFalse( Settings::api_key_is_external() );
	}

	public function test_an_environment_key_wins_over_the_stored_one(): void {
		$GLOBALS['bs_read_page_test_options'][ Settings::OPTION ] = array( 'api_key' => 'sk-stored' );
		putenv( 'OPENAI_API_KEY=sk-env' );

		$this->assertSame( 'sk-env', Settings::api_key() );
		$this->assertTrue( Settings::api_key_is_external() );
		putenv( 'OPENAI_API_KEY' );
	}

	public function test_page_instructions_are_plain_text_within_the_api_limit(): void {
		$this->assertSame( 'Read slowly', Settings::clean_instructions( ' <b>Read slowly</b> ' ) );
		$this->assertSame( '', Settings::clean_instructions( array( 'x' ) ) );
		$this->assertSame( 4096, mb_strlen( Settings::clean_instructions( str_repeat( 'a', 5000 ) ) ) );
	}
}
