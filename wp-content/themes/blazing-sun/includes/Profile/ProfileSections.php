<?php
/**
 * Sections other plugins add to the profile page (orders, addresses, …) and which one a profile address shows.
 *
 * @package BlazingSun\Profile
 */

declare(strict_types=1);

namespace BlazingSun\Profile;

/**
 * A plugin adds sections with the bs_profile_sections filter. Each entry:
 *
 *  - id       (string, required) path segment: /profile/<id>/…; "identity" is the theme's own "Personal information".
 *  - label    (string, required) menu and tile text.
 *  - render   (callable) fn( string[] $rest ): ?array{title:string,html:string} — the panel of /profile/<id>/<rest…>/,
 *             null when that address does not exist (404). Called before any output, so it may handle its own
 *             form post and redirect. Escaping the HTML is the plugin's job.
 *  - url      (string) instead of render: the entry links to a page elsewhere (no panel here).
 *  - icon     (string) one of ICONS; default "link".
 *  - position (int) order in the menu and the tiles; default 50 (the theme's own section is 10).
 *  - count    (int|null) badge on the tile, e.g. the number of orders.
 *
 * Plugins may also print extra fields in the "Personal information" panel through the bs_profile_details filter
 * (HTML string; also called before any output).
 *
 * With no section added the profile page is the theme's single card, as it always was.
 */
final class ProfileSections {

	public const FILTER = 'bs_profile_sections';

	public const DETAILS_FILTER = 'bs_profile_details';

	public const QUERY_VAR = 'bs_profile_path';

	/** The theme's own section: the profile card (photo, name, email, password, messages, privacy). */
	public const OWN = 'identity';

	/** Deepest profile address below a section: /profile/<section>/<a>/<b>/… */
	private const MAX_SEGMENTS = 5;

	/** Icons (inner SVG markup on a 24×24 grid, stroked). */
	public const ICONS = array(
		'user'     => '<path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/>',
		'box'      => '<path d="M21 8 12 3 3 8v8l9 5 9-5z"/><path d="m3 8 9 5 9-5M12 13v8"/>',
		'map-pin'  => '<path d="M20 10c0 6-8 12-8 12s-8-6-8-12a8 8 0 0 1 16 0z"/><circle cx="12" cy="10" r="3"/>',
		'receipt'  => '<path d="M5 2h14v20l-3-2-2 2-2-2-2 2-2-2-3 2z"/><path d="M9 7h6M9 11h6M9 15h4"/>',
		'tag'      => '<path d="M20.6 13.4 13.4 20.6a2 2 0 0 1-2.8 0L3 13V3h10l7.6 7.6a2 2 0 0 1 0 2.8z"/><circle cx="7.5" cy="7.5" r="1.5"/>',
		'return'   => '<path d="M9 14 4 9l5-5"/><path d="M4 9h11a5 5 0 0 1 0 10h-3"/>',
		'calendar' => '<rect x="3" y="4" width="18" height="18" rx="2"/><path d="M16 2v4M8 2v4M3 10h18"/>',
		'store'    => '<path d="M3 9 5 3h14l2 6"/><path d="M3 9h18v2a3 3 0 0 1-6 0 3 3 0 0 1-6 0 3 3 0 0 1-6 0z"/><path d="M5 13v8h14v-8"/>',
		'bell'     => '<path d="M18 8a6 6 0 0 0-12 0c0 7-3 9-3 9h18s-3-2-3-9"/><path d="M13.7 21a2 2 0 0 1-3.4 0"/>',
		'link'     => '<path d="M10 13a5 5 0 0 0 7.5.5l3-3a5 5 0 0 0-7-7l-1.7 1.7"/><path d="M14 11a5 5 0 0 0-7.5-.5l-3 3a5 5 0 0 0 7 7l1.7-1.7"/>',
	);

	/**
	 * Sections of the current visitor's profile, sorted; empty when no plugin adds one.
	 *
	 * @return array<int,array{id:string,label:string,icon:string,position:int,count:int|null,url:string,render:callable|null}>
	 */
	public static function collect(): array {
		/**
		 * Sections of the profile page. See the class comment for the shape of an entry.
		 *
		 * @param array<int,array<string,mixed>> $sections Sections so far.
		 */
		$raw   = apply_filters( self::FILTER, array() );
		$added = self::normalize( is_array( $raw ) ? $raw : array() );
		if ( array() === $added ) {
			return array();
		}
		$added[] = array(
			'id'       => self::OWN,
			'label'    => __( 'Personal information', 'blazing-sun' ),
			'icon'     => 'user',
			'position' => 10,
			'count'    => null,
			'url'      => '',
			'render'   => null,
		);
		usort( $added, static fn( array $a, array $b ): int => array( $a['position'], $a['label'] ) <=> array( $b['position'], $b['label'] ) );

		return $added;
	}

