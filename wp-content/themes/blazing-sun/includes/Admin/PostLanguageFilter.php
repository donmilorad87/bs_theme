<?php
/**
 * Post Language Filter — admin list-table dropdown.
 *
 * Filters posts by language taxonomy (categories + tags).
 * Supports a "No Language" option for untagged posts and
 * defaults to the site's default language when no filter is set.
 *
 * @package BlazingSun\Admin
 */

namespace BlazingSun\Admin;

class PostLanguageFilter extends AbstractLanguageFilter {

	private const NO_LANGUAGE    = 'none';
	private const COUNT_STATUSES = array( 'publish', 'draft', 'pending', 'private' );

	protected function post_type(): string {
		return 'post';
	}

	protected function css_handle(): string {
		return 'bs-post-language-filter';
	}

	protected function css_path(): string {
		return 'assets/admin/css/page-language-filter.css';
	}

	/* ------------------------------------------------------------------
	 * Dropdown — adds "No Language" option + default language selection
	 * ---------------------------------------------------------------- */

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
		$selected = $this->get_selected_iso2( $languages );

		$options = sprintf( '<option value="">%s</option>', esc_html__( 'All Languages', 'blazing-sun' ) );

		$count = 0;
		for ( $i = 0, $len = count( $languages ); $i < $len && $count < static::MAX_LANGUAGES; $i++ ) {
			$lang = $languages[ $i ];
			$iso2 = isset( $lang['iso2'] ) ? (string) $lang['iso2'] : '';
			$name = isset( $lang['native_name'] ) ? (string) $lang['native_name'] : '';

			if ( '' === $iso2 || '' === $name ) {
				continue;
			}

			++$count;
			$total = isset( $counts[ $iso2 ] ) ? (int) $counts[ $iso2 ] : 0;

			$options .= sprintf(
				'<option value="%s"%s>%s (%d)</option>',
				esc_attr( $iso2 ),
				selected( $selected, $iso2, false ),
				esc_html( $name ),
				$total
			);
		}

		$no_lang_count = isset( $counts[ self::NO_LANGUAGE ] ) ? (int) $counts[ self::NO_LANGUAGE ] : 0;
		$options      .= sprintf(
			'<option value="%s"%s>%s (%d)</option>',
			esc_attr( self::NO_LANGUAGE ),
			selected( $selected, self::NO_LANGUAGE, false ),
			esc_html__( 'No Language', 'blazing-sun' ),
			$no_lang_count
		);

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

	/* ------------------------------------------------------------------
	 * Query filter — handles default language + "No Language"
	 * ---------------------------------------------------------------- */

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

		$languages = bs_get_language_manager()->get_enabled();
		$iso2      = $this->get_selected_iso2( $languages );

		if ( '' === $iso2 ) {
			return;
		}

		if ( self::NO_LANGUAGE === $iso2 ) {
			$tax_query = $this->build_no_language_tax_query( $languages );
			if ( ! empty( $tax_query ) ) {
				$query->set( 'tax_query', $tax_query );
			}
			return;
		}

		if ( ! $this->is_valid_iso2( $iso2 ) ) {
			return;
		}

