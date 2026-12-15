<?php
/**
 * PHPUnit bootstrap: autoloader plus stand-ins for the WordPress pieces the unit-tested classes touch.
 *
 * @package BlazingSun\AbcxTest
 */

declare(strict_types=1);

if ( ! class_exists( 'wpdb' ) ) {
	// phpcs:ignore PEAR.NamingConventions.ValidClassName, Generic.Classes.OpeningBraceSameLine, WordPress.NamingConventions.PrefixAllGlobals -- stand-in for the WordPress class.
	class wpdb {
		public string $prefix = 'wp_';

		public function get_charset_collate(): string {
			return 'DEFAULT CHARSET=utf8mb4';
		}
	}
}

require_once __DIR__ . '/wp-functions.php';
require_once dirname( __DIR__, 2 ) . '/autoload.php';
