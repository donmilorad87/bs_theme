<?php
/**
 * GD / WebP / AVIF capability probe.
 *
 * Diagnostic CLI script — invoke via `php check-gd.php`.
 *
 * @package BlazingSun
 */

/**
 * Print GD / WebP / AVIF availability for the current PHP runtime.
 *
 * @return void
 */
function blazing_sun_check_gd_capabilities() {
	$info = function_exists( 'gd_info' ) ? gd_info() : array();

	echo 'GD: ' . ( extension_loaded( 'gd' ) ? 'yes' : 'no' ) . PHP_EOL;
	echo 'WebP: ' . ( ! empty( $info['WebP Support'] ) ? 'yes' : 'no' ) . PHP_EOL;
	echo 'AVIF: ' . ( ! empty( $info['AVIF Support'] ) ? 'yes' : 'no' ) . PHP_EOL;
	echo 'imageavif: ' . ( function_exists( 'imageavif' ) ? 'yes' : 'no' ) . PHP_EOL;
	echo 'imagewebp: ' . ( function_exists( 'imagewebp' ) ? 'yes' : 'no' ) . PHP_EOL;
}

blazing_sun_check_gd_capabilities();
