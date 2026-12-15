<?php
/**
 * Tests for WpOptionRepository.
 *
 * @package BlazingSun\Tests\Foundation
 */

declare(strict_types=1);

namespace BlazingSun\Tests\Foundation\Repository;

use BlazingSun\Contracts\Repository\OptionRepository;
use BlazingSun\Infrastructure\Repository\WpOptionRepository;
use PHPUnit\Framework\TestCase;

final class WpOptionRepositoryTest extends TestCase {

	private WpOptionRepository $repo;

	protected function setUp(): void {
		parent::setUp();
		$GLOBALS['bs_test_options'] = array();
		$this->repo                 = new WpOptionRepository();
	}

	public function test_implements_contract(): void {
		$this->assertInstanceOf( OptionRepository::class, $this->repo );
	}

	public function test_get_returns_default_when_missing(): void {
		$this->assertNull( $this->repo->get( 'absent' ) );
		$this->assertSame( 'fallback', $this->repo->get( 'absent', 'fallback' ) );
	}

	public function test_set_then_get_roundtrip(): void {
		$this->repo->set( 'foo', 'bar' );
		$this->assertSame( 'bar', $this->repo->get( 'foo' ) );
	}

	public function test_set_returns_true(): void {
		$this->assertTrue( $this->repo->set( 'foo', 1 ) );
	}

	public function test_set_overrides_existing_value(): void {
		$this->repo->set( 'k', 'v1' );
		$this->repo->set( 'k', 'v2' );
		$this->assertSame( 'v2', $this->repo->get( 'k' ) );
	}

	public function test_delete_removes_value(): void {
		$this->repo->set( 'k', 'v' );
		$this->assertTrue( $this->repo->delete( 'k' ) );
		$this->assertNull( $this->repo->get( 'k' ) );
	}

	public function test_delete_missing_returns_false(): void {
		$this->assertFalse( $this->repo->delete( 'never-set' ) );
	}

	public function test_exists_true_when_set(): void {
		$this->repo->set( 'k', 'v' );
		$this->assertTrue( $this->repo->exists( 'k' ) );
	}

	public function test_exists_false_when_missing(): void {
		$this->assertFalse( $this->repo->exists( 'missing' ) );
	}

	public function test_exists_true_for_falsy_stored_value(): void {
		$this->repo->set( 'flag', false );
		$this->assertTrue( $this->repo->exists( 'flag' ) );

		$this->repo->set( 'zero', 0 );
		$this->assertTrue( $this->repo->exists( 'zero' ) );

		$this->repo->set( 'empty', '' );
		$this->assertTrue( $this->repo->exists( 'empty' ) );
	}
}
