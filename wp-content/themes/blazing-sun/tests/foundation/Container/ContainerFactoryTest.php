<?php
/**
 * Tests for ContainerFactory.
 *
 * @package BlazingSun\Tests\Foundation
 */

declare(strict_types=1);

namespace BlazingSun\Tests\Foundation\Container;

use BlazingSun\Container\ContainerFactory;
use BlazingSun\Contracts\Filesystem\Filesystem;
use BlazingSun\Contracts\Http\HttpClient;
use BlazingSun\Contracts\Logger\Logger;
use BlazingSun\Contracts\Repository\OptionRepository;
use BlazingSun\Contracts\Repository\PostRepository;
use BlazingSun\Contracts\Repository\UserMetaRepository;
use BlazingSun\Hooks\HookRegistry;
use BlazingSun\Infrastructure\Filesystem\WordPressFilesystem;
use BlazingSun\Infrastructure\Http\WpHttpClient;
use BlazingSun\Infrastructure\Logger\WpDebugLogger;
use BlazingSun\Infrastructure\Repository\WpOptionRepository;
use BlazingSun\Infrastructure\Repository\WpPostRepository;
use BlazingSun\Infrastructure\Repository\WpUserMetaRepository;
use DI\Container;
use PHPUnit\Framework\TestCase;

final class ContainerFactoryTest extends TestCase {

	protected function setUp(): void {
		parent::setUp();
		ContainerFactory::reset();
	}

	protected function tearDown(): void {
		ContainerFactory::reset();
		parent::tearDown();
	}

	public function test_build_returns_container_instance(): void {
		$container = ContainerFactory::build();
		$this->assertInstanceOf( Container::class, $container );
	}

	public function test_build_is_idempotent(): void {
		$first  = ContainerFactory::build();
		$second = ContainerFactory::build();
		$this->assertSame( $first, $second );
	}

	public function test_reset_clears_singleton(): void {
		$first = ContainerFactory::build();
		ContainerFactory::reset();
		$second = ContainerFactory::build();
		$this->assertNotSame( $first, $second );
	}

	/**
	 * @dataProvider interface_to_implementation_provider
	 */
	public function test_interface_resolves_to_default_implementation( string $contract, string $implementation ): void {
		$service = ContainerFactory::build()->get( $contract );
		$this->assertInstanceOf( $implementation, $service );
	}

	/** @return array<string, array{0:string,1:string}> */
	public static function interface_to_implementation_provider(): array {
		return array(
			'logger'     => array( Logger::class, WpDebugLogger::class ),
			'filesystem' => array( Filesystem::class, WordPressFilesystem::class ),
			'http'       => array( HttpClient::class, WpHttpClient::class ),
			'options'    => array( OptionRepository::class, WpOptionRepository::class ),
			'posts'      => array( PostRepository::class, WpPostRepository::class ),
			'usermeta'   => array( UserMetaRepository::class, WpUserMetaRepository::class ),
		);
	}

	public function test_hook_registry_resolves_and_registers_expected_hook_count(): void {
		$registry = ContainerFactory::build()->get( HookRegistry::class );
		$this->assertInstanceOf( HookRegistry::class, $registry );
		/* 15 prior subscribers (55) + LanguageRoutingSubscriber (15) +
			PostCustomAssetsSubscriber (3) +
			InactiveAccountSubscriber (1) + CdnSubscriber (5) + StaticCacheSubscriber (11) + GdprSubscriber (9) + EmailTemplateSubscriber (13); 120 hook bindings in total (StaticCacheSubscriber now 12; AssetEnqueueSubscriber +3 and BlockSubscriber +1 for the block templates; SearchSubscriber +3; ProfileSubscriber 3; SidebarSubscriber 8). */
		$this->assertSame( 138, $registry->register_all() );
	}

	public function test_hook_subscribers_alias_is_iterable(): void {
		$subscribers = ContainerFactory::build()->get( 'hook.subscribers' );
		$this->assertIsArray( $subscribers );
		$this->assertNotEmpty( $subscribers );
	}
}
