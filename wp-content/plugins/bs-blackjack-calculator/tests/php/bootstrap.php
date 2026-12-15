<?php
/**
 * PHPUnit bootstrap: the service only needs the autoloader and a pass-through __().
 *
 * @package BlazingSun\BlackjackCalculator
 */

declare(strict_types=1);

if ( ! function_exists( '__' ) ) {
	function __( string $text, string $domain = 'default' ): string { // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals, Generic.CodeAnalysis.UnusedFunctionParameter -- WordPress stub for offline tests.
		return $text;
	}
}

require_once dirname( __DIR__, 2 ) . '/autoload.php';
