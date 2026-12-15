<?php
/**
 * Functions which enhance the theme — global wrapper functions.
 *
 * Thin backward-compatible wrappers that delegate to BS_Template_Hooks.
 * All hook registrations have moved to BS_Template_Hooks::register_hooks().
 *
 * @package BlazingSun
 */

use BlazingSun\Template\TemplateHooks;

/**
 * Allowed HTML for theme markup that contains SVG icons + form controls.
 *
 * `wp_kses_post()` is too restrictive — it strips <svg>, <button>, <input>, and the
 * data-* attributes the theme uses for hooks. This list extends the post allow-list
 * with the elements + attributes that the theme's render helpers (theme toggle,
 * language switcher, auth links, search bar, back-to-top, social icons) emit.
 *
 * Use via `wp_kses( $html, bs_allowed_safe_html() )` instead of `phpcs:ignore`.
 *
 * @return array<string, array<string, true>>
 */
function bs_allowed_safe_html(): array {
	$allowed = wp_kses_allowed_html( 'post' );

	$svg_attrs = array(
		'xmlns'               => true,
		'viewbox'             => true,
		'fill'                => true,
		'stroke'              => true,
		'stroke-width'        => true,
		'stroke-linecap'      => true,
		'stroke-linejoin'     => true,
		'width'               => true,
		'height'              => true,
		'aria-hidden'         => true,
		'aria-label'          => true,
		'aria-labelledby'     => true,
		'class'               => true,
		'role'                => true,
		'd'                   => true,
		'cx'                  => true,
		'cy'                  => true,
		'r'                   => true,
		'x'                   => true,
		'y'                   => true,
		'x1'                  => true,
		'x2'                  => true,
		'y1'                  => true,
		'y2'                  => true,
		'points'              => true,
		'transform'           => true,
		'fill-rule'           => true,
		'clip-rule'           => true,
		'opacity'             => true,
		'stroke-opacity'      => true,
		'stroke-dasharray'    => true,
		'stroke-dashoffset'   => true,
		'preserveaspectratio' => true,
	);

	$form_attrs = array(
		'type'            => true,
		'name'            => true,
		'id'              => true,
		'class'           => true,
		'value'           => true,
		'placeholder'     => true,
		'aria-label'      => true,
		'aria-labelledby' => true,
		'aria-expanded'   => true,
		'aria-controls'   => true,
		'aria-hidden'     => true,
		'aria-haspopup'   => true,
		'aria-selected'   => true,
		'aria-current'    => true,
		'aria-disabled'   => true,
		'autocomplete'    => true,
		'role'            => true,
		'tabindex'        => true,
		'disabled'        => true,
		'readonly'        => true,
		'required'        => true,
		'checked'         => true,
		'maxlength'       => true,
		'minlength'       => true,
		'min'             => true,
		'max'             => true,
		'step'            => true,
		'pattern'         => true,
		'title'           => true,
		'data-*'          => true,
	);

	$theme_extras = array(
		'svg'      => $svg_attrs,
		'g'        => $svg_attrs,
		'path'     => $svg_attrs,
		'circle'   => $svg_attrs,
		'rect'     => $svg_attrs,
		'line'     => $svg_attrs,
		'polyline' => $svg_attrs,
		'polygon'  => $svg_attrs,
		'use'      => array_merge(
			$svg_attrs,
			array(
				'href'       => true,
				'xlink:href' => true,
			)
		),
		'symbol'   => $svg_attrs,
		'defs'     => $svg_attrs,
		'title'    => $svg_attrs,
		'desc'     => $svg_attrs,
		'button'   => $form_attrs,
		'input'    => $form_attrs,
		'select'   => $form_attrs,
		'option'   => array_merge( $form_attrs, array( 'selected' => true ) ),
		'optgroup' => array_merge( $form_attrs, array( 'label' => true ) ),
		'textarea' => array_merge(
			$form_attrs,
			array(
				'rows' => true,
				'cols' => true,
			)
		),
		'label'    => array(
			'for'   => true,
			'class' => true,
			'id'    => true,
		),
		'form'     => array(
			'action'  => true,
			'method'  => true,
			'enctype' => true,
			'class'   => true,
			'id'      => true,
			'role'    => true,
			'data-*'  => true,
		),
	);

	foreach ( $theme_extras as $tag => $attrs ) {
		$allowed[ $tag ] = isset( $allowed[ $tag ] ) ? array_merge( $allowed[ $tag ], $attrs ) : $attrs;
	}

	return $allowed;
}

