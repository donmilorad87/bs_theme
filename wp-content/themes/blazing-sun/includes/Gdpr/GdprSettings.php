<?php
/**
 * GdprSettings — the GDPR switch, the cookie categories and their
 * sub-options ("services": one cookie or script each), the popup options
 * and the reader for the visitor's consent cookie.
 *
 * Consent cookie format: `<version>~<consent id>~<unix time>~<key>.<key>…`
 * where a key is a category id or a service id the visitor allowed.
 *
 * @package BlazingSun\Gdpr
 */

declare(strict_types=1);

namespace BlazingSun\Gdpr;

final class GdprSettings {

	public const OPTION_ENABLED = 'bs_gdpr_enabled';
	public const OPTION         = 'bs_gdpr_settings';
	public const COOKIE         = 'bs_consent';
	public const MAX_CATEGORIES = 20;
	public const MAX_SERVICES   = 50;
	public const MAX_KEYS       = 100;
	public const POSITIONS      = array( 'bottom', 'center', 'corner' );
	/** optin: nothing optional runs before consent (GDPR, UK, LGPD). optout: runs until refused (CCPA / CPRA). */
	public const MODES = array( 'optin', 'optout' );

	private const DEFAULT_CATEGORIES = array( 'necessary', 'preferences', 'statistics', 'marketing', 'third_party' );
	private const MAX_SCRIPT_BYTES   = 20000;
	private const MAX_COOKIE_DAYS    = 395;

	public static function enabled(): bool {
		return '1' === (string) get_option( self::OPTION_ENABLED, '0' );
	}

	/**
	 * @return array{banner_text:string,position:string,cookie_days:int,mode:string,respect_gpc:bool,consent_mode:bool,block_external:bool,version:int,retention_months:int,categories:array<int,array<string,string>>,services:array<int,array<string,string>>}
	 */
	public static function get(): array {
		$stored = get_option( self::OPTION, array() );
		if ( is_string( $stored ) ) {
			$stored = json_decode( $stored, true );
		}
		$stored     = is_array( $stored ) ? $stored : array();
		$categories = array();
		foreach ( array_slice( (array) ( $stored['categories'] ?? array() ), 0, self::MAX_CATEGORIES ) as $category ) {
			if ( is_array( $category ) && isset( $category['id'] ) ) {
				$categories[] = array(
					'id'          => (string) $category['id'],
					'label'       => (string) ( $category['label'] ?? '' ),
					'description' => (string) ( $category['description'] ?? '' ),
				);
			}
		}

		return array(
			'banner_text'      => isset( $stored['banner_text'] ) ? (string) $stored['banner_text'] : '',
			'position'         => in_array( $stored['position'] ?? '', self::POSITIONS, true ) ? $stored['position'] : 'bottom',
			'cookie_days'      => min( self::MAX_COOKIE_DAYS, max( 1, (int) ( $stored['cookie_days'] ?? 180 ) ) ),
			'mode'             => in_array( $stored['mode'] ?? '', self::MODES, true ) ? $stored['mode'] : 'optin',
			'respect_gpc'      => ! isset( $stored['respect_gpc'] ) || ! empty( $stored['respect_gpc'] ),
			'consent_mode'     => ! empty( $stored['consent_mode'] ),
			'block_external'   => ! isset( $stored['block_external'] ) || ! empty( $stored['block_external'] ),
			'version'          => max( 1, (int) ( $stored['version'] ?? 1 ) ),
			'retention_months' => max( 1, (int) ( $stored['retention_months'] ?? 24 ) ),
			'categories'       => $categories,
			'services'         => isset( $stored['services'] ) && is_array( $stored['services'] ) ? array_values( $stored['services'] ) : array(),
		);
	}

