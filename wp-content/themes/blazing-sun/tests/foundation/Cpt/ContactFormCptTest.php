<?php
/**
 * The default contact form is seeded from wp-admin only, so public page views
 * never pay for the "is there a form yet?" query.
 *
 * @package BlazingSun\Tests\Foundation
 */

declare(strict_types=1);

namespace BlazingSun\Tests\Foundation\Cpt;

use BlazingSun\Cpt\ContactFormCpt;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/cpt-shadow-functions.php';

final class ContactFormCptTest extends TestCase {

	public static function setUpBeforeClass(): void {
		require_once dirname( __DIR__, 2 ) . '/bootstrap-wp-stubs.php';
	}

	protected function setUp(): void {
		$GLOBALS['bs_test_inserted_posts'] = array();
		$GLOBALS['bs_test_posts']          = array();
		$GLOBALS['bs_test_options']        = array();
	}

	public function test_a_public_request_does_not_seed(): void {
		( new ContactFormCpt() )->register();

		$this->assertSame( array(), $GLOBALS['bs_test_inserted_posts'] );
	}

	public function test_wp_admin_seeds_the_first_form(): void {
		$GLOBALS['bs_test_options']['_is_admin'] = true;

		( new ContactFormCpt() )->register();

		$this->assertCount( 1, $GLOBALS['bs_test_inserted_posts'] );
	}
}
