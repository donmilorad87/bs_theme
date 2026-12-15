<?php
/**
 * Settings and which popup a page shows.
 *
 * @package BlazingSun\ExitPopup
 */

declare(strict_types=1);

use BlazingSun\ExitPopup\Service\PopupService;
use BlazingSun\ExitPopup\Service\Settings;
use PHPUnit\Framework\TestCase;

/**
 * Covers Settings and PopupService.
 */
final class PopupServiceTest extends TestCase {

	private PopupService $service;

	protected function setUp(): void {
		$GLOBALS['bs_exit_popup_test_posts']   = array();
		$GLOBALS['bs_exit_popup_test_meta']    = array();
		$GLOBALS['bs_exit_popup_test_options'] = array( Settings::OPTION => array( 'default_popup' => 1 ) );
		bs_exit_popup_test_add( 1, 'bs_exit_popup' );
		bs_exit_popup_test_add( 2, 'bs_exit_popup' );
		bs_exit_popup_test_add( 3, 'bs_exit_popup', 'draft' );
		bs_exit_popup_test_add( 10, 'page' );
		bs_exit_popup_test_add( 11, 'product' );
		$this->service = new PopupService();
	}

	public function test_defaults(): void {
		$this->assertSame(
			array(
				'default_popup' => 0,
				'post_types'    => array( 'post', 'page' ),
				'delay_seconds' => 2,
				'repeat_days'   => 1,
			),
			Settings::sanitize( array() )
		);
	}

	public function test_settings_are_cleaned_and_kept_in_range(): void {
		$clean = Settings::sanitize(
			array(
				'default_popup' => '7x',
				'post_types'    => array( 'page', 'Bad Type!', '' ),
				'delay_seconds' => 9999,
				'repeat_days'   => -3,
			)
		);

		$this->assertSame( 7, $clean['default_popup'] );
		$this->assertSame( array( 'page', 'badtype' ), $clean['post_types'] );
		$this->assertSame( 60, $clean['delay_seconds'] );
		$this->assertSame( 3, $clean['repeat_days'] );
		$this->assertSame( 0, Settings::sanitize( array( 'repeat_days' => '0' ) )['repeat_days'] );
	}

	public function test_a_page_shows_the_default_popup(): void {
		$this->assertSame( 1, $this->service->popup_for( 10 ) );
	}

	public function test_a_page_can_choose_another_popup_or_none(): void {
		$GLOBALS['bs_exit_popup_test_meta'][10] = '2';
		$this->assertSame( 2, $this->service->popup_for( 10 ) );

		$GLOBALS['bs_exit_popup_test_meta'][10] = PopupService::NONE;
		$this->assertSame( 0, $this->service->popup_for( 10 ) );
	}

	public function test_a_chosen_popup_that_is_not_published_falls_back_to_the_default(): void {
		$GLOBALS['bs_exit_popup_test_meta'][10] = '3';
		$this->assertSame( 1, $this->service->popup_for( 10 ) );

		$GLOBALS['bs_exit_popup_test_meta'][10] = '10';
		$this->assertSame( 1, $this->service->popup_for( 10 ) );
	}

	public function test_no_default_and_other_content_types_show_nothing(): void {
		$this->assertSame( 0, $this->service->popup_for( 11 ) );
		$this->assertSame( 0, $this->service->popup_for( 404 ) );

		$GLOBALS['bs_exit_popup_test_options'] = array();
		$this->assertSame( 0, $this->service->popup_for( 10 ) );
	}

	public function test_only_published_popups_count(): void {
		$this->assertTrue( $this->service->is_popup( 1 ) );
		$this->assertFalse( $this->service->is_popup( 3 ) );
		$this->assertFalse( $this->service->is_popup( 10 ) );
		$this->assertTrue( $this->service->is_popup( 3, false ) );
	}
}