	/**
	 * Cleans the admin form. Categories arrive with their sub-options nested:
	 * categories[n] = { id, label, description, services[m] = { … } }.
	 * A category or sub-option without a name is removed. Scripts are kept
	 * only for users who may post unfiltered HTML; for everyone else the
	 * stored script is left as it was.
	 *
	 * @param array<string,mixed> $raw           Submitted values.
	 * @param bool                $allow_scripts Whether the user may save script snippets.
	 * @return array<string,mixed> Same shape as get().
	 */
	public static function sanitize( array $raw, bool $allow_scripts ): array {
		$current = self::get();
		$clean   = array(
			'banner_text'      => sanitize_textarea_field( (string) ( $raw['banner_text'] ?? '' ) ),
			'position'         => in_array( $raw['position'] ?? '', self::POSITIONS, true ) ? $raw['position'] : 'bottom',
			'cookie_days'      => min( self::MAX_COOKIE_DAYS, max( 1, (int) ( $raw['cookie_days'] ?? 180 ) ) ),
			'mode'             => in_array( $raw['mode'] ?? '', self::MODES, true ) ? $raw['mode'] : 'optin',
			'respect_gpc'      => ! empty( $raw['respect_gpc'] ),
			'consent_mode'     => ! empty( $raw['consent_mode'] ),
			'block_external'   => ! empty( $raw['block_external'] ),
			'version'          => $current['version'] + ( empty( $raw['reset_consents'] ) ? 0 : 1 ),
			'retention_months' => min( 120, max( 1, (int) ( $raw['retention_months'] ?? 24 ) ) ),
			'categories'       => $current['categories'],
			'services'         => $current['services'],
		);
		if ( ! isset( $raw['categories'] ) || ! is_array( $raw['categories'] ) ) {
			return $clean;
		}

		$nested              = array();
		$clean['categories'] = self::sanitize_categories( $raw['categories'], $nested );
		$clean['services']   = self::sanitize_services( $nested, array_column( $clean['categories'], 'id' ), $allow_scripts ? null : array_column( $current['services'], 'script', 'id' ) );

		return $clean;
	}

	/**
	 * @param array<mixed>                   $rows   Submitted category rows.
	 * @param array<string,array<mixed>>     $nested Filled with each kept category's submitted sub-option rows.
	 * @return array<int,array<string,string>>
	 */
	private static function sanitize_categories( array $rows, array &$nested ): array {
		$defaults   = self::default_texts();
		$known      = self::category_ids();
		$categories = array(
			'necessary' => array(
				'id'          => 'necessary',
				'label'       => '',
				'description' => '',
			),
		);

		foreach ( array_slice( $rows, 0, self::MAX_CATEGORIES ) as $row ) {
			$row   = is_array( $row ) ? $row : array();
			$id    = sanitize_key( (string) ( $row['id'] ?? '' ) );
			$label = sanitize_text_field( (string) ( $row['label'] ?? '' ) );
			$text  = sanitize_textarea_field( (string) ( $row['description'] ?? '' ) );
			if ( '' === $label && 'necessary' !== $id ) {
				continue;
			}
			$is_known = in_array( $id, $known, true );
			if ( ! $is_known ) {
				$id = self::new_id( $label, 'cat_', array_keys( $categories ) );
			}
			if ( isset( $categories[ $id ] ) && ( 'necessary' !== $id || ! $is_known ) ) {
				continue;
			}
			// An untouched default text is stored empty, so it keeps following the site language.
			$categories[ $id ] = array(
				'id'          => $id,
				'label'       => ( $defaults[ $id ][0] ?? null ) === $label ? '' : $label,
				'description' => ( $defaults[ $id ][1] ?? null ) === $text ? '' : $text,
			);
			$nested[ $id ]     = isset( $row['services'] ) && is_array( $row['services'] ) ? $row['services'] : array();
		}

		return array_values( $categories );
	}

