<?php
/**
 * ContainerFactory — single point of construction for the PHP-DI container.
 *
 * @package BlazingSun\Container
 */

declare(strict_types=1);

namespace BlazingSun\Container;

use DI\Container;
use DI\ContainerBuilder;

final class ContainerFactory {

	private static ?Container $instance = null;

	/**
	 * Build (or return cached) container.
	 *
	 * Definitions live in `Definitions/` — one file per bounded context.
	 * Autowiring is enabled for every concrete class; explicit definitions
	 * map interfaces to implementations and register the HookRegistry's
	 * subscriber list.
	 */
	public static function build(): Container {
		if ( null !== self::$instance ) {
			return self::$instance;
		}

		$builder = new ContainerBuilder();
		$builder->useAutowiring( true );
		$builder->useAttributes( false );

		$builder->addDefinitions( __DIR__ . '/Definitions/core.php' );
		$builder->addDefinitions( __DIR__ . '/Definitions/infrastructure.php' );
		$builder->addDefinitions( __DIR__ . '/Definitions/css.php' );
		$builder->addDefinitions( __DIR__ . '/Definitions/customizer.php' );
		$builder->addDefinitions( __DIR__ . '/Definitions/hooks.php' );

		self::$instance = $builder->build();
		return self::$instance;
	}

	/**
	 * Reset for tests. Production code should never call this.
	 */
	public static function reset(): void {
		self::$instance = null;
	}
}