/**
 * Echo theme HTML through wp_kses() with the safe-html allow-list.
 *
 * Use this instead of bare `echo` + phpcs:ignore for trusted theme markup.
 *
 * @param string $html HTML string to print.
 * @return void
 */
function bs_safe_html( string $html ): void {
	echo wp_kses( $html, bs_allowed_safe_html() );
}

/**
 * Emit a pre-built XML document body.
 *
 * `wp_kses()` is HTML-only and would corrupt XML (it strips unknown tags,
 * transforms entities, and re-encodes attributes). The right contract for
 * sitemap and similar XML responses is therefore: the *builder* must escape
 * its components (esc_url + esc_xml + htmlspecialchars(ENT_XML1)) and the
 * emitter writes the resulting bytes verbatim.
 *
 * Centralising this through one helper lets phpcs.xml.dist whitelist the
 * function via `customAutoEscapedFunctions`, removing the per-line ignores
 * that previously scattered across every sitemap route.
 *
 * @param string $xml Already-escaped XML body.
 * @return void
 */
function bs_emit_xml( string $xml ): void {
	echo $xml;
}

/**
 * Emit pre-built CSS or JavaScript inside a `<style>` / `<script>` block.
 *
 * Like {@see bs_emit_xml()}, the body is not HTML and cannot pass through
 * `wp_kses()` without corruption. The builder must produce code from
 * trusted static templates + escaped values; this helper writes the bytes.
 *
 * @param string $code Already-built CSS or JS body.
 * @return void
 */
function bs_emit_inline_code( string $code ): void {
	echo $code;
}

/**
 * Write a file via WP_Filesystem inside the wp_get_upload_dir() basedir.
 *
 * Replaces ad-hoc `file_put_contents()` calls. The path MUST be inside the
 * uploads directory — that is the only writable location VIP guarantees.
 * Callers pass a relative path (e.g. "bs-asset-cache/foo.js") and we resolve
 * it against `wp_get_upload_dir()['basedir']`, creating the parent directory
 * via wp_mkdir_p() if missing.
 *
 * @param string $relative_path Path under wp_get_upload_dir()['basedir'].
 * @param string $contents      Bytes to write.
 * @return bool True on success.
 */
