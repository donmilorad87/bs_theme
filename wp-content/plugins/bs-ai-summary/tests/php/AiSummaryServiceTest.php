<?php
/**
 * Link building and the show / hide rule.
 *
 * @package BlazingSun\AiSummary
 */

declare(strict_types=1);

use BlazingSun\AiSummary\Service\AiSummaryService;
use BlazingSun\AiSummary\Service\Settings;
use PHPUnit\Framework\TestCase;

/**
 * Covers AiSummaryService.
 */
final class AiSummaryServiceTest extends TestCase {

	private const SETTINGS = array(
		'services'   => array( 'chatgpt', 'claude' ),
		'prompt'     => 'Summarize {url} & explain',
		'heading'    => '',
		'post_types' => array( 'post' ),
	);

	public function test_links_follow_the_chosen_services_in_order(): void {
		$links = ( new AiSummaryService() )->links( 'https://example.com/a b/?x=1&y=2', self::SETTINGS );

		$this->assertSame( array( 'chatgpt', 'claude' ), array_column( $links, 'key' ) );
		$this->assertSame( 'ChatGPT', $links[0]['label'] );
	}

	public function test_the_whole_prompt_is_encoded_into_one_query_value(): void {
		$links = ( new AiSummaryService() )->links( 'https://example.com/?x=1&y=2', self::SETTINGS );

		$this->assertSame(
			Settings::SERVICES['claude']['url'] . rawurlencode( 'Summarize https://example.com/?x=1&y=2 & explain' ),
			$links[1]['url']
		);
		$this->assertStringNotContainsString( '&y=2', $links[1]['url'] );
	}

	public function test_no_page_address_or_no_services_gives_no_links(): void {
		$service = new AiSummaryService();

		$this->assertSame( array(), $service->links( '', self::SETTINGS ) );
		$this->assertSame( array(), $service->links( 'https://example.com/', array( 'services' => array() ) + self::SETTINGS ) );
	}

	public function test_shown_only_on_chosen_post_types_that_are_not_hidden(): void {
		$service = new AiSummaryService();

		$this->assertTrue( $service->should_show( 'post', false, self::SETTINGS ) );
		$this->assertFalse( $service->should_show( 'post', true, self::SETTINGS ) );
		$this->assertFalse( $service->should_show( 'page', false, self::SETTINGS ) );
		$this->assertFalse( $service->should_show( 'post', false, array( 'services' => array() ) + self::SETTINGS ) );
	}
}
