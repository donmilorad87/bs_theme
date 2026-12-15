<?php
/**
 * Addresses below the profile page: /profile/<section>/…, also under a language prefix (/en/profile/orders/12/).
 *
 * @package BlazingSun\Profile
 */

declare(strict_types=1);

namespace BlazingSun\Profile;

use BlazingSun\Hooks\HookSubscriberInterface;

/**
 * One rewrite rule per page with the Profile template, so each language's profile page keeps its own path.
 * What a path shows is decided by ProfileSections::view() in profile.php; without plugin sections every sub-path is a 404.
 */
final class ProfileSubscriber implements HookSubscriberInterface {

	/** Profile pages looked at (one per language). */
	private const MAX_PAGES = 50;

	/**
	 * Page paths of this request (init and wp_loaded both need them).
	 *
	 * @var array<int,string>|null
	 */
	private ?array $uris = null;

	/**
	 * Hooks.
	 */
	public function get_subscribed_hooks(): array {
		return array(
			'init'       => 'add_rules',
			'query_vars' => array( 'query_vars', 10, 1 ),
			'wp_loaded'  => 'check_rules',
		);
	}

	/**
	 * Rewrite rules for the given profile page paths.
	 *
	 * @param array<int,string> $uris Page paths, e.g. "profile", "en/profile".
	 * @return array<string,string> Regex => query.
	 */
	public static function rules( array $uris ): array {
		$rules = array();
		foreach ( $uris as $uri ) {
			$uri = trim( $uri, '/' );
			if ( '' !== $uri ) {
				$rules[ '^' . preg_quote( $uri, '#' ) . '/(.+?)/?$' ] = 'index.php?pagename=' . $uri . '&' . ProfileSections::QUERY_VAR . '=$matches[1]';
			}
		}

		return $rules;
	}

	/**
	 * Action init: adds the rules.
	 */
	public function add_rules(): void {
		foreach ( self::rules( $this->page_uris() ) as $regex => $query ) {
			add_rewrite_rule( $regex, $query, 'top' );
		}
	}

	/**
	 * Filter query_vars.
	 *
	 * @param mixed $vars Public query variables.
	 * @return array<int,string>
	 */
	public function query_vars( mixed $vars ): array {
		$vars   = is_array( $vars ) ? $vars : array();
		$vars[] = ProfileSections::QUERY_VAR;

		return $vars;
	}

	/**
	 * Action wp_loaded: rebuilds the saved rules once when one of ours is missing (new or renamed profile page).
	 */
	public function check_rules(): void {
		$saved = get_option( 'rewrite_rules' );
		if ( is_array( $saved ) && array() !== array_diff_key( self::rules( $this->page_uris() ), $saved ) ) {
			flush_rewrite_rules( false );
		}
	}

	/**
	 * Paths of the published pages with the Profile template.
	 *
	 * @return array<int,string>
	 */
	private function page_uris(): array {
		if ( null !== $this->uris ) {
			return $this->uris;
		}
		$ids = get_posts(
			array(
				'post_type'      => 'page',
				'post_status'    => 'publish',
				'posts_per_page' => self::MAX_PAGES,
				'fields'         => 'ids',
				'meta_key'       => '_wp_page_template', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- a handful of pages; WordPress caches the query.
				'meta_value'     => 'profile.php', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- see above.
			)
		);

		$this->uris = array_map( static fn( $id ): string => (string) get_page_uri( (int) $id ), $ids );

		return $this->uris;
	}
}
