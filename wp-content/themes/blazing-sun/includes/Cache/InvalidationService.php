<?php
/**
 * Centralized cache invalidation.
 *
 * Wires WP hooks to wp_cache_flush_group() for the well-known cache
 * groups defined in the spec. One place to look when "stale data" bugs
 * appear; one place to extend when new groups are added.
 *
 * @package BlazingSun
 */

declare(strict_types=1);

namespace BlazingSun\Cache;

final class InvalidationService {

	/** Cache groups invalidated when a post is created / saved / deleted. */
	private const POST_LIFECYCLE_GROUPS = array(
		'bs_seo_sitemaps',
		'bs_seo_schemas',
		'bs_blog_query',
		'bs_search_results',
	);

	/** Cache groups invalidated when the Customizer saves. */
	private const CUSTOMIZER_GROUPS = array(
		'bs_dynamic_css',
		'bs_options',
	);

	/** Cache groups invalidated when a bs_* option changes. */
	private const BS_OPTION_GROUPS = array(
		'bs_options',
	);

	private static ?self $instance = null;

	public static function instance(): self {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	private function __construct() {}

	public function register(): void {
		add_action( 'save_post', array( $this, 'on_post_lifecycle' ), 10, 1 );
		add_action( 'delete_post', array( $this, 'on_post_lifecycle' ), 10, 1 );
		add_action( 'transition_post_status', array( $this, 'on_post_status_transition' ), 10, 3 );
		add_action( 'customize_save_after', array( $this, 'on_customizer_save' ), 10, 0 );
		add_action( 'updated_option', array( $this, 'on_option_updated' ), 10, 1 );
		add_action( 'added_option', array( $this, 'on_option_updated' ), 10, 1 );
	}

	public function on_post_lifecycle( int $post_id ): void {
		if ( $post_id <= 0 ) {
			return;
		}
		$this->flush_groups( self::POST_LIFECYCLE_GROUPS );
	}

	public function on_post_status_transition( string $new_status, string $old_status, mixed $post ): void {
		unset( $post );
		if ( 'publish' === $new_status || 'publish' === $old_status ) {
			$this->flush_groups( self::POST_LIFECYCLE_GROUPS );
		}
	}

	public function on_customizer_save(): void {
		$this->flush_groups( self::CUSTOMIZER_GROUPS );
	}

	public function on_option_updated( string $option_name ): void {
		if ( ! str_starts_with( $option_name, 'bs_' ) ) {
			return;
		}
		$this->flush_groups( self::BS_OPTION_GROUPS );
	}

	/**
	 * Public helper for admin Flush buttons.
	 *
	 * @param list<string> $groups
	 */
	public function flush_groups( array $groups ): void {
		foreach ( $groups as $group ) {
			if ( function_exists( 'wp_cache_flush_group' ) ) {
				wp_cache_flush_group( $group );
			}
		}
	}

	public function flush_all(): bool {
		if ( ! function_exists( 'wp_cache_flush' ) ) {
			return false;
		}
		return wp_cache_flush();
	}
}
