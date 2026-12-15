<?php
/**
 * Tests for the procedural container access shims.
 *
 * Covers `bs_container()` and `bs_boot_hook_subscribers()` defined in
 * `includes/Container/container-functions.php`.
 *
 * @package BlazingSun\Tests\Foundation
 */

declare(strict_types=1);

namespace BlazingSun\Tests\Foundation\Container;

use BlazingSun\Container\ContainerFactory;
use DI\Container;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../../../includes/Container/container-functions.php';

final class ContainerFunctionsTest extends TestCase {

	protected function setUp(): void {
		parent::setUp();
		ContainerFactory::reset();
	}

	protected function tearDown(): void {
		ContainerFactory::reset();
		parent::tearDown();
	}

	public function test_bs_container_returns_container_instance(): void {
		$this->assertInstanceOf( Container::class, bs_container() );
	}

	public function test_bs_container_is_idempotent(): void {
		$this->assertSame( bs_container(), bs_container() );
	}

	public function test_bs_boot_hook_subscribers_returns_registered_binding_count(): void {
		/* 15 prior subscribers (55) + LanguageRoutingSubscriber (15) +
			PostCustomAssetsSubscriber (3) +
			InactiveAccountSubscriber (1) + CdnSubscriber (5) + StaticCacheSubscriber (11) + GdprSubscriber (9) + EmailTemplateSubscriber (13); 120 hook bindings in total (StaticCacheSubscriber now 12; AssetEnqueueSubscriber +3 and BlockSubscriber +1 for the block templates; SearchSubscriber +3; ProfileSubscriber 3; SidebarSubscriber 8). */
		$this->assertSame( 138, bs_boot_hook_subscribers() );
	}
}