	/**
	 * @param array<string,array<int,mixed>> $nested       Category id => submitted sub-option rows.
	 * @param array<int,string>              $category_ids Ids of the kept categories.
	 * @param array<string,string>|null      $kept_scripts Null when the user may save scripts; otherwise the stored scripts by service id.
	 * @return array<int,array<string,string>>
	 */
	private static function sanitize_services( array $nested, array $category_ids, ?array $kept_scripts ): array {
		$services = array();

		foreach ( $nested as $category => $rows ) {
			foreach ( array_slice( $rows, 0, self::MAX_SERVICES ) as $row ) {
				$service = is_array( $row ) ? self::sanitize_service( $row, (string) $category, $category_ids ) : null;
				if ( null === $service || isset( $services[ $service['id'] ] ) || count( $services ) >= self::MAX_SERVICES ) {
					continue;
				}
				$service['script'] = null === $kept_scripts
					? substr( (string) ( $row['script'] ?? '' ), 0, self::MAX_SCRIPT_BYTES )
					: (string) ( $kept_scripts[ $service['id'] ] ?? '' );

				$services[ $service['id'] ] = $service;
			}
		}

		return array_values( $services );
	}

	/**
	 * @param array<string,mixed> $row          One submitted sub-option row.
	 * @param string              $category     Id of the category it sits in.
	 * @param array<int,string>   $category_ids Ids a sub-option may not use (they share the consent cookie).
	 * @return array<string,string>|null Null when the row has no name.
	 */
	private static function sanitize_service( array $row, string $category, array $category_ids ): ?array {
		$name = sanitize_text_field( (string) ( $row['name'] ?? '' ) );
		if ( '' === $name ) {
			return null;
		}
		$id = sanitize_key( (string) ( $row['id'] ?? '' ) );
		if ( '' === $id || in_array( $id, $category_ids, true ) || str_starts_with( $id, 'bs_' ) ) {
			$id = self::new_id( $name, 'svc_', $category_ids );
		}

		return array(
			'id'          => $id,
			'name'        => $name,
			'category'    => $category,
			'provider'    => sanitize_text_field( (string) ( $row['provider'] ?? '' ) ),
			'duration'    => sanitize_text_field( (string) ( $row['duration'] ?? '' ) ),
			'cookies'     => (string) preg_replace( '/[^A-Za-z0-9_\-\*,]/', '', (string) ( $row['cookies'] ?? '' ) ),
			'block'       => (string) preg_replace( '/[^A-Za-z0-9_\-\.\/,]/', '', (string) ( $row['block'] ?? '' ) ),
			'description' => sanitize_text_field( (string) ( $row['description'] ?? '' ) ),
			'script'      => '',
		);
	}

	/**
	 * An id made from a name; a hash when the name gives nothing usable, is
	 * taken, or would look like one of the theme's own ids.
	 *
	 * @param array<int,string> $taken Ids already in use.
	 */
	private static function new_id( string $name, string $prefix, array $taken ): string {
		$id = sanitize_key( str_replace( ' ', '_', strtolower( $name ) ) );

		return '' === $id || in_array( $id, $taken, true ) || str_starts_with( $id, 'bs_' ) ? $prefix . substr( md5( $name ), 0, 8 ) : $id;
	}

	/**
	 * Label and description of the categories the theme ships with.
	 *
	 * @return array<string,array{0:string,1:string}>
	 */
	public static function default_texts(): array {
		return array(
			'necessary'   => array( __( 'Necessary', 'blazing-sun' ), __( 'Needed for the site to work: signing in, security and remembering your cookie choices. They cannot be switched off.', 'blazing-sun' ) ),
			'preferences' => array( __( 'Preferences', 'blazing-sun' ), __( 'Remember choices such as your language or the light / dark theme between visits.', 'blazing-sun' ) ),
			'statistics'  => array( __( 'Statistics', 'blazing-sun' ), __( 'Help us understand how the site is used, so we can improve it.', 'blazing-sun' ) ),
			'marketing'   => array( __( 'Marketing', 'blazing-sun' ), __( 'Used to show you relevant advertising and to measure advertising campaigns.', 'blazing-sun' ) ),
			'third_party' => array( __( 'Third-party scripts', 'blazing-sun' ), __( 'Content and tools loaded from other companies, which may set their own cookies.', 'blazing-sun' ) ),
		);
	}

