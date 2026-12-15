<?php
/**
 * Tests for WpUserMetaRepository.
 *
 * @package BlazingSun\Tests\Foundation
 */

declare(strict_types=1);

namespace BlazingSun\Tests\Foundation\Repository;

use BlazingSun\Contracts\Repository\UserMetaRepository;
use BlazingSun\Infrastructure\Repository\WpUserMetaRepository;
use PHPUnit\Framework\TestCase;

final class WpUserMetaRepositoryTest extends TestCase {

	private WpUserMetaRepository $repo;

	protected function setUp(): void {
		parent::setUp();
		$GLOBALS['bs_test_user_meta'] = array();
		$this->repo                   = new WpUserMetaRepository();
	}

	public function test_implements_contract(): void {
		$this->assertInstanceOf( UserMetaRepository::class, $this->repo );
	}

	public function test_set_then_get_single_returns_scalar(): void {
		$this->repo->set( 7, 'role', 'editor' );
		$this->assertSame( 'editor', $this->repo->get( 7, 'role' ) );
	}

	public function test_get_single_returns_empty_string_when_missing(): void {
		$this->assertSame( '', $this->repo->get( 99, 'absent' ) );
	}

	public function test_get_non_single_returns_wrapped_array(): void {
		$this->repo->set( 1, 'k', 'v' );
		$this->assertSame( array( 'v' ), $this->repo->get( 1, 'k', false ) );
	}

	public function test_get_non_single_returns_empty_array_when_missing(): void {
		$this->assertSame( array(), $this->repo->get( 1, 'absent', false ) );
	}

	public function test_set_returns_true(): void {
		$this->assertTrue( $this->repo->set( 1, 'k', 'v' ) );
	}

	public function test_delete_removes_key(): void {
		$this->repo->set( 1, 'k', 'v' );
		$this->assertTrue( $this->repo->delete( 1, 'k' ) );
		$this->assertSame( '', $this->repo->get( 1, 'k' ) );
	}

	public function test_delete_missing_returns_false(): void {
		$this->assertFalse( $this->repo->delete( 1, 'absent' ) );
	}
}
