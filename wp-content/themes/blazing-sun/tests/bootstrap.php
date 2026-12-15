<?php
/**
 * PHPUnit bootstrap for the Blazing Sun theme test suite.
 *
 * Loads the Composer autoloader (production + dev classes) and the
 * WordPress function/constant stubs so every test has access to WP
 * APIs without a running WordPress instance. Auth/Seo test cases
 * historically required the stubs themselves; loading them here means
 * Multilang tests (and any future suites) get the same environment.
 *
 * @package BlazingSun
 */

require __DIR__ . '/../vendor/autoload.php';
require __DIR__ . '/bootstrap-wp-stubs.php';
/* Procedural theme helpers (bs_safe_html, bs_emit_xml, bs_debug_log, …)
	live outside the autoloader; load them so unit tests can call into
	classes that depend on them. */
require __DIR__ . '/../includes/Template/functions-template.php';

/* Production code sometimes `require_once ABSPATH . 'wp-admin/...'` for
	media-library helpers. Those files don't exist in the stub ABSPATH so
	the includes would fatal before we reach a stubbed function. Create
	empty files at the expected paths so the requires resolve no-ops. */
$bs_stub_root  = rtrim( ABSPATH, '/' );
$bs_stub_files = array(
	'/wp-admin/includes/image.php'   => "<?php // Stub — wp_generate_attachment_metadata is stubbed in bootstrap-wp-stubs.php.\n",
	'/wp-admin/includes/media.php'   => "<?php // Stub — media_handle_sideload is stubbed in bootstrap-wp-stubs.php.\n",
	'/wp-admin/includes/upgrade.php' => "<?php // Stub — dbDelta is stubbed in bootstrap-wp-stubs.php.\n",
	/* Production code `require_once ABSPATH . 'wp-admin/includes/file.php'`
		just to reach `WP_Filesystem()`. Declare the function here so it
		resolves after the require. The stub leaves $wp_filesystem unset
		which the theme's `bs_wp_filesystem()` handles gracefully. */
	'/wp-admin/includes/file.php'    => "<?php\nif ( ! function_exists( 'WP_Filesystem' ) ) {\n\tfunction WP_Filesystem( \$args = false, \$context = false, \$allow_relaxed_file_ownership = false ) {\n\t\treturn true;\n\t}\n}\n",
);
foreach ( $bs_stub_files as $bs_rel => $bs_content ) {
	$bs_abs = $bs_stub_root . $bs_rel;
	if ( ! file_exists( $bs_abs ) ) {
		$bs_dir = dirname( $bs_abs );
		if ( ! is_dir( $bs_dir ) ) {
			mkdir( $bs_dir, 0777, true );
		}
		file_put_contents( $bs_abs, $bs_content );
	}
}
unset( $bs_stub_root, $bs_stub_files, $bs_rel, $bs_content, $bs_abs, $bs_dir );