	/**
	 * Category ids in display order; "necessary" always exists and is first.
	 *
	 * @return array<int,string>
	 */
	public static function category_ids(): array {
		$stored = array_column( self::get()['categories'], 'id' );

		return array() === $stored ? self::DEFAULT_CATEGORIES : array_values( array_unique( array_merge( array( 'necessary' ), $stored ) ) );
	}

	/**
	 * Categories with their texts and sub-options, for the popup and the admin page.
	 *
	 * @return array<string,array{label:string,description:string,services:array<int,array<string,string>>}>
	 */
	public static function categories(): array {
		$defaults   = self::default_texts();
		$stored     = array_column( self::get()['categories'], null, 'id' );
		$categories = array();

		foreach ( self::category_ids() as $id ) {
			$label             = (string) ( $stored[ $id ]['label'] ?? '' );
			$description       = (string) ( $stored[ $id ]['description'] ?? '' );
			$categories[ $id ] = array(
				'label'       => '' !== $label ? $label : ( $defaults[ $id ][0] ?? $id ),
				'description' => '' !== $description ? $description : ( $defaults[ $id ][1] ?? '' ),
				'services'    => array(),
			);
		}
		foreach ( self::services() as $service ) {
			$categories[ $service['category'] ]['services'][] = $service;
		}

		return $categories;
	}

	/**
	 * The theme's own cookies followed by the services the admin added.
	 *
	 * @return array<int,array<string,string>>
	 */
	public static function services(): array {
		$ids = self::category_ids();
		/* translators: %d: number of days */
		$consent_text = sprintf( __( 'Stores your cookie choices for %d days.', 'blazing-sun' ), self::get()['cookie_days'] );
		$services     = array(
			self::built_in( 'bs_consent', 'necessary', __( 'Cookie consent', 'blazing-sun' ), 'bs_consent', $consent_text ),
			self::built_in( 'bs_session', 'necessary', __( 'Sign-in session', 'blazing-sun' ), 'wordpress_logged_in_*,wordpress_sec_*', __( 'Keeps you signed in. Set only when you log in.', 'blazing-sun' ) ),
			self::built_in( 'bs_theme', 'preferences', __( 'Light / dark theme', 'blazing-sun' ), 'bs_theme', __( 'Remembers the theme for 1 year.', 'blazing-sun' ) ),
			self::built_in( 'bs_lang', 'preferences', __( 'Language', 'blazing-sun' ), 'bs_lang', __( 'Remembers your language for 1 year.', 'blazing-sun' ) ),
		);

		/**
		 * Lets a plugin list its own cookies (id, name, category, cookies, description), e.g. a shop's cart cookie as "necessary".
		 *
		 * @param array<int,array<string,string>> $services Built-in cookies.
		 */
		$added    = apply_filters( 'bs_gdpr_services', $services );
		$empty    = self::built_in( '', '', '', '', '' );
		$services = array();
		foreach ( is_array( $added ) ? $added : array() as $service ) {
			if ( is_array( $service ) && ! empty( $service['id'] ) && ! empty( $service['name'] ) && isset( $service['category'] ) ) {
				$services[] = array_map( 'strval', array_filter( array_intersect_key( $service, $empty ), 'is_scalar' ) ) + array( 'provider' => get_bloginfo( 'name' ) ) + $empty;
			}
		}

		// The theme's preference cookies need the Preferences category to be asked about.
		$services = array_values( array_filter( $services, static fn( array $service ): bool => in_array( $service['category'], $ids, true ) ) );

		foreach ( self::get()['services'] as $service ) {
			if ( is_array( $service ) && isset( $service['id'], $service['name'], $service['category'] ) && in_array( $service['category'], $ids, true ) ) {
				$services[] = array_map( 'strval', $service ) + self::built_in( '', '', '', '', '' );
			}
		}

		return $services;
	}

