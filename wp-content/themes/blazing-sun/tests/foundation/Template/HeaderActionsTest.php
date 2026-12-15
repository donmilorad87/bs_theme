<?php
/**
 * The site header offers plugins one place for their header items (the store's mini-cart): bs_header_actions.
 *
 * @package BlazingSun\Tests\Foundation
 */

declare(strict_types=1);

namespace BlazingSun\Tests\Foundation\Template;

use PHPUnit\Framework\TestCase;

final class HeaderActionsTest extends TestCase {

	public function test_header_fires_the_action_once_inside_the_masthead(): void {
		$html = (string) file_get_contents( dirname( __DIR__, 3 ) . '/header.php' );
		$this->assertSame( 1, substr_count( $html, "do_action( 'bs_header_actions' )" ) );
		$masthead = strpos( $html, 'id="bs-masthead"' );
		$action   = strpos( $html, "do_action( 'bs_header_actions' )" );
		$end      = strpos( $html, '</header>' );
		$this->assertNotFalse( $masthead );
		$this->assertTrue( $masthead < $action && $action < $end, 'the action belongs to the main header bar' );
	}
}
