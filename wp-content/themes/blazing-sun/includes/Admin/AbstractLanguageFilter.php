<?php

namespace BlazingSun\Admin;

/**
 * Base class for admin list-table language filters.
 *
 * Subclasses define which post type they filter and how counting works.
 * All shared logic — dropdown rendering, CSS enqueuing, iso2 validation — lives here.
 */
abstract class AbstractLanguageFilter {

	protected const MAX_LANGUAGES = 50;
	protected const QUERY_PARAM   = 'bs_lang';

	/**
	 * The post type this filter applies to.
	 */
	abstract protected function post_type(): string;

	/**
	 * Count items per language for the dropdown labels.
	 *
	 * @return array<string, int> iso2 => count.
	 */
	abstract protected function count_by_language(): array;

	/**
	 * Apply the language filter to the admin query.
	 *
	 * @param \WP_Query $query The main admin query.
	 * @param string    $iso2  The selected language code.
	 */
	abstract protected function apply_filter( \WP_Query $query, string $iso2 ): void;

	/**
	 * CSS handle for enqueuing.
	 */
	abstract protected function css_handle(): string;

	/**
	 * CSS file path relative to theme root.
	 */
	abstract protected function css_path(): string;

	/**
	 * Register WordPress hooks.
	 */
	public function __construct() {
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_assets' ) );
		add_action( 'restrict_manage_posts', array( $this, 'render_dropdown' ) );
		add_action( 'pre_get_posts', array( $this, 'filter_query' ) );
	}

	/**
	 * Enqueue CSS on the matching list screen.
	 */
	public function enqueue_assets( string $hook ): void {
		if ( ! $this->is_target_screen( $hook ) ) {
			return;
		}

		$full_path = get_template_directory() . '/' . $this->css_path();
		$version   = is_readable( $full_path ) ? (string) filemtime( $full_path ) : '1.0.0';

		wp_enqueue_style(
			$this->css_handle(),
			get_template_directory_uri() . '/' . $this->css_path(),
			array(),
			$version
		);
	}

	/**
	 * Render the language dropdown in the admin bar.
	 */
	public function render_dropdown( string $post_type ): void {
		if ( $this->post_type() !== $post_type ) {
			return;
		}

		if ( function_exists( 'bs_languages_enabled' ) && ! bs_languages_enabled() ) {
			return;
		}

		$languages = bs_get_language_manager()->get_enabled();

		if ( ! is_array( $languages ) || empty( $languages ) ) {
			return;
		}

		$counts   = $this->count_by_language();
		$selected = isset( $_GET[ static::QUERY_PARAM ] )
			? sanitize_text_field( wp_unslash( $_GET[ static::QUERY_PARAM ] ) )
			: '';

		$options = sprintf( '<option value="">%s</option>', esc_html__( 'All Languages', 'blazing-sun' ) );

		$count = 0;
		for ( $i = 0, $len = count( $languages ); $i < $len && $count < static::MAX_LANGUAGES; $i++ ) {
			$lang  = $languages[ $i ];
			$iso2  = $lang['iso2'];
			$total = isset( $counts[ $iso2 ] ) ? (int) $counts[ $iso2 ] : 0;
			++$count;

			$options .= sprintf(
				'<option value="%s"%s>%s (%d)</option>',
				esc_attr( $iso2 ),
				selected( $selected, $iso2, false ),
				esc_html( $lang['native_name'] ),
				$total
			);
		}

		$select_allowed = array(
			'select' => array(
				'name' => true,
				'id'   => true,
			),
			'option' => array(
				'value'    => true,
				'selected' => true,
			),
		);
		printf(
			'<label for="bs-lang-filter" class="screen-reader-text">%s</label><select name="%s" id="bs-lang-filter">%s</select>',
			esc_html__( 'Filter by language', 'blazing-sun' ),
			esc_attr( static::QUERY_PARAM ),
			wp_kses( $options, $select_allowed )
		);
	}

	/**
	 * Filter the main admin query when a language is selected.
	 */
	public function filter_query( $query ): void {
		if ( ! is_admin() || ! $query->is_main_query() ) {
			return;
		}

		if ( function_exists( 'bs_languages_enabled' ) && ! bs_languages_enabled() ) {
			return;
		}

		if ( ! $this->is_target_screen( 'edit.php' ) ) {
			return;
		}

		if ( ! isset( $_GET[ static::QUERY_PARAM ] ) || '' === $_GET[ static::QUERY_PARAM ] ) {
			return;
		}

		$iso2 = sanitize_text_field( wp_unslash( $_GET[ static::QUERY_PARAM ] ) );

		if ( ! $this->is_valid_iso2( $iso2 ) ) {
			return;
		}

		$this->apply_filter( $query, $iso2 );
	}

	/**
	 * Check if the current admin screen matches this filter's post type.
	 */
	protected function is_target_screen( string $hook ): bool {
		if ( 'edit.php' !== $hook ) {
			return false;
		}

		if ( function_exists( 'bs_languages_enabled' ) && ! bs_languages_enabled() ) {
			return false;
		}

		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;

		return null !== $screen && $this->post_type() === $screen->post_type;
	}

	/**
	 * Check if a language code is valid (exists in enabled languages).
	 */
	protected function is_valid_iso2( string $iso2 ): bool {
		return null !== bs_get_language_manager()->get_by_iso2( $iso2 );
	}
}
