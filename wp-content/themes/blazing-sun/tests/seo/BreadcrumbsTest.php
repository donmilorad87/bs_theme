<?php
/**
 * Tests for Breadcrumbs: pages that are not posts can give their own trail.
 *
 * @package BlazingSun\Tests\Seo
 */

namespace BlazingSun\Tests\Seo;

use BlazingSun\Seo\Breadcrumbs;

class BreadcrumbsTest extends SeoTestCase {

	protected function tearDown(): void {
		$GLOBALS['bs_test_filters'] = array();
		Breadcrumbs::instance()->reset();
		parent::tearDown();
	}

	public function test_a_page_can_give_its_own_trail(): void {
		$trail = array(
			array(
				'label' => 'Home',
				'url'   => 'https://example.com/',
			),
			array( 'label' => 'Shop' ),
		);
		$GLOBALS['bs_test_filters']['bs_breadcrumb_items'] = array( static fn( $items ) => $trail );
		Breadcrumbs::instance()->reset();

		$this->assertSame( $trail, Breadcrumbs::instance()->get_items() );
	}
}
