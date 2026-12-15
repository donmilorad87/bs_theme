<?php
/**
 * AuthPagesManager — creates / removes the login, register, forgot-password
 * and profile pages per enabled language, and keeps the JWT auth flag in sync with
 * the "user management enabled" toggle.
 *
 * Extracted from ThemeSettings. When user management is turned off the
 * auth pages are deleted; when turned on they're (re)created per language
 * and grouped together by a shared translation-group UUID.
 *
 * @package BlazingSun\Theme\Admin
 */

declare(strict_types=1);

namespace BlazingSun\Theme\Admin;

use BlazingSun\Multilang\LanguagePageManager;

final class AuthPagesManager {

	private const TEMPLATES = array(
		array(
			'template' => 'login.php',
			'title'    => 'Login',
			'slug'     => 'login',
		),
		array(
			'template' => 'register.php',
			'title'    => 'Register',
			'slug'     => 'register',
		),
		array(
			'template' => 'forgot-password.php',
			'title'    => 'Forgot Password',
			'slug'     => 'forgot-password',
		),
		array(
			'template' => 'profile.php',
			'title'    => 'Profile',
			'slug'     => 'profile',
		),
	);

	/** The single page that login, register and forgot-password were split out of. */
	private const OLD_COMBINED_TEMPLATE = 'login-register.php';

	private const MAX_PAGES_PER_TEMPLATE = 50;

	public function ensure(): void {
		$default_iso2 = 'en';
		$languages    = array();

		if ( function_exists( 'bs_get_language_manager' ) ) {
			$manager   = bs_get_language_manager();
			$languages = $manager->get_enabled();
			$default   = $manager->get_default();
			if ( is_array( $default ) && ! empty( $default['iso2'] ) ) {
				$default_iso2 = $default['iso2'];
			}
		}

		if ( empty( $languages ) ) {
			$languages = array(
				array(
					'iso2'       => $default_iso2,
					'is_default' => true,
				),
			);
		}

		$this->convert_combined_pages();

		foreach ( self::TEMPLATES as $template_data ) {
			$this->ensure_template_across_languages( $template_data, $languages, $default_iso2 );
		}
	}

	/**
	 * Turns each old "Login Register" page into the login page. WordPress remembers
	 * the old slug, so /login-register/ keeps redirecting to the new address.
	 */
	private function convert_combined_pages(): void {
		foreach ( $this->find_by_template( self::OLD_COMBINED_TEMPLATE, true ) as $page ) {
			update_post_meta( $page->ID, '_wp_page_template', 'login.php' );

			$changes = array( 'ID' => $page->ID );
			if ( 'login-register' === $page->post_name ) {
				$changes['post_name'] = 'login';
			}
			if ( 'Login Register' === $page->post_title ) {
				$changes['post_title'] = 'Login';
			}
			if ( count( $changes ) > 1 ) {
				$result = wp_update_post( $changes, true );
				if ( is_wp_error( $result ) ) {
					// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- a page left half-converted must leave a trace.
					error_log( '[bs-auth-pages] could not rename page ' . $page->ID . ': ' . $result->get_error_message() );
				}
			}
		}
	}

	public function remove(): void {
		$templates   = array_column( self::TEMPLATES, 'template' );
		$templates[] = self::OLD_COMBINED_TEMPLATE;

		foreach ( $templates as $template ) {
			foreach ( $this->find_by_template( $template, true ) as $page ) {
				wp_delete_post( $page->ID, true );
			}
		}
	}

	public function sync_jwt_enabled( bool $enabled ): void {
		$raw    = get_option( 'bs_jwt_auth', '{}' );
		$config = json_decode( is_string( $raw ) ? $raw : '{}', true );
		if ( ! is_array( $config ) ) {
			$config = array();
		}
		$config['enabled']          = $enabled;
		$config['secret']           = (string) ( $config['secret'] ?? '' );
		$config['expiration_hours'] = isset( $config['expiration_hours'] ) ? (int) $config['expiration_hours'] : 24;

		update_option( 'bs_jwt_auth', wp_json_encode( $config ) );
	}

	/**
	 * @param array{template:string, title:string, slug:string} $template_data
	 * @param array<int, array<string, mixed>>                   $languages
	 */
	private function ensure_template_across_languages( array $template_data, array $languages, string $default_iso2 ): void {
		$pages    = $this->find_by_template( $template_data['template'], false );
		$group    = $this->resolve_translation_group( $pages );
		$existing = array();

		foreach ( $pages as $page ) {
			$lang = get_post_meta( $page->ID, 'bs_language', true );
			if ( '' === $lang && '' !== $default_iso2 ) {
				$lang = $default_iso2;
				update_post_meta( $page->ID, 'bs_language', $default_iso2 );
			}
			if ( '' !== $lang ) {
				$existing[ $lang ] = (int) $page->ID;
			}

			$current_group = get_post_meta( $page->ID, 'bs_translation_group', true );
			if ( '' === $current_group && '' !== $group ) {
				update_post_meta( $page->ID, 'bs_translation_group', $group );
			}
		}

		foreach ( $languages as $lang_data ) {
			if ( empty( $lang_data['iso2'] ) ) {
				continue;
			}
			$iso2 = (string) $lang_data['iso2'];
			if ( isset( $existing[ $iso2 ] ) ) {
				continue;
			}

			$parent_id = $iso2 === $default_iso2 ? 0 : $this->language_homepage_id( $iso2, $default_iso2 );

			wp_insert_post(
				array(
					'post_title'  => $template_data['title'],
					'post_name'   => sanitize_title( $template_data['slug'] ),
					'post_type'   => 'page',
					'post_status' => 'publish',
					'post_parent' => $parent_id,
					'meta_input'  => array(
						'_wp_page_template'    => $template_data['template'],
						'bs_language'          => $iso2,
						'bs_translation_group' => $group,
					),
				),
				true,
			);
		}
	}

	/**
	 * @return array<int, \WP_Post>
	 */
	private function find_by_template( string $template, bool $include_trashed ): array {
		$statuses = array( 'publish', 'draft', 'private' );
		if ( $include_trashed ) {
			$statuses[] = 'trash';
		}
		$pages = get_posts(
			array(
				'post_type'      => 'page',
				'post_status'    => $statuses,
				'posts_per_page' => self::MAX_PAGES_PER_TEMPLATE,
				'meta_key'       => '_wp_page_template', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- bounded admin lookup.
				'meta_value'     => $template, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- bounded admin lookup.
				'orderby'        => 'ID',
				'order'          => 'ASC',
			),
		);
		return is_array( $pages ) ? $pages : array();
	}

	/**
	 * @param array<int, \WP_Post> $pages
	 */
	private function resolve_translation_group( array $pages ): string {
		foreach ( $pages as $page ) {
			$group = get_post_meta( $page->ID, 'bs_translation_group', true );
			if ( is_string( $group ) && '' !== $group ) {
				return $group;
			}
		}
		return wp_generate_uuid4();
	}

	private function language_homepage_id( string $iso2, string $default_iso2 ): int {
		if ( $iso2 === $default_iso2 ) {
			return 0;
		}
		$front_id = (int) get_option( 'page_on_front' );
		if ( $front_id <= 0 || ! class_exists( LanguagePageManager::class ) ) {
			return 0;
		}
		$translated = ( new LanguagePageManager() )->get_page_for_language( $front_id, $iso2 );
		return null !== $translated ? (int) $translated : 0;
	}
}