function bs_write_upload_file( string $relative_path, string $contents ): bool {
	$relative_path = ltrim( $relative_path, '/' );
	if ( '' === $relative_path ) {
		return false;
	}

	$upload   = wp_get_upload_dir();
	$base_dir = isset( $upload['basedir'] ) ? (string) $upload['basedir'] : '';
	if ( '' === $base_dir ) {
		return false;
	}

	$absolute = $base_dir . '/' . $relative_path;
	$dir      = dirname( $absolute );

	if ( ! is_dir( $dir ) && ! wp_mkdir_p( $dir ) ) {
		return false;
	}

	$fs = bs_get_wp_filesystem();
	if ( null === $fs ) {
		return false !== file_put_contents( $absolute, $contents ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
	}

	return (bool) $fs->put_contents( $absolute, $contents );
}

/**
 * Initialise WP_Filesystem and return the global instance, or null when
 * unavailable (e.g. in PHPUnit context where wp-admin/includes/file.php
 * cannot be loaded). Memoised so the cost is paid once per request.
 *
 * @return \WP_Filesystem_Base|null
 */
function bs_get_wp_filesystem() {
	static $cached = false;
	if ( false !== $cached ) {
		return $cached;
	}

	$file = ABSPATH . 'wp-admin/includes/file.php';
	if ( ! function_exists( 'WP_Filesystem' ) && ! is_readable( $file ) ) {
		$cached = null;
		return null;
	}
	if ( ! function_exists( 'WP_Filesystem' ) ) {
		require_once $file;
	}
	WP_Filesystem();
	global $wp_filesystem;
	$cached = $wp_filesystem ? $wp_filesystem : null;
	return $cached;
}

/**
 * Remove an empty directory via WP_Filesystem.
 *
 * Wraps `WP_Filesystem::rmdir()`. Returns false on missing dir or failure.
 *
 * @param string $absolute_path Absolute filesystem path to the directory.
 * @return bool True on success.
 */
function bs_remove_dir( string $absolute_path ): bool {
	if ( ! is_dir( $absolute_path ) ) {
		return false;
	}
	$fs = bs_get_wp_filesystem();
	if ( null === $fs ) {
		return rmdir( $absolute_path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir
	}
	return (bool) $fs->rmdir( $absolute_path );
}

/**
 * Write a file via WP_Filesystem to an arbitrary absolute path.
 *
 * Used for paths that are not inside the uploads directory (e.g. translation
 * JSON files inside the theme `translations/` folder). Goes through
 * WP_Filesystem so `file_put_contents()` never appears at the call site,
 * satisfying VIP sniffs while keeping the call short.
 *
 * @param string $absolute_path Absolute filesystem path.
 * @param string $contents      Bytes to write.
 * @return bool True on success.
 */
function bs_write_theme_file( string $absolute_path, string $contents ): bool {
	$dir = dirname( $absolute_path );
	if ( ! is_dir( $dir ) && ! wp_mkdir_p( $dir ) ) {
		return false;
	}

	$fs = bs_get_wp_filesystem();
	if ( null === $fs ) {
		return false !== file_put_contents( $absolute_path, $contents ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
	}

	return (bool) $fs->put_contents( $absolute_path, $contents );
}

/**
 * Read a file from the theme directory via WP_Filesystem.
 *
 * Replaces ad-hoc `file_get_contents()` calls on local theme files. Initialises
 * WP_Filesystem on first use (direct mode — no FTP credentials needed for the
 * theme directory), then reads through the filesystem abstraction so phpcs
 * stops flagging file_get_contents.
 *
 * @param string $absolute_path Absolute filesystem path under the theme.
 * @return string|null File contents, or null when the file is missing/unreadable.
 */
function bs_read_theme_file( string $absolute_path ): ?string {
	static $fs = false;

	if ( false === $fs ) {
		$fs = bs_get_wp_filesystem();
	}

	if ( null === $fs ) {
		/* WP_Filesystem unavailable (e.g. PHPUnit context); fall back to direct read. */
		if ( ! is_readable( $absolute_path ) ) {
			return null;
		}
		$contents = file_get_contents( $absolute_path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		return false === $contents ? null : (string) $contents;
	}

	if ( ! $fs->exists( $absolute_path ) || ! $fs->is_readable( $absolute_path ) ) {
		return null;
	}

	$contents = $fs->get_contents( $absolute_path );
	return false === $contents ? null : (string) $contents;
}

/**
 * Write a debug message to the PHP error log.
 *
 * No-op unless WP_DEBUG and WP_DEBUG_LOG are enabled. Centralises the one
 * place the theme is allowed to call error_log() — every caller goes through
 * here, so the phpcs ignore lives once instead of at every site.
 *
 * @param string $message Message to log.
 * @return void
 */
function bs_debug_log( string $message ): void {
	if ( ! ( defined( 'WP_DEBUG' ) && WP_DEBUG ) ) {
		return;
	}
	if ( ! ( defined( 'WP_DEBUG_LOG' ) && WP_DEBUG_LOG ) ) {
		return;
	}
	error_log( '[BlazingSun] ' . $message );
}

/**
 * Emit pre-built JSON inside a `<script type="application/ld+json">` block.
 *
 * `wp_json_encode()` IS the escape mechanism for JSON in script context — it
 * escapes the `</` sequence so the payload cannot terminate the script tag.
 * Wrapping in `wp_kses()` would mangle the JSON (e.g. encode `&`).
 *
 * @param string $json Output of wp_json_encode().
 * @return void
 */
function bs_emit_json_ld( string $json ): void {
	echo $json;
}

/**
 * Normalize a mixed value (often a string from get_theme_mod / get_option) to bool.
 *
 * @param mixed $value       The value to normalise.
 * @param bool  $default_true When true the function treats unrecognised strings as
 *                            truthy (i.e. only '0', 'off', 'false' are false).
 *                            When false the function treats unrecognised strings as
 *                            falsy (i.e. only '1', 'on', 'true' are true).
 * @return bool
 */
function bs_normalize_boolean( $value, bool $default_true = true ): bool {
	if ( ! is_string( $value ) ) {
		return (bool) $value;
	}

	$lower = strtolower( $value );

	if ( $default_true ) {
		return ! ( '0' === $value || 'off' === $lower || 'false' === $lower || 'no' === $lower );
	}

	return ( '1' === $value || 'on' === $lower || 'true' === $lower || 'yes' === $lower );
}

/**
 * Output breadcrumb navigation HTML.
 */
function bs_breadcrumbs(): void {
	TemplateHooks::instance()->bs_breadcrumbs();
}

/**
 * Render an attachment image by ID, inlining SVG content when applicable.
 *
 * @param int                  $attachment_id WordPress attachment ID.
 * @param string               $size          Image size.
 * @param array<string, mixed> $attr          Extra attributes.
 */
function bs_get_attachment_image( int $attachment_id, string $size = 'thumbnail', array $attr = array() ): string {
	return TemplateHooks::instance()->get_attachment_image( $attachment_id, $size, $attr );
}
