<?php
/**
 * Plugin settings (Blazing Sun Theme → Add-ons → BS Authors).
 *
 * @package BlazingSun\Authors
 */

declare(strict_types=1);

namespace BlazingSun\Authors\Service;

/**
 * Reads and cleans the `bs_authors_settings` option: the default author and
 * fact checker, whether fact checkers are shown at all, and which content
 * types have an author.
 */
final class Settings {

	public const OPTION = 'bs_authors_settings';

	/**
	 * Post meta: ID of the author chosen for that page; absent = the default author.
	 */
	public const META_AUTHOR = '_bs_authors_author_id';

	/**
	 * Post meta: ID of the fact checker chosen for that page; absent = the default fact checker.
	 */
	public const META_FACT_CHECKER = '_bs_authors_fact_checker_id';

	private const DEFAULT_POST_TYPES = array( 'post', 'page' );

	/**
	 * Current settings with defaults filled in.
	 *
	 * @return array{default_author:int,default_fact_checker:int,show_fact_checker:bool,post_types:list<string>}
	 */
	public static function get(): array {
		return self::sanitize( get_option( self::OPTION, array() ) );
	}

	/**
	 * Sanitize callback of the settings form.
	 *
	 * @param mixed $input Submitted or stored values.
	 * @return array{default_author:int,default_fact_checker:int,show_fact_checker:bool,post_types:list<string>}
	 */
	public static function sanitize( $input ): array {
		$input = is_array( $input ) ? $input : array();
		$types = isset( $input['post_types'] ) && is_array( $input['post_types'] ) ? $input['post_types'] : self::DEFAULT_POST_TYPES;

		return array(
			'default_author'       => absint( is_scalar( $input['default_author'] ?? 0 ) ? $input['default_author'] ?? 0 : 0 ),
			'default_fact_checker' => absint( is_scalar( $input['default_fact_checker'] ?? 0 ) ? $input['default_fact_checker'] ?? 0 : 0 ),
			// Shown unless switched off.
			'show_fact_checker'    => ! isset( $input['show_fact_checker'] ) || ! empty( $input['show_fact_checker'] ),
			'post_types'           => array_values( array_unique( array_filter( array_map( 'sanitize_key', array_filter( $types, 'is_string' ) ) ) ) ),
		);
	}
}