	/**
	 * @return array<string,string>
	 */
	private static function built_in( string $id, string $category, string $name, string $cookies, string $description ): array {
		return array(
			'id'          => $id,
			'name'        => $name,
			'category'    => $category,
			'provider'    => '' === $id ? '' : get_bloginfo( 'name' ),
			'duration'    => '',
			'cookies'     => $cookies,
			'block'       => '',
			'description' => $description,
			'script'      => '',
		);
	}

	/**
	 * Every key a visitor can consent to: optional categories and their services.
	 *
	 * @return array<int,string>
	 */
	public static function consent_keys(): array {
		$keys = array_diff( self::category_ids(), array( 'necessary' ) );
		foreach ( self::services() as $service ) {
			if ( 'necessary' !== $service['category'] ) {
				$keys[] = $service['id'];
			}
		}

		return array_values( array_unique( $keys ) );
	}

	/**
	 * URL fragments that hold a script or iframe back until its sub-option
	 * is allowed. A fragment of a Necessary sub-option maps to '': always allowed.
	 *
	 * @return array<string,string> Fragment => service id, or '' for allowed.
	 */
	public static function block_rules(): array {
		$rules = array();
		foreach ( self::services() as $service ) {
			foreach ( array_filter( explode( ',', $service['block'] ) ) as $fragment ) {
				$rules[ $fragment ] = 'necessary' === $service['category'] ? '' : $service['id'];
			}
		}

		return $rules;
	}

	/**
	 * The consent key for scripts and iframes from other domains that no
	 * sub-option claims: the third-party category, else the last optional one.
	 */
	public static function external_key(): string {
		$ids = array_diff( self::category_ids(), array( 'necessary' ) );

		return in_array( 'third_party', $ids, true ) ? 'third_party' : (string) end( $ids );
	}

	/**
	 * Keys allowed by a consent cookie value; empty when the cookie is
	 * missing, malformed or was given for an older consent version.
	 *
	 * @return array<int,string>
	 */
	public static function granted( string $cookie, int $version ): array {
		$parts = explode( '~', $cookie );
		if ( ! self::has_choice( $cookie, $version ) ) {
			return array();
		}

		$keys = array_map( 'sanitize_key', array_slice( explode( '.', $parts[3] ), 0, self::MAX_KEYS ) );

		return array_values( array_filter( $keys ) );
	}

	/**
	 * Whether the theme may set an optional cookie for this visitor.
	 * Always true while GDPR mode is off.
	 */
	public static function allows( string $key ): bool {
		if ( ! self::enabled() ) {
			return true;
		}
		// phpcs:ignore WordPressVIPMinimum.Variables.RestrictedVariables.cache_constraints___COOKIE -- honouring the consent cookie means reading it; statically cached pages never reach this code.
		$cookie = isset( $_COOKIE[ self::COOKIE ] ) ? sanitize_text_field( wp_unslash( $_COOKIE[ self::COOKIE ] ) ) : '';

		$settings = self::get();
		// Opt-out law: allowed until the visitor has made a choice.
		if ( 'optout' === $settings['mode'] && ! self::has_choice( $cookie, $settings['version'] ) ) {
			return true;
		}

		return in_array( $key, self::granted( $cookie, $settings['version'] ), true );
	}

	/** Whether the cookie holds a choice made for the current consent version. */
	private static function has_choice( string $cookie, int $version ): bool {
		$parts = explode( '~', $cookie );

		return 4 === count( $parts ) && (int) $parts[0] === $version;
	}

	/**
	 * JavaScript expression for inline scripts that set a theme cookie on
	 * their own: true when the visitor's consent cookie allows the key.
	 */
	public static function js_consent_test( string $key ): string {
		if ( ! self::enabled() ) {
			return 'true';
		}
		$allowed = '/(?:^|;\s*)bs_consent=[^;]*[~.]' . sanitize_key( $key ) . '(?:\.|;|$)/.test(document.cookie)';

		return 'optout' === self::get()['mode'] ? '(!/(?:^|;\s*)bs_consent=/.test(document.cookie)||' . $allowed . ')' : $allowed;
	}
}
