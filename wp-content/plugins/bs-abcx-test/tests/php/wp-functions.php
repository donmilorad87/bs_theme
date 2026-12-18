<?php
/**
 * Stand-ins for the few WordPress functions the unit-tested classes call.
 *
 * @package BlazingSun\AbcxTest
 */

declare(strict_types=1);

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals, Generic.CodeAnalysis.UnusedFunctionParameter, Squiz.Commenting.FunctionComment.Missing, WordPress.WP.AlternativeFunctions.strip_tags_strip_tags, WordPress.WP.I18n -- WordPress stand-ins for offline tests.
function __( string $text, string $domain = 'default' ): string {
	return $text;
}

function sanitize_text_field( string $text ): string {
	return trim( (string) preg_replace( '/\s+/', ' ', strip_tags( $text ) ) );
}

function sanitize_title( string $title ): string {
	return trim( (string) preg_replace( '/[^a-z0-9]+/', '-', strtolower( $title ) ), '-' );
}

/** Pages 1-99 are published, 100-199 are drafts, the rest do not exist. */
function get_post_status( int $post_id ) {
	if ( $post_id >= 1 && $post_id <= 99 ) {
		return 'publish';
	}
	return $post_id <= 199 ? 'draft' : false;
}

function wp_salt( string $scheme = 'auth' ): string {
	return 'test-salt-' . $scheme;
}
