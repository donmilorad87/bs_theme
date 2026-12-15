<?php
/**
 * Tests for HookRegistry.
 *
 * @package BlazingSun\Tests\Foundation
 */

declare(strict_types=1);

namespace BlazingSun\Tests\Foundation\Hooks;

use BlazingSun\Hooks\HookRegistry;
use BlazingSun\Hooks\HookSubscriberInterface;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;
use stdClass;

final class HookRegistryTest extends TestCase {

	public function test_register_all_returns_zero_for_empty_subscribers(): void {
		$registry = new HookRegistry( array() );
		$this->assertSame( 0, $registry->register_all() );
	}

	public function test_register_all_skips_non_subscriber_entries(): void {
		$registry = new HookRegistry( array( new stdClass() ) );
		$this->assertSame( 0, $registry->register_all() );
	}

	public function test_register_all_counts_simple_string_form(): void {
		$subscriber = new class() implements HookSubscriberInterface {
			public function get_subscribed_hooks(): array {
				return array( 'wp_head' => 'render' );
			}
			public function render(): void {}
		};

		$registry = new HookRegistry( array( $subscriber ) );
		$this->assertSame( 1, $registry->register_all() );
	}

	public function test_register_all_counts_tuple_form(): void {
		$subscriber = new class() implements HookSubscriberInterface {
			public function get_subscribed_hooks(): array {
				return array( 'init' => array( 'boot', 5, 1 ) );
			}
			public function boot(): void {}
		};

		$registry = new HookRegistry( array( $subscriber ) );
		$this->assertSame( 1, $registry->register_all() );
	}

	public function test_register_all_counts_list_of_tuples(): void {
		$subscriber = new class() implements HookSubscriberInterface {
			public function get_subscribed_hooks(): array {
				return array(
					'init' => array(
						array( 'one' ),
						array( 'two', 20, 2 ),
					),
				);
			}
			public function one(): void {}
			public function two(): void {}
		};

		$registry = new HookRegistry( array( $subscriber ) );
		$this->assertSame( 2, $registry->register_all() );
	}

	public function test_register_all_aggregates_across_subscribers(): void {
		$a = new class() implements HookSubscriberInterface {
			public function get_subscribed_hooks(): array {
				return array( 'wp_head' => 'a' );
			}
			public function a(): void {}
		};
		$b = new class() implements HookSubscriberInterface {
			public function get_subscribed_hooks(): array {
				return array(
					'init'    => 'b',
					'wp_foot' => 'b',
				);
			}
			public function b(): void {}
		};

		$registry = new HookRegistry( array( $a, $b ) );
		$this->assertSame( 3, $registry->register_all() );
	}

	public function test_register_all_throws_on_empty_hook_name(): void {
		$subscriber = new class() implements HookSubscriberInterface {
			public function get_subscribed_hooks(): array {
				return array( '' => 'render' );
			}
			public function render(): void {}
		};

		$this->expectException( InvalidArgumentException::class );
		( new HookRegistry( array( $subscriber ) ) )->register_all();
	}

	public function test_register_all_works_with_generator_iterable(): void {
		$subscriber = new class() implements HookSubscriberInterface {
			public function get_subscribed_hooks(): array {
				return array( 'init' => 'go' );
			}
			public function go(): void {}
		};

		$gen = static function () use ( $subscriber ) {
			yield $subscriber;
			yield $subscriber;
		};

		$registry = new HookRegistry( $gen() );
		$this->assertSame( 2, $registry->register_all() );
	}
}
