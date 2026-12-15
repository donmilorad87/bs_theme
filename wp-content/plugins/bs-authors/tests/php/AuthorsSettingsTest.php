<?php
/**
 * Settings sanitising.
 *
 * @package BlazingSun\Authors
 */

declare(strict_types=1);

use BlazingSun\Authors\Service\Settings;
use PHPUnit\Framework\TestCase;

/**
 * Covers Settings.
 */
final class AuthorsSettingsTest extends TestCase {

	protected function setUp(): void {
		$GLOBALS['bs_authors_test_options'] = array();
	}

	public function test_defaults_show_the_fact_checker_on_posts_and_pages(): void {
		$this->assertSame(
			array(
				'default_author'       => 0,
				'default_fact_checker' => 0,
				'show_fact_checker'    => true,
				'post_types'           => array( 'post', 'page' ),
			),
			Settings::get()
		);
	}

	public function test_values_are_cleaned(): void {
		$clean = Settings::sanitize(
			array(
				'default_author'       => '12abc',
				'default_fact_checker' => -7,
				'show_fact_checker'    => '0',
				'post_types'           => array( 'page', 'My Type!', '', array( 'x' ) ),
			)
		);

		$this->assertSame( 12, $clean['default_author'] );
		$this->assertSame( 7, $clean['default_fact_checker'] );
		$this->assertFalse( $clean['show_fact_checker'] );
		$this->assertSame( array( 'page', 'mytype' ), $clean['post_types'] );
	}

	public function test_wrong_types_fall_back_to_defaults(): void {
		$this->assertSame( Settings::get(), Settings::sanitize( 'not an array' ) );
	}
}
