<?php

declare(strict_types=1);

namespace BlazingSun\Tests\Foundation\Profile;

use BlazingSun\Profile\ProfileSections;
use PHPUnit\Framework\TestCase;

final class ProfileSectionsTest extends TestCase {

	/**
	 * Paths the last render callback was called with.
	 *
	 * @var array<int,array<int,string>>
	 */
	private array $rendered = array();

	protected function setUp(): void {
		$GLOBALS['bs_test_filters'] = array();
		$this->rendered             = array();
	}

	protected function tearDown(): void {
		$GLOBALS['bs_test_filters'] = array();
	}

	private function add( array $sections ): void {
		$GLOBALS['bs_test_filters'][ ProfileSections::FILTER ][] = static fn( $so_far ) => array_merge( (array) $so_far, $sections );
	}

	private function orders(): array {
		return array(
			'id'       => 'orders',
			'label'    => 'Orders',
			'icon'     => 'box',
			'position' => 20,
			'count'    => 5,
			'render'   => function ( array $rest ): ?array {
				$this->rendered[] = $rest;
				return array() === $rest || array( '12' ) === $rest ? array(
					'title' => 'Order history',
					'html'  => '<p>orders</p>',
				) : null;
			},
		);
	}

	public function test_without_plugins_there_are_no_sections_and_the_page_stays_plain(): void {
		$this->assertSame( array(), ProfileSections::collect() );
		$this->assertSame( 'plain', ProfileSections::view( array(), '' )['mode'] );
	}

	public function test_without_plugins_a_sub_path_is_not_found(): void {
		$this->assertNull( ProfileSections::view( array(), 'orders' ) );
	}

	public function test_a_plugin_section_brings_the_own_details_section_and_sorts_by_position(): void {
		$this->add(
			array(
				array(
					'id'       => 'vouchers',
					'label'    => 'Vouchers',
					'position' => 60,
					'render'   => static fn(): ?array => null,
				),
				$this->orders(),
			)
		);

		$ids = array_column( ProfileSections::collect(), 'id' );

		$this->assertSame( array( ProfileSections::OWN, 'orders', 'vouchers' ), $ids );
	}

	public function test_invalid_entries_are_dropped(): void {
		$this->add(
			array(
				array( 'label' => 'No id' ),
				array( 'id' => 'nolabel' ),
				array(
					'id'    => 'nothing',
					'label' => 'Neither a panel nor a link',
				),
				array(
					'id'     => ProfileSections::OWN,
					'label'  => 'Takes the theme\'s own id',
					'render' => static fn(): ?array => null,
				),
				$this->orders(),
				array( 'label' => 'Duplicate' ) + $this->orders(),
				'not an array',
			)
		);

		$sections = ProfileSections::collect();

		$this->assertSame( array( ProfileSections::OWN, 'orders' ), array_column( $sections, 'id' ) );
		$this->assertSame( 'Orders', $sections[1]['label'] );
	}

	public function test_values_are_normalised(): void {
		$this->add(
			array(
				array(
					'id'    => 'My-Bookings',
					'label' => 'My bookings',
					'url'   => 'https://example.org/shop/my-bookings/',
					'icon'  => 'no-such-icon',
					'count' => '3',
				),
			)
		);

		$section = ProfileSections::collect()[1];

		$this->assertSame( 'my-bookings', $section['id'] );
		$this->assertSame( 'link', $section['icon'] );
		$this->assertSame( 50, $section['position'] );
		$this->assertSame( 3, $section['count'] );
		$this->assertNull( $section['render'] );
	}

	public function test_split_path(): void {
		$this->assertSame( array( '', array() ), ProfileSections::split_path( '' ) );
		$this->assertSame( array( 'orders', array() ), ProfileSections::split_path( 'orders/' ) );
		$this->assertSame( array( 'orders', array( '12' ) ), ProfileSections::split_path( '/orders/12/' ) );
		$this->assertSame( array( 'addresses', array( 'new' ) ), ProfileSections::split_path( 'addresses/new' ) );
	}

	public function test_split_path_refuses_odd_segments(): void {
		$this->assertNull( ProfileSections::split_path( 'orders/../x' ) );
		$this->assertNull( ProfileSections::split_path( 'Orders/12' ) );
		$this->assertNull( ProfileSections::split_path( 'a/b/c/d/e/f' ) );
	}

	public function test_dashboard_and_own_section_have_no_plugin_panel(): void {
		$this->add( array( $this->orders() ) );
		$sections = ProfileSections::collect();

		$this->assertSame(
			array(
				'mode'    => 'hub',
				'current' => '',
				'panel'   => null,
			),
			ProfileSections::view( $sections, '' )
		);
		$this->assertSame( ProfileSections::OWN, ProfileSections::view( $sections, ProfileSections::OWN )['current'] );
		$this->assertNull( ProfileSections::view( $sections, ProfileSections::OWN )['panel'] );
		$this->assertSame( array(), $this->rendered );
	}

	public function test_a_section_path_is_rendered_by_its_callback_with_the_rest_of_the_path(): void {
		$this->add( array( $this->orders() ) );
		$sections = ProfileSections::collect();

		$view = ProfileSections::view( $sections, 'orders/12' );

		$this->assertSame( 'orders', $view['current'] );
		$this->assertSame( '<p>orders</p>', $view['panel']['html'] );
		$this->assertSame( array( array( '12' ) ), $this->rendered );
	}

	public function test_unknown_paths_are_not_found(): void {
		$this->add(
			array(
				$this->orders(),
				array(
					'id'    => 'my-shop',
					'label' => 'My shop',
					'url'   => 'https://example.org/shop/seller/',
				),
			)
		);
		$sections = ProfileSections::collect();

		$this->assertNull( ProfileSections::view( $sections, 'nothing' ) );
		$this->assertNull( ProfileSections::view( $sections, 'orders/abc' ), 'the callback refused it' );
		$this->assertNull( ProfileSections::view( $sections, 'my-shop' ), 'a link section has no page here' );
		$this->assertNull( ProfileSections::view( $sections, ProfileSections::OWN . '/x' ) );
		$this->assertNull( ProfileSections::view( $sections, '../etc' ) );
	}

	public function test_a_panel_without_title_or_html_is_not_found(): void {
		$this->add(
			array(
				array(
					'id'     => 'odd',
					'label'  => 'Odd',
					'render' => static fn(): array => array( 'html' => 5 ),
				),
			)
		);

		$this->assertNull( ProfileSections::view( ProfileSections::collect(), 'odd' ) );
	}
}
