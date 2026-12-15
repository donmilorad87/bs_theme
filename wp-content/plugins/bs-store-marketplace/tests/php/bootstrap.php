<?php
/**
 * PHPUnit bootstrap: BS Store's test doubles (in-memory wpdb, WordPress stubs, store autoloader), then this plugin's autoloader.
 *
 * @package BlazingSun\StoreMarketplace
 */

declare(strict_types=1);

// phpcs:disable -- test doubles.

require_once dirname( __DIR__, 3 ) . '/bs-store/tests/php/bootstrap.php';

if ( ! function_exists( 'esc_html__' ) ) {
	function esc_html__( string $text, string $domain = 'default' ): string {
		return $text;
	}
}

require_once dirname( __DIR__, 2 ) . '/autoload.php';

if ( ! function_exists( 'remove_accents' ) ) {
	function remove_accents( string $text ): string {
		return (string) iconv( 'UTF-8', 'ASCII//TRANSLIT//IGNORE', $text );
	}
}
