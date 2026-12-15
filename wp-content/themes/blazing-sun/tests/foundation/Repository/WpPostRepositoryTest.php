<?php
/**
 * Tests for WpPostRepository.
 *
 * Covers `find()` and the post-meta operations. `find_by()` / `find_ids_by()`
 * depend on `WP_Query`, which has no stub — those are exercised through
 * integration tests in higher layers.
 *
 * @package BlazingSun\Tests\Foundation
 */

declare(strict_types=1);

namespace BlazingSun\Tests\Foundation\Repository;

use BlazingSun\Contracts\Repository\PostRepository;
use BlazingSun\Infrastructure\Repository\WpPostRepository;
use PHPUnit\Framework\TestCase;
use WP_Post;

final class WpPostRepositoryTest extends TestCase {

	private WpPostRepository $repo;

	protected function setUp(): void {
		parent::setUp();
		$GLOBALS['bs_test_posts']     = array();
		$GLOBALS['bs_test_post_meta'] = array();
		$this->repo                   = new WpPostRepository();
	}

	public function test_implements_contract(): void {
		$this->assertInstanceOf( PostRepository::class, $this->repo );
	}

	public function test_find_returns_post_when_exists(): void {
		$post                        = new WP_Post(
			array(
				'ID'         => 5,
				'post_title' => 'Hello',
			)
		);
		$GLOBALS['bs_test_posts'][5] = $post;

		$found = $this->repo->find( 5 );
		$this->assertInstanceOf( WP_Post::class, $found );
		$this->assertSame( 5, $found->ID );
	}

	public function test_find_returns_null_when_missing(): void {
		$this->assertNull( $this->repo->find( 999 ) );
	}

	public function test_find_returns_null_for_zero(): void {
		$this->assertNull( $this->repo->find( 0 ) );
	}

	public function test_find_returns_null_for_negative(): void {
		$this->assertNull( $this->repo->find( -1 ) );
	}

	public function test_meta_set_and_get_single(): void {
		$this->repo->update_meta( 1, 'k', 'v' );
		$this->assertSame( 'v', $this->repo->get_meta( 1, 'k' ) );
	}

	public function test_meta_get_single_returns_empty_string_when_missing(): void {
		$this->assertSame( '', $this->repo->get_meta( 1, 'absent' ) );
	}

	public function test_meta_get_non_single_returns_array(): void {
		$this->repo->update_meta( 1, 'k', 'v' );
		$this->assertSame( array( 'v' ), $this->repo->get_meta( 1, 'k', false ) );
	}

	public function test_meta_delete_removes_value(): void {
		$this->repo->update_meta( 1, 'k', 'v' );
		$this->assertTrue( $this->repo->delete_meta( 1, 'k' ) );
		$this->assertSame( '', $this->repo->get_meta( 1, 'k' ) );
	}

	public function test_meta_delete_missing_returns_false(): void {
		$this->assertFalse( $this->repo->delete_meta( 1, 'absent' ) );
	}
}