	/**
	 * What a profile address shows; null when it does not exist (404).
	 *
	 * @param array<int,array<string,mixed>> $sections collect().
	 * @param string                         $path     Path below the profile page, e.g. "orders/12".
	 * @return array{mode:string,current:string,panel:array{title:string,html:string}|null}|null
	 *         mode "plain" (no sections: the single card) or "hub"; panel null for the overview and the own section.
	 */
	public static function view( array $sections, string $path ): ?array {
		$split = self::split_path( $path );
		if ( null === $split || ( array() === $sections && '' !== $split[0] ) ) {
			return null;
		}
		[ $id, $rest ] = $split;
		$view          = array(
			'mode'    => array() === $sections ? 'plain' : 'hub',
			'current' => $id,
			'panel'   => null,
		);
		if ( '' === $id || ( self::OWN === $id && array() === $rest ) ) {
			return $view;
		}
		$section = self::find( $sections, $id );
		if ( null === $section || null === $section['render'] ) {
			return null;
		}
		$panel = call_user_func( $section['render'], $rest );
		if ( ! is_array( $panel ) || ! is_string( $panel['title'] ?? null ) || ! is_string( $panel['html'] ?? null ) ) {
			return null;
		}
		$view['panel'] = array(
			'title' => $panel['title'],
			'html'  => $panel['html'],
		);

		return $view;
	}

	/**
	 * Section id and the rest of a profile path; null for a path no section could have.
	 *
	 * @param string $path E.g. "orders/12/".
	 * @return array{0:string,1:array<int,string>}|null
	 */
	public static function split_path( string $path ): ?array {
		$parts = array_values( array_filter( explode( '/', $path ), static fn( string $part ): bool => '' !== $part ) );
		if ( count( $parts ) > self::MAX_SEGMENTS ) {
			return null;
		}
		foreach ( $parts as $part ) {
			if ( 1 !== preg_match( '/^[a-z0-9][a-z0-9_-]*$/', $part ) ) {
				return null;
			}
		}

		return array( (string) array_shift( $parts ), $parts );
	}

	/**
	 * Inline SVG of an icon (fixed markup, safe to print).
	 *
	 * @param string $name Key of ICONS.
	 */
	public static function icon( string $name ): string {
		return '<svg class="bs-pr-ic" xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">'
			. ( self::ICONS[ $name ] ?? self::ICONS['link'] ) . '</svg>';
	}

	/**
	 * Section by id.
	 *
	 * @param array<int,array<string,mixed>> $sections Sections.
	 * @param string                         $id       Id.
	 * @return array<string,mixed>|null
	 */
	private static function find( array $sections, string $id ): ?array {
		foreach ( $sections as $section ) {
			if ( $section['id'] === $id ) {
				return $section;
			}
		}

		return null;
	}

	/**
	 * Valid entries only, with every key set; the first of two entries with one id wins.
	 *
	 * @param array<int|string,mixed> $raw Filter result.
	 * @return array<int,array{id:string,label:string,icon:string,position:int,count:int|null,url:string,render:callable|null}>
	 */
	private static function normalize( array $raw ): array {
		$list = array();
		foreach ( $raw as $entry ) {
			$section = is_array( $entry ) ? self::entry( $entry ) : null;
			if ( null === $section || self::OWN === $section['id'] || isset( $list[ $section['id'] ] ) ) {
				$name = is_array( $entry ) && is_scalar( $entry['id'] ?? null ) ? (string) $entry['id'] : gettype( $entry );
				// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- a plugin's broken entry must leave a trace.
				error_log( '[bs-profile] Profile section "' . $name . '" ignored: it needs a unique id, a label, and render or url.' );
				continue;
			}
			$list[ $section['id'] ] = $section;
		}

		return array_values( $list );
	}

	/**
	 * One entry, null when it lacks an id, a label, or both render and url.
	 *
	 * @param array<string,mixed> $entry Entry.
	 * @return array{id:string,label:string,icon:string,position:int,count:int|null,url:string,render:callable|null}|null
	 */
	private static function entry( array $entry ): ?array {
		$id     = is_string( $entry['id'] ?? null ) ? sanitize_key( $entry['id'] ) : '';
		$label  = is_string( $entry['label'] ?? null ) ? trim( $entry['label'] ) : '';
		$render = is_callable( $entry['render'] ?? null ) ? $entry['render'] : null;
		$url    = is_string( $entry['url'] ?? null ) ? $entry['url'] : '';
		if ( '' === $id || '' === $label || ( null === $render && '' === $url ) ) {
			return null;
		}
		$icon = is_string( $entry['icon'] ?? null ) ? $entry['icon'] : '';

		return array(
			'id'       => $id,
			'label'    => $label,
			'icon'     => isset( self::ICONS[ $icon ] ) ? $icon : 'link',
			'position' => is_numeric( $entry['position'] ?? null ) ? (int) $entry['position'] : 50,
			'count'    => is_numeric( $entry['count'] ?? null ) ? (int) $entry['count'] : null,
			'url'      => $url,
			'render'   => $render,
		);
	}
}
