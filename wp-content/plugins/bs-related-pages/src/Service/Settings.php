<?php
/**
 * Plugin settings (Blazing Sun Theme → Add-ons → BS Related Pages).
 *
 * @package BlazingSun\RelatedPages
 */

declare(strict_types=1);

namespace BlazingSun\RelatedPages\Service;

/**
 * Reads and cleans the `bs_related_pages_settings` option: which content
 * types have related pages and the heading above the list.
 */
final class Settings {

	public const OPTION = 'bs_related_pages_settings';

	private const DEFAULT_POST_TYPES = array( 'page', 'post' );
	private const MAX_HEADING        = 100;

	/**
	 * Current settings with defaults filled in.
	 *
	 * @return array{post_types:list<string>,heading:string}
	 */
	public static function get(): array {
		return self::sanitize( get_option( self::OPTION, array() ) );
	}

	/**
	 * Sanitize callback of the settings form. A missing list gets the default;
	 * an empty list stays empty (the form always submits it, so "nothing ticked" is a real choice).
	 *
	 * @param mixed $input Submitted or stored values.
	 * @return array{post_types:list<string>,heading:string}
	 */
	public static function sanitize( $input ): array {
		$input   = is_array( $input ) ? $input : array();
		$types   = isset( $input['post_types'] ) && is_array( $input['post_types'] ) ? $input['post_types'] : self::DEFAULT_POST_TYPES;
		$heading = isset( $input['heading'] ) && is_string( $input['heading'] ) ? $input['heading'] : '';

		return array(
			'post_types' => array_values( array_unique( array_filter( array_map( 'sanitize_key', array_filter( $types, 'is_string' ) ) ) ) ),
			'heading'    => mb_substr( sanitize_text_field( $heading ), 0, self::MAX_HEADING ),
		);
	}
}
