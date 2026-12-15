<?php
/**
 * Which pages a page lists as related.
 *
 * @package BlazingSun\RelatedPages
 */

declare(strict_types=1);

use BlazingSun\RelatedPages\Service\RelatedPagesService;
use PHPUnit\Framework\TestCase;

/**
 * Covers RelatedPagesService.
 */
final class RelatedPagesServiceTest extends TestCase {

	private RelatedPagesService $service;

	protected function setUp(): void {
		$GLOBALS['bs_related_pages_test_posts'] = array();
		$GLOBALS['bs_related_pages_test_meta']  = array();
		bs_related_pages_test_add( 1, 'Slots' );
		bs_related_pages_test_add( 2, 'Free slots', 1 );
		bs_related_pages_test_add( 3, 'Megaways', 1 );
		bs_related_pages_test_add( 4, 'Draft child', 1, 'draft' );
		bs_related_pages_test_add( 5, 'Casinos' );
		$this->service = new RelatedPagesService();
	}

	public function test_settings_are_cleaned(): void {
		$clean = RelatedPagesService::sanitize(
			array(
				'hide'   => '1',
				'custom' => 'yes',
				'pages'  => array( '3', '3', 'abc', '-2', array( 'x' ) ),
				'titles' => array(
					3 => ' <b>Best</b> Megaways ',
					2 => '',
					9 => 'Not chosen',
				),
				'evil'   => 'x',
			)
		);

		$this->assertSame(
			array(
				'hide'   => true,
				'custom' => true,
				'pages'  => array( 3, 2 ),
				'titles' => array( 3 => 'Best Megaways' ),
			),
			$clean
		);
		$this->assertSame(
			array(
				'hide'   => false,
				'custom' => false,
				'pages'  => array(),
				'titles' => array(),
			),
			RelatedPagesService::sanitize( 'nonsense' )
		);
	}

	public function test_a_page_lists_its_children_by_default(): void {
		$this->assertSame(
			array(
				array(
					'title' => 'Free slots',
					'url'   => 'https://example.com/?p=2',
				),
				array(
					'title' => 'Megaways',
					'url'   => 'https://example.com/?p=3',
				),
			),
			$this->service->pages_to_show( 1 )
		);
	}

	public function test_a_page_without_children_lists_its_siblings(): void {
		$this->assertSame( array( 'Megaways' ), array_column( $this->service->pages_to_show( 2 ), 'title' ) );
	}

	public function test_a_top_page_without_children_lists_the_other_top_pages(): void {
		$this->assertSame( array( 'Slots' ), array_column( $this->service->pages_to_show( 5 ), 'title' ) );
	}

	public function test_chosen_pages_replace_the_default_in_the_chosen_order_with_their_own_link_text(): void {
		$GLOBALS['bs_related_pages_test_meta'][1] = array(
			'custom' => true,
			'pages'  => array( 5, 4, 99, 1, 3 ),
			'titles' => array( 5 => 'All casinos' ),
		);

		// 4 is a draft, 99 does not exist, 1 is the page itself.
		$this->assertSame( array( 'All casinos', 'Megaways' ), array_column( $this->service->pages_to_show( 1 ), 'title' ) );
	}

	public function test_choosing_by_hand_without_a_valid_page_falls_back_to_the_default(): void {
		$GLOBALS['bs_related_pages_test_meta'][1] = array(
			'custom' => true,
			'pages'  => array( 99 ),
		);

		$this->assertCount( 2, $this->service->pages_to_show( 1 ) );
	}

	public function test_a_page_can_hide_the_list(): void {
		$GLOBALS['bs_related_pages_test_meta'][1] = array( 'hide' => true );

		$this->assertSame( array(), $this->service->pages_to_show( 1 ) );
	}

	public function test_other_content_types_and_missing_pages_list_nothing(): void {
		bs_related_pages_test_add( 7, 'Product', 0, 'publish', 'product' );

		$this->assertSame( array(), $this->service->pages_to_show( 7 ) );
		$this->assertSame( array(), $this->service->pages_to_show( 404 ) );
	}
}
