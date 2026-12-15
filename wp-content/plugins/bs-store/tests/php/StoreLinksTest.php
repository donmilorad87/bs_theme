<?php
/**
 * Tests of the pure parts of Service\StoreLinks.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Tests;

use BlazingSun\Store\Service\StoreLinks;
use PHPUnit\Framework\TestCase;

final class StoreLinksTest extends TestCase {

	public function test_path_adds_a_trailing_slash_to_pages(): void {
		$this->assertSame( 'https://x.test/shop/boots/', StoreLinks::url( 'https://x.test/shop/', '{rewrite}', array( 'rewrite' => 'boots' ) ) );
	}

	public function test_path_keeps_file_like_urls(): void {
		$this->assertSame(
			'https://x.test/shop/p/12-shirt.html',
			StoreLinks::url(
				'https://x.test/shop/',
				'p/{id}-{rewrite}.html',
				array(
					'id'      => 12,
					'rewrite' => 'shirt',
				)
			)
		);
	}

	public function test_empty_keyword_drops_its_prefix(): void {
		$this->assertSame(
			'https://x.test/shop/red-boot/',
			StoreLinks::url(
				'https://x.test/shop/',
				'{categories:/}{rewrite}',
				array(
					'categories' => '',
					'rewrite'    => 'red-boot',
				)
			)
		);
		$this->assertSame(
			'https://x.test/shop/shoes/boots/red-boot/',
			StoreLinks::url(
				'https://x.test/shop/',
				'{categories:/}{rewrite}',
				array(
					'categories' => 'shoes/boots',
					'rewrite'    => 'red-boot',
				)
			)
		);
	}

	public function test_categories_path_skips_root_and_home(): void {
		$chain = array(
			array(
				'level_depth'  => 0,
				'link_rewrite' => 'root',
			),
			array(
				'level_depth'  => 1,
				'link_rewrite' => 'home',
			),
			array(
				'level_depth'  => 2,
				'link_rewrite' => 'shoes',
			),
			array(
				'level_depth'  => 3,
				'link_rewrite' => 'boots',
			),
		);
		$this->assertSame( 'shoes/boots', StoreLinks::categories_path( $chain ) );
		$this->assertSame( '', StoreLinks::categories_path( array_slice( $chain, 0, 2 ) ) );
	}

	public function test_slug_of_a_name(): void {
		$this->assertSame( 'acme-tools', StoreLinks::slug( 'Acme Tools' ) );
	}

	public function test_alternates_swap_the_language_root(): void {
		$roots = array(
			'sr' => 'https://x.test/',
			'en' => 'https://x.test/en/',
		);
		$this->assertSame(
			array(
				'sr' => 'https://x.test/shop/boots/?pg=2',
				'en' => 'https://x.test/en/shop/boots/?pg=2',
			),
			StoreLinks::alternates( 'https://x.test/en/shop/boots/?pg=2', 'https://x.test/en/', $roots )
		);
		$this->assertSame( 'https://x.test/en/shop/', StoreLinks::alternates( 'https://x.test/shop/', 'https://x.test/', $roots )['en'] );
	}

	public function test_alternates_of_a_foreign_url_are_empty(): void {
		$this->assertSame( array(), StoreLinks::alternates( 'https://other.test/shop/', 'https://x.test/', array( 'en' => 'https://x.test/en/' ) ) );
	}

	public function test_a_form_answer_goes_to_the_language_the_form_was_sent_from(): void {
		$roots = array(
			'sr' => 'https://x.test/',
			'en' => 'https://x.test/en/',
		);

		$this->assertSame( 'https://x.test/en/profile/addresses/?n=1', StoreLinks::in_language_of( 'https://x.test/profile/addresses/?n=1', 'https://x.test/en/profile/addresses/new/', $roots ) );
		$this->assertSame( 'https://x.test/profile/', StoreLinks::in_language_of( 'https://x.test/en/profile/', 'https://x.test/profile/identity/', $roots ) );
		$this->assertSame( 'https://x.test/en/shop/', StoreLinks::in_language_of( 'https://x.test/en/shop/', 'https://x.test/en/shop/cart/', $roots ) );
	}

	public function test_without_a_usable_referer_the_address_stays(): void {
		$roots = array(
			'sr' => 'https://x.test/',
			'en' => 'https://x.test/en/',
		);

		$this->assertSame( 'https://x.test/profile/', StoreLinks::in_language_of( 'https://x.test/profile/', '', $roots ) );
		$this->assertSame( 'https://x.test/profile/', StoreLinks::in_language_of( 'https://x.test/profile/', 'https://evil.test/en/', $roots ) );
		$this->assertSame( 'https://pay.test/en/x', StoreLinks::in_language_of( 'https://pay.test/en/x', 'https://x.test/en/', $roots ), 'a gateway address is left alone' );
		$this->assertSame( 'https://x.test/profile/', StoreLinks::in_language_of( 'https://x.test/profile/', 'https://x.test/en/', array() ) );
	}
}
