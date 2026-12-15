<?php
/**
 * Settings sanitising.
 *
 * @package BlazingSun\RelatedPages
 */

declare(strict_types=1);

use BlazingSun\RelatedPages\Service\RelatedPagesService;
use BlazingSun\RelatedPages\Service\Settings;
use PHPUnit\Framework\TestCase;

/**
 * Covers Settings.
 */
final class RelatedPagesSettingsTest extends TestCase {

	protected function setUp(): void {
		$GLOBALS['bs_related_pages_test_options'] = array();
	}

	protected function tearDown(): void {
		$GLOBALS['bs_related_pages_test_options'] = array();
	}

	public function test_defaults_are_pages_and_posts_with_the_standard_heading(): void {
		$this->assertSame(
			array(
				'post_types' => array( 'page', 'post' ),
				'heading'    => '',
			),
			Settings::get()
		);
	}

	public function test_values_are_cleaned_and_no_type_may_be_chosen(): void {
		$clean = Settings::sanitize(
			array(
				'post_types' => array( 'page', 'My Type!', '', array( 'x' ) ),
				'heading'    => ' <b>See also</b> ',
			)
		);

		$this->assertSame( array( 'page', 'mytype' ), $clean['post_types'] );
		$this->assertSame( 'See also', $clean['heading'] );
		$this->assertSame( array(), Settings::sanitize( array( 'post_types' => array( '' ) ) )['post_types'] );
	}

	public function test_the_chosen_types_are_the_ones_with_related_pages(): void {
		$GLOBALS['bs_related_pages_test_options'][ Settings::OPTION ] = array( 'post_types' => array( 'product' ) );

		$this->assertSame( array( 'product' ), RelatedPagesService::post_types() );
	}
}