		$this->apply_filter( $query, $iso2 );
	}

	/* ------------------------------------------------------------------
	 * Abstract implementations
	 * ---------------------------------------------------------------- */

	protected function count_by_language(): array {
		$languages = bs_get_language_manager()->get_enabled();
		$counts    = array();

		for ( $i = 0, $len = count( $languages ); $i < $len && $i < static::MAX_LANGUAGES; $i++ ) {
			$iso2   = isset( $languages[ $i ]['iso2'] ) ? (string) $languages[ $i ]['iso2'] : '';
			$native = isset( $languages[ $i ]['native_name'] ) ? (string) $languages[ $i ]['native_name'] : '';

			$counts[ $iso2 ] = $this->count_posts_for_language( $iso2, $native );
		}

		$counts[ self::NO_LANGUAGE ] = $this->count_posts_without_language( $languages );

		return $counts;
	}

	protected function apply_filter( \WP_Query $query, string $iso2 ): void {
		$lang        = bs_get_language_manager()->get_by_iso2( $iso2 );
		$native_name = is_array( $lang ) && isset( $lang['native_name'] )
			? (string) $lang['native_name']
			: '';

		$tax_query = $this->build_language_tax_query( $iso2, $native_name );

		if ( ! empty( $tax_query ) ) {
			$query->set( 'tax_query', $tax_query );
		}
	}

	/* ------------------------------------------------------------------
	 * Selection helpers
	 * ---------------------------------------------------------------- */

	/**
	 * Get the selected iso2 from the request, defaulting to the site default.
	 *
	 * @param array $languages Enabled languages.
	 * @return string iso2, 'none', or '' (show all).
	 */
	private function get_selected_iso2( array $languages ): string {
		if ( array_key_exists( static::QUERY_PARAM, $_GET ) ) {
			return sanitize_text_field( wp_unslash( $_GET[ static::QUERY_PARAM ] ) );
		}

		return $this->get_default_iso2( $languages );
	}

	/**
	 * Get default language iso2.
	 *
	 * @param array $languages Enabled languages.
	 * @return string
	 */
	private function get_default_iso2( array $languages ): string {
		$default = bs_get_language_manager()->get_default();
		$iso2    = is_array( $default ) && ! empty( $default['iso2'] )
			? sanitize_key( (string) $default['iso2'] )
			: '';

		if ( '' !== $iso2 ) {
			for ( $i = 0, $len = count( $languages ); $i < $len; $i++ ) {
				if ( isset( $languages[ $i ]['iso2'] ) && $languages[ $i ]['iso2'] === $iso2 ) {
					return $iso2;
				}
			}
		}

		if ( ! empty( $languages ) && isset( $languages[0]['iso2'] ) ) {
			return sanitize_key( (string) $languages[0]['iso2'] );
		}

		return '';
	}

	/* ------------------------------------------------------------------
	 * Counting
	 * ---------------------------------------------------------------- */

	private function count_posts_for_language( string $iso2, string $native_name ): int {
		if ( '' === $iso2 || '' === $native_name ) {
			return 0;
		}

		$tax_query = $this->build_language_tax_query( $iso2, $native_name );

		if ( empty( $tax_query ) ) {
			return 0;
		}

		$q = new \WP_Query(
			array(
				'post_type'      => $this->post_type(),
				'post_status'    => self::COUNT_STATUSES,
				'fields'         => 'ids',
				'posts_per_page' => 1,
				'no_found_rows'  => false,
				'tax_query'      => $tax_query,
			)
		);

		return (int) $q->found_posts;
	}

	private function count_posts_without_language( array $languages ): int {
		$tax_query = $this->build_no_language_tax_query( $languages );

		if ( empty( $tax_query ) ) {
			return $this->count_all_posts();
		}

		$q = new \WP_Query(
			array(
				'post_type'      => $this->post_type(),
				'post_status'    => self::COUNT_STATUSES,
				'fields'         => 'ids',
				'posts_per_page' => 1,
				'no_found_rows'  => false,
				'tax_query'      => $tax_query,
			)
		);

		return (int) $q->found_posts;
	}

	private function count_all_posts(): int {
		$q = new \WP_Query(
			array(
				'post_type'      => $this->post_type(),
				'post_status'    => self::COUNT_STATUSES,
				'fields'         => 'ids',
				'posts_per_page' => 1,
				'no_found_rows'  => false,
			)
		);

		return (int) $q->found_posts;
	}

	/* ------------------------------------------------------------------
	 * Taxonomy query builders
	 * ---------------------------------------------------------------- */

	private function build_language_tax_query( string $iso2, string $native_name ): array {
		$clauses = array();

		$category_ids = $this->get_language_category_ids( $native_name );
		if ( ! empty( $category_ids ) ) {
			$clauses[] = array(
				'taxonomy'         => 'category',
				'field'            => 'term_id',
				'terms'            => $category_ids,
				'include_children' => false,
			);
		}

		$tag_id = $this->get_language_tag_id( $iso2 );
		if ( $tag_id > 0 ) {
			$clauses[] = array(
				'taxonomy'         => 'post_tag',
				'field'            => 'term_id',
				'terms'            => array( $tag_id ),
				'include_children' => false,
			);
		}

		if ( empty( $clauses ) ) {
			return array();
		}

		if ( 1 === count( $clauses ) ) {
			return array( $clauses[0] );
		}

		return array_merge( array( 'relation' => 'OR' ), $clauses );
	}

	private function build_no_language_tax_query( array $languages ): array {
		$category_ids = $this->collect_all_language_category_ids( $languages );
		$tag_ids      = $this->collect_all_language_tag_ids( $languages );
		$clauses      = array();

		if ( ! empty( $category_ids ) ) {
			$clauses[] = array(
				'taxonomy'         => 'category',
				'field'            => 'term_id',
				'terms'            => $category_ids,
				'operator'         => 'NOT IN',
				'include_children' => false,
			);
		}

		if ( ! empty( $tag_ids ) ) {
			$clauses[] = array(
				'taxonomy'         => 'post_tag',
				'field'            => 'term_id',
				'terms'            => $tag_ids,
				'operator'         => 'NOT IN',
				'include_children' => false,
			);
		}

		if ( empty( $clauses ) ) {
			return array();
		}

		if ( 1 === count( $clauses ) ) {
			return array( $clauses[0] );
		}

		return array_merge( array( 'relation' => 'AND' ), $clauses );
	}

	/* ------------------------------------------------------------------
	 * Term lookups
	 * ---------------------------------------------------------------- */

	private function get_language_category_ids( string $native_name ): array {
		if ( '' === $native_name ) {
			return array();
		}

		$slug = sanitize_title( $native_name );
		if ( '' === $slug ) {
			return array();
		}

		$term = get_term_by( 'slug', $slug, 'category' );
		if ( ! $term instanceof \WP_Term ) {
			return array();
		}

		$ids      = array( (int) $term->term_id );
		$children = get_term_children( $term->term_id, 'category' );

		if ( is_array( $children ) ) {
			for ( $i = 0, $len = count( $children ); $i < $len; $i++ ) {
				$ids[] = (int) $children[ $i ];
			}
		}

		return array_values( array_unique( array_filter( $ids ) ) );
	}

	private function get_language_tag_id( string $iso2 ): int {
		if ( '' === $iso2 ) {
			return 0;
		}

		$term = get_term_by( 'slug', sanitize_key( $iso2 ), 'post_tag' );

		return ( $term instanceof \WP_Term ) ? (int) $term->term_id : 0;
	}

	private function collect_all_language_category_ids( array $languages ): array {
		$ids = array();

		for ( $i = 0, $len = count( $languages ); $i < $len && $i < static::MAX_LANGUAGES; $i++ ) {
			$native = isset( $languages[ $i ]['native_name'] ) ? (string) $languages[ $i ]['native_name'] : '';

			if ( '' !== $native ) {
				$ids = array_merge( $ids, $this->get_language_category_ids( $native ) );
			}
		}

		return array_values( array_unique( array_filter( $ids ) ) );
	}

	private function collect_all_language_tag_ids( array $languages ): array {
		$ids = array();

		for ( $i = 0, $len = count( $languages ); $i < $len && $i < static::MAX_LANGUAGES; $i++ ) {
			$iso2   = isset( $languages[ $i ]['iso2'] ) ? (string) $languages[ $i ]['iso2'] : '';
			$tag_id = $this->get_language_tag_id( $iso2 );

			if ( $tag_id > 0 ) {
				$ids[] = $tag_id;
			}
		}

		return array_values( array_unique( array_filter( $ids ) ) );
	}
}
