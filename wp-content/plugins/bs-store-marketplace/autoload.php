<?php
/**
 * PSR-4 autoloader: BlazingSun\StoreMarketplace\ maps to src/.
 *
 * @package BlazingSun\StoreMarketplace
 */

declare(strict_types=1);

spl_autoload_register(
	static function ( string $class_name ): void {
		$prefix = 'BlazingSun\\StoreMarketplace\\';
		if ( ! str_starts_with( $class_name, $prefix ) ) {
			return;
		}
		$file = __DIR__ . '/src/' . str_replace( '\\', '/', substr( $class_name, strlen( $prefix ) ) ) . '.php';
		if ( is_readable( $file ) ) {
			require_once $file;
		}
	}
);
