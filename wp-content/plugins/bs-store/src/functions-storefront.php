<?php
/**
 * Template functions of the storefront, for the store templates and for themes.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

use BlazingSun\Store\Service\Images\StoreImages;
use BlazingSun\Store\Service\StoreLinks;

defined( 'ABSPATH' ) || exit;

/**
 * Path of a store template: the theme's copy under bs-store/<name>.php when it has one, else the plugin's.
 *
 * @param string $name Template name without .php, e.g. "product".
 */
function bs_store_template_path( string $name ): string {
	$name  = sanitize_file_name( $name );
	$theme = locate_template( 'bs-store/' . $name . '.php' );
	$path  = '' !== $theme ? $theme : dirname( __DIR__ ) . '/templates/public/' . $name . '.php';

	/**
	 * Path of a store template; store extensions (BS Booking) point their own template names at their own folder.
	 *
	 * @param string $path Absolute path.
	 * @param string $name Template name.
	 */
	return (string) apply_filters( 'bs_store_template_path', $path, $name );
}

/**
 * Prints a store template with its data (available in the template as $args).
 *
 * @param string              $name Template name.
 * @param array<string,mixed> $args Data.
 */
function bs_store_template_part( string $name, array $args = array() ): void {
	$path = bs_store_template_path( $name );
	if ( ! is_readable( $path ) ) {
		// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- a missing template must leave a trace.
		error_log( '[bs-store] Store template missing: ' . $name );
		return;
	}
	load_template( $path, false, $args );
}

/**
 * Prints the mini-cart (link to the cart with the number of items) — for a theme header. Same as [bs_store_cart].
 */
function bs_store_mini_cart(): void {
	echo do_shortcode( '[bs_store_cart]' );
}

/**
 * Image of the media library for a store template, in a store image type (Preferences → Images → Image types:
 * cart, small, medium, home, large, thickbox, category, …), with width/height, srcset, WebP/AVIF sources and lazy
 * loading; a neutral placeholder of the type's size when there is no image or its file is missing.
 *
 * @param int                  $attachment_id Media-library id, 0 for none.
 * @param string               $type          Image type (a WordPress size name also works).
 * @param string               $alt           Alternative text.
 * @param array<string,string> $attr          loading, fetchpriority, class, sizes.
 */
function bs_store_image( int $attachment_id, string $type, string $alt, array $attr = array() ): void {
	echo bs_store_image_html( $attachment_id, $type, $alt, $attr ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts in ImageMarkup.
}

/**
 * Markup of bs_store_image(), returned.
 *
 * @param int                  $attachment_id Media-library id, 0 for none.
 * @param string               $type          Image type.
 * @param string               $alt           Alternative text.
 * @param array<string,string> $attr          loading, fetchpriority, class, sizes.
 */
function bs_store_image_html( int $attachment_id, string $type, string $alt, array $attr = array() ): string {
	return StoreImages::current()->html( $attachment_id, $type, $alt, $attr );
}

/**
 * URL, width and height of an image in a store image type; null when there is none or its file is missing.
 *
 * @param int    $attachment_id Media-library id.
 * @param string $type          Image type.
 * @return array{url:string,width:int,height:int}|null
 */
function bs_store_image_src( int $attachment_id, string $type ): ?array {
	return StoreImages::current()->src( $attachment_id, $type );
}

/**
 * Whether the theme prints a breadcrumb above the page (then the store shows its trail there instead of its own).
 */
function bs_store_theme_shows_breadcrumbs(): bool {
	return function_exists( 'bs_seo_breadcrumbs' ) && function_exists( 'bs_normalize_boolean' ) && bs_normalize_boolean( get_option( 'bs_seo_global_breadcrumb_enabled', '' ) );
}

/**
 * Store URL helpers for templates, e.g. bs_store_links()->cart().
 */
function bs_store_links(): StoreLinks {
	return StoreLinks::current();
}
