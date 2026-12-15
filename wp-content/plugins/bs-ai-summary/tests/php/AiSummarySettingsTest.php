<?php
/**
 * Settings sanitising.
 *
 * @package BlazingSun\AiSummary
 */

declare(strict_types=1);

use BlazingSun\AiSummary\Service\Settings;
use PHPUnit\Framework\TestCase;

/**
 * Covers Settings.
 */
final class AiSummarySettingsTest extends TestCase {

	protected function setUp(): void {
		$GLOBALS['bs_ai_summary_test_options'] = array();
	}

	public function test_defaults_show_every_service_on_posts(): void {
		$settings = Settings::get();

		$this->assertSame( array_keys( Settings::SERVICES ), $settings['services'] );
		$this->assertSame( array( 'post' ), $settings['post_types'] );
		$this->assertStringContainsString( '{url}', $settings['prompt'] );
		$this->assertSame( '', $settings['heading'] );
	}

	public function test_unknown_services_are_dropped_and_none_may_be_chosen(): void {
		$clean = Settings::sanitize( array( 'services' => array( 'claude', 'evil"><script>', '' ) ) );
		$this->assertSame( array( 'claude' ), $clean['services'] );

		$clean = Settings::sanitize( array( 'services' => array( '' ) ) );
		$this->assertSame( array(), $clean['services'] );
	}

	public function test_prompt_always_carries_the_address_placeholder_and_no_markup(): void {
		$clean = Settings::sanitize( array( 'prompt' => '<b>Explain</b> this article' ) );
		$this->assertSame( 'Explain this article {url}', $clean['prompt'] );

		$clean = Settings::sanitize( array( 'prompt' => '   ' ) );
		$this->assertStringContainsString( '{url}', $clean['prompt'] );

		$clean = Settings::sanitize( array( 'prompt' => str_repeat( 'a', 2000 ) . ' {url}' ) );
		$this->assertLessThanOrEqual( 500, mb_strlen( $clean['prompt'] ) );
		$this->assertStringContainsString( '{url}', $clean['prompt'] );
	}

	public function test_post_types_are_cleaned_keys(): void {
		$clean = Settings::sanitize( array( 'post_types' => array( 'page', 'My Type!', '', array( 'x' ) ) ) );

		$this->assertSame( array( 'page', 'mytype' ), $clean['post_types'] );
	}

	public function test_wrong_types_fall_back_to_defaults(): void {
		$clean = Settings::sanitize( 'not an array' );

		$this->assertSame( Settings::get(), $clean );
	}

	public function test_a_page_with_its_own_choice_replaces_assistants_and_question_only(): void {
		$site = Settings::sanitize(
			array(
				'heading'    => 'Ask AI',
				'post_types' => array( 'page' ),
			)
		);
		$page = Settings::for_page(
			$site,
			array(
				'services' => array( 'grok', 'nope' ),
				'prompt'   => 'Explain',
			)
		);

		$this->assertSame( array( 'grok' ), $page['services'] );
		$this->assertSame( 'Explain {url}', $page['prompt'] );
		$this->assertSame( 'Ask AI', $page['heading'] );
		$this->assertSame( array( 'page' ), $page['post_types'] );
	}

	public function test_a_page_without_its_own_choice_uses_the_site_settings(): void {
		$site = Settings::get();

		$this->assertSame( $site, Settings::for_page( $site, '' ) );
		$this->assertSame( $site, Settings::for_page( $site, array() ) );
	}

	public function test_page_values_keep_only_assistants_and_question(): void {
		$this->assertSame(
			array( 'services', 'prompt' ),
			array_keys(
				Settings::sanitize_page(
					array(
						'heading'    => 'x',
						'post_types' => array( 'page' ),
					)
				)
			)
		);
	}
}
