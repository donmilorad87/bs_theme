<?php

declare(strict_types=1);

namespace BlazingSun\Tests\Foundation\Sidebar;

use BlazingSun\Sidebar\LayoutRules;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class LayoutRulesTest extends TestCase {

	private const ON_FOR_POSTS = array(
		'enabled' => true,
		'types'   => array( 'post', 'archive' ),
	);

	/**
	 * @return array<string,array{0:array{enabled:bool,types:string[]},1:string,2:string,3:bool,4:bool}>
	 */
	public static function visibility_cases(): array {
		$off = array(
			'enabled' => false,
			'types'   => array( 'post', 'archive' ),
		);

		return array(
			'global on, type listed'                 => array( self::ON_FOR_POSTS, 'post', '', false, true ),
			'global on, type not listed'             => array( self::ON_FOR_POSTS, 'page', '', false, false ),
			'global off'                             => array( $off, 'post', '', false, false ),
			'page says show, global off'             => array( $off, 'page', 'show', false, true ),
			'page says hide, global on'              => array( self::ON_FOR_POSTS, 'post', 'hide', false, false ),
			'full width hides the inherited sidebar' => array( self::ON_FOR_POSTS, 'post', '', true, false ),
			'full width keeps an explicit show'      => array( self::ON_FOR_POSTS, 'post', 'show', true, true ),
			'checkout type never inherits'           => array( self::ON_FOR_POSTS, 'none', '', false, false ),
			'checkout page may still show'           => array( self::ON_FOR_POSTS, 'none', 'show', false, true ),
			'unknown override counts as inherit'     => array( self::ON_FOR_POSTS, 'post', 'bogus', false, true ),
		);
	}

	/**
	 * @param array{enabled:bool,types:string[]} $side
	 */
	#[DataProvider( 'visibility_cases' )]
	public function test_visibility( array $side, string $type, string $override, bool $full_width, bool $expected ): void {
		$this->assertSame( $expected, LayoutRules::visible( $side, $type, $override, $full_width ) );
	}

	/**
	 * @return array<string,array{0:array<string,mixed>,1:string}>
	 */
	public static function page_type_cases(): array {
		return array(
			'store catalogue'    => array( array( 'store_path' => 'coffee-and-tea' ), 'shop' ),
			'store cart'         => array(
				array(
					'store_path'    => 'cart',
					'store_private' => true,
				),
				'none',
			),
			'404'                => array( array( 'not_found' => true ), '404' ),
			'search'             => array( array( 'search' => true ), 'search' ),
			'product post type'  => array( array( 'shop' => true ), 'shop' ),
			'page'               => array( array( 'page' => true ), 'page' ),
			'cart page template' => array(
				array(
					'page'     => true,
					'template' => 'shop-cart',
				),
				'none',
			),
			'no-asides template' => array(
				array(
					'page'     => true,
					'template' => 'site-wide',
				),
				'none',
			),
			'post'               => array( array( 'singular' => true ), 'post' ),
			'blog and archives'  => array( array( 'archive' => true ), 'archive' ),
			'anything else'      => array( array(), 'none' ),
		);
	}

	/**
	 * @param array<string,mixed> $conditions
	 */
	#[DataProvider( 'page_type_cases' )]
	public function test_page_type( array $conditions, string $expected ): void {
		$this->assertSame( $expected, LayoutRules::page_type( $conditions ) );
	}

	public function test_global_sidebar_prefers_the_current_language(): void {
		$candidates = array(
			array(
				'id'       => 3,
				'language' => '',
			),
			array(
				'id'       => 2,
				'language' => 'sr',
			),
			array(
				'id'       => 1,
				'language' => 'en',
			),
		);

		$this->assertSame( 1, LayoutRules::pick_global( $candidates, 'en', 'sr' ) );
		$this->assertSame( 2, LayoutRules::pick_global( $candidates, 'sr', 'sr' ) );
	}

	public function test_global_sidebar_falls_back_to_default_language_then_to_all_languages(): void {
		$default_and_all = array(
			array(
				'id'       => 7,
				'language' => '',
			),
			array(
				'id'       => 5,
				'language' => 'sr',
			),
		);

		$this->assertSame( 5, LayoutRules::pick_global( $default_and_all, 'de', 'sr' ) );
		$this->assertSame( 7, LayoutRules::pick_global( array( $default_and_all[0] ), 'de', 'sr' ) );
		$this->assertSame( 0, LayoutRules::pick_global( array(), 'de', 'sr' ) );
	}

	public function test_global_sidebar_newest_wins_within_one_language(): void {
		$candidates = array(
			array(
				'id'       => 9,
				'language' => 'en',
			),
			array(
				'id'       => 4,
				'language' => 'en',
			),
		);

		$this->assertSame( 9, LayoutRules::pick_global( $candidates, 'en', 'sr' ) );
	}

	public function test_legacy_meta_on_becomes_show_and_off_becomes_inherit(): void {
		$new = LayoutRules::from_legacy(
			array(
				'bs_sidebar_left'    => 'on',
				'bs_sidebar_right'   => 'off',
				'bs_page_full_width' => 'on',
			),
			array()
		);

		$this->assertSame(
			array(
				'bs_layout_left'          => 'show',
				'bs_layout_right'         => '',
				'bs_layout_left_content'  => '',
				'bs_layout_right_content' => '',
				'bs_layout_full_width'    => '',
			),
			$new
		);
	}

	public function test_legacy_sidebar_with_its_own_block_keeps_the_page_content(): void {
		$new = LayoutRules::from_legacy(
			array(
				'bs_sidebar_left'  => 'custom',
				'bs_sidebar_right' => 'on',
			),
			array( 'right' )
		);

		$this->assertSame( 'show', $new['bs_layout_left'] );
		$this->assertSame( '', $new['bs_layout_left_content'], 'No left block in the page: the global content is used.' );
		$this->assertSame( 'show', $new['bs_layout_right'] );
		$this->assertSame( 'page', $new['bs_layout_right_content'] );
	}

	public function test_new_meta_converts_back_to_legacy(): void {
		$old = LayoutRules::to_legacy(
			array(
				'bs_layout_left'       => 'show',
				'bs_layout_right'      => 'hide',
				'bs_layout_full_width' => 'on',
			)
		);

		$this->assertSame(
			array(
				'bs_sidebar_left'    => 'on',
				'bs_sidebar_right'   => 'off',
				'bs_page_full_width' => 'on',
			),
			$old
		);
	}

	public function test_width_is_clamped(): void {
		$this->assertSame( 240, LayoutRules::clamp_width( 10 ) );
		$this->assertSame( 360, LayoutRules::clamp_width( 9000 ) );
		$this->assertSame( 300, LayoutRules::clamp_width( 300 ) );
	}
}
