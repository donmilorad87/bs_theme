<?php
/**
 * Blog rendering and query logic.
 *
 * Public API used by the blog-filter block, the page-blog template,
 * and `template-parts/content*.php`. All methods are static; this class
 * carries no instance state. Backward-compatible procedural wrappers
 * live in `functions-blog.php`.
 *
 * @package BlazingSun
 */

namespace BlazingSun\Template;

use WP_Query;

class Blog {

	/** Maximum posts rendered per page (hard cap to bound work). */
	public const MAX_PER_PAGE = 50;

	/** Maximum posts iterated when collecting filter post IDs. */
	public const FILTER_POST_CAP = 2000;

	/** Maximum cards rendered in a single grid render. */
	public const MAX_CARDS_PER_RENDER = 200;

	/** Maximum child terms fetched when expanding a language category. */
	public const MAX_CATEGORY_CHILDREN = 500;

	/**
	 * Whether blog features (posts, archives, comments) are enabled.
	 */
	public static function enabled(): bool {
		return bs_normalize_boolean( get_theme_mod( 'bs_blog_enabled', true ) );
	}

	/**
	 * Whether blog comments are disabled.
	 */
	public static function comments_disabled(): bool {
		if ( ! self::enabled() ) {
			return true;
		}
		return bs_normalize_boolean( get_theme_mod( 'bs_blog_comments_disabled', false ), false );
	}

	/**
	 * Whether blog comments are enabled.
	 */
	public static function comments_enabled(): bool {
		return ! self::comments_disabled();
	}

	/**
	 * Resolve current language ISO2 for blog filtering.
	 */
	public static function current_language_iso2(): string {
		if ( function_exists( 'bs_languages_enabled' ) && ! bs_languages_enabled() ) {
			return '';
		}

		$lang = '';

		if ( function_exists( 'get_queried_object_id' ) ) {
			$page_id = (int) get_queried_object_id();
			if ( $page_id > 0 ) {
				$page_lang = get_post_meta( $page_id, 'bs_language', true );
				if ( is_string( $page_lang ) && '' !== $page_lang ) {
					$lang = $page_lang;
				}
			}
		}

		if ( '' === $lang && function_exists( 'bs_get_current_language' ) ) {
			$lang = bs_get_current_language();
		}

		return sanitize_key( (string) $lang );
	}

	/**
	 * Native language name for a given ISO2 code.
	 */
	public static function language_native_name( string $lang ): string {
		$lang = sanitize_key( $lang );
		if ( '' === $lang ) {
			return '';
		}

		if ( function_exists( 'bs_get_language_manager' ) ) {
			$mgr      = bs_get_language_manager();
			$lang_obj = $mgr->get_by_iso2( $lang );
			if ( is_array( $lang_obj ) && ! empty( $lang_obj['native_name'] ) ) {
				return (string) $lang_obj['native_name'];
			}
		}

		return $lang;
	}

	/**
	 * Category IDs representing the language (parent + descendants).
	 *
	 * @return array<int, int>
	 */
	public static function language_category_ids( string $lang ): array {
		if ( '' === $lang || ! taxonomy_exists( 'category' ) ) {
			return array();
		}

		$native = self::language_native_name( $lang );
		$slugs  = array_values( array_unique( array_filter( array( $lang, sanitize_title( $native ) ) ) ) );

		$term = null;
		foreach ( $slugs as $slug ) {
			$term = get_term_by( 'slug', $slug, 'category' );
			if ( $term && ! is_wp_error( $term ) ) {
				break;
			}
		}

		if ( ! $term ) {
			$names = array_values( array_unique( array_filter( array( $native, strtoupper( $lang ), ucfirst( $lang ) ) ) ) );
			foreach ( $names as $name ) {
				$term = get_term_by( 'name', $name, 'category' );
				if ( $term && ! is_wp_error( $term ) ) {
					break;
				}
			}
		}

		if ( ! $term || is_wp_error( $term ) ) {
			return array();
		}

		$parent_id = (int) $term->term_id;
		$ids       = array( $parent_id );

		$children = get_terms(
			array(
				'taxonomy'   => 'category',
				'child_of'   => $parent_id,
				'hide_empty' => false,
				'fields'     => 'ids',
				'number'     => self::MAX_CATEGORY_CHILDREN,
			)
		);

		if ( is_array( $children ) ) {
			foreach ( $children as $child_id ) {
				$ids[] = (int) $child_id;
			}
		}

		return array_values( array_unique( array_filter( $ids ) ) );
	}

	/**
	 * Tag ID representing the language.
	 */
	public static function language_tag_id( string $lang ): int {
		if ( '' === $lang || ! taxonomy_exists( 'post_tag' ) ) {
			return 0;
		}

		$native = self::language_native_name( $lang );
		$slugs  = array_values( array_unique( array_filter( array( $lang, sanitize_title( $native ) ) ) ) );

		$term = null;
		foreach ( $slugs as $slug ) {
			$term = get_term_by( 'slug', $slug, 'post_tag' );
			if ( $term && ! is_wp_error( $term ) ) {
				break;
			}
		}

		if ( ! $term ) {
			$names = array_values( array_unique( array_filter( array( strtoupper( $lang ), ucfirst( $lang ), $lang, $native ) ) ) );
			foreach ( $names as $name ) {
				$term = get_term_by( 'name', $name, 'post_tag' );
				if ( $term && ! is_wp_error( $term ) ) {
					break;
				}
			}
		}

		return ( $term && ! is_wp_error( $term ) ) ? (int) $term->term_id : 0;
	}

	/**
	 * Build language marker tax_query (category/tag).
	 *
	 * @return array<int|string, mixed>
	 */
	public static function build_language_tax_query( string $lang ): array {
		$clauses = array();
		$cat_ids = self::language_category_ids( $lang );
		$tag_id  = self::language_tag_id( $lang );

		if ( ! empty( $cat_ids ) ) {
			$clauses[] = array(
				'taxonomy'         => 'category',
				'field'            => 'term_id',
				'terms'            => $cat_ids,
				'include_children' => false,
			);
		}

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

		$tax_query = array( 'relation' => 'OR' );
		foreach ( $clauses as $clause ) {
			$tax_query[] = $clause;
		}
		return $tax_query;
	}

	/**
	 * Normalize term IDs to a unique, positive list.
	 *
	 * @param array<int, mixed> $ids
	 * @return array<int, int>
	 */
	public static function normalize_term_ids( array $ids ): array {
		$clean = array();
		foreach ( $ids as $id ) {
			$val = absint( $id );
			if ( $val > 0 ) {
				$clean[] = $val;
			}
		}
		return array_values( array_unique( $clean ) );
	}

	/**
	 * Build a WP_Query for blog posts with filters.
	 *
	 * @param array<int, int> $category_ids
	 * @param array<int, int> $tag_ids
	 */
	public static function get_posts_query( string $lang, int $fixed_category_id, array $category_ids, array $tag_ids, int $per_page, int $page ): WP_Query {
		$per_page          = max( 1, min( self::MAX_PER_PAGE, $per_page ) );
		$page              = max( 1, $page );
		$category_ids      = self::normalize_term_ids( $category_ids );
		$tag_ids           = self::normalize_term_ids( $tag_ids );
		$fixed_category_id = absint( $fixed_category_id );
		$lang              = sanitize_key( $lang );

		$tax_query = array();
		$lang_tax  = self::build_language_tax_query( $lang );
		if ( ! empty( $lang_tax ) ) {
			$tax_query[] = $lang_tax;
		}

		if ( $fixed_category_id > 0 ) {
			$tax_query[] = array(
				'taxonomy'         => 'category',
				'field'            => 'term_id',
				'terms'            => array( $fixed_category_id ),
				'include_children' => true,
			);
		} elseif ( ! empty( $category_ids ) ) {
			$tax_query[] = array(
				'taxonomy'         => 'category',
				'field'            => 'term_id',
				'terms'            => $category_ids,
				'include_children' => true,
			);
		}

		if ( ! empty( $tag_ids ) ) {
			$tax_query[] = array(
				'taxonomy'         => 'post_tag',
				'field'            => 'term_id',
				'terms'            => $tag_ids,
				'include_children' => false,
			);
		}

		if ( count( $tax_query ) > 1 ) {
			$tax_query = array_merge( array( 'relation' => 'AND' ), $tax_query );
		}

		$args = array(
			'post_type'           => 'post',
			'post_status'         => 'publish',
			'posts_per_page'      => $per_page,
			'paged'               => $page,
			'ignore_sticky_posts' => true,
			'orderby'             => 'date',
			'order'               => 'DESC',
		);
		if ( ! empty( $tax_query ) ) {
			$args['tax_query'] = $tax_query;
		}

		return new WP_Query( $args );
	}

	/**
	 * Get post IDs for populating filter options.
	 *
	 * @return array<int, int>
	 */
	public static function filter_post_ids( string $lang, int $fixed_category_id ): array {
		$lang              = sanitize_key( $lang );
		$fixed_category_id = absint( $fixed_category_id );

		$tax_query = array();
		$lang_tax  = self::build_language_tax_query( $lang );
		if ( ! empty( $lang_tax ) ) {
			$tax_query[] = $lang_tax;
		}
		if ( $fixed_category_id > 0 ) {
			$tax_query[] = array(
				'taxonomy'         => 'category',
				'field'            => 'term_id',
				'terms'            => array( $fixed_category_id ),
				'include_children' => true,
			);
		}
		if ( count( $tax_query ) > 1 ) {
			$tax_query = array_merge( array( 'relation' => 'AND' ), $tax_query );
		}

		$args = array(
			'post_type'              => 'post',
			'post_status'            => 'publish',
			'posts_per_page'         => self::FILTER_POST_CAP,
			'orderby'                => 'date',
			'order'                  => 'DESC',
			'fields'                 => 'ids',
			'no_found_rows'          => true,
			'update_post_meta_cache' => false,
			'update_post_term_cache' => false,
		);
		if ( ! empty( $tax_query ) ) {
			$args['tax_query'] = $tax_query;
		}

		$ids = get_posts( $args );
		if ( ! is_array( $ids ) ) {
			return array();
		}
		return array_values( array_unique( array_map( 'absint', $ids ) ) );
	}

	/**
	 * Render blog posts as a card grid.
	 */
	public static function render_posts_html( WP_Query $query ): string {
		if ( ! $query->have_posts() ) {
			return '<div class="bs-blog-filter__empty">' . esc_html__( 'No posts found.', 'blazing-sun' ) . '</div>';
		}

		ob_start();
		?>
		<div class="bs-blog-filter__grid">
			<?php
			$count = 0;
			while ( $query->have_posts() ) :
				$query->the_post();
				if ( $count >= self::MAX_CARDS_PER_RENDER ) {
					break;
				}
				++$count;
				$post_id   = get_the_ID();
				$title     = get_the_title();
				$permalink = get_permalink();
				$date      = get_the_date();
				$excerpt   = get_the_excerpt();
				if ( '' === $excerpt ) {
					$excerpt = wp_trim_words( wp_strip_all_tags( get_the_content( '' ) ), 22, '…' );
				}
				$thumb_url = get_the_post_thumbnail_url( $post_id, 'medium_large' );
				?>
				<article class="bs-blog-card">
					<a class="bs-blog-card__link" href="<?php echo esc_url( $permalink ); ?>">
						<div class="bs-blog-card__media">
							<?php if ( $thumb_url ) : ?>
								<img src="<?php echo esc_url( $thumb_url ); ?>" alt="<?php echo esc_attr( $title ); ?>" loading="lazy">
							<?php else : ?>
								<div class="bs-blog-card__placeholder"></div>
							<?php endif; ?>
						</div>
						<div class="bs-blog-card__body">
							<div class="bs-blog-card__meta"><?php echo esc_html( $date ); ?></div>
							<h3 class="bs-blog-card__title"><?php echo esc_html( $title ); ?></h3>
							<?php if ( $excerpt ) : ?>
								<p class="bs-blog-card__excerpt"><?php echo esc_html( $excerpt ); ?></p>
							<?php endif; ?>
						</div>
					</a>
				</article>
			<?php endwhile; ?>
		</div>
		<?php
		wp_reset_postdata();
		return (string) ob_get_clean();
	}

	/**
	 * Render pagination HTML for blog filters.
	 */
	public static function render_pagination_html( int $current, int $total ): string {
		$current = max( 1, $current );
		$total   = max( 1, $total );

		if ( $total <= 1 ) {
			return '';
		}

		$start = 1;
		$end   = $total;

		if ( $total > 5 ) {
			if ( $current <= 2 ) {
				$start = 1;
				$end   = 5;
			} elseif ( $current >= $total - 1 ) {
				$start = max( 1, $total - 4 );
				$end   = $total;
			} else {
				$start = max( 1, $current - 2 );
				$end   = min( $total, $current + 2 );
			}
		}

		$html  = '<div class="bs-blog-pagination" data-current="' . esc_attr( $current ) . '" data-total="' . esc_attr( $total ) . '">';
		$html .= '<button type="button" class="bs-blog-page bs-blog-page--first" data-page="first"' . ( 1 === $current ? ' disabled' : '' ) . '>' . esc_html__( 'First', 'blazing-sun' ) . '</button>';
		$html .= '<button type="button" class="bs-blog-page bs-blog-page--prev" data-page="prev"' . ( 1 === $current ? ' disabled' : '' ) . '>' . esc_html__( 'Prev', 'blazing-sun' ) . '</button>';
		$html .= '<div class="bs-blog-page-list">';

		for ( $i = $start; $i <= $end; $i++ ) {
			$active = ( $i === $current ) ? ' is-active' : '';
			$html  .= '<button type="button" class="bs-blog-page' . $active . '" data-page="' . esc_attr( $i ) . '">' . esc_html( (string) $i ) . '</button>';
		}

		$html .= '</div>';
		$html .= '<button type="button" class="bs-blog-page bs-blog-page--next" data-page="next"' . ( $current >= $total ? ' disabled' : '' ) . '>' . esc_html__( 'Next', 'blazing-sun' ) . '</button>';
		$html .= '<button type="button" class="bs-blog-page bs-blog-page--last" data-page="last"' . ( $current >= $total ? ' disabled' : '' ) . '>' . esc_html__( 'Last', 'blazing-sun' ) . '</button>';
		$html .= '<div class="bs-blog-page-jump">';
		$html .= '<label class="bs-blog-page-jump__label">' . esc_html__( 'Go to page', 'blazing-sun' ) . '</label>';
		$html .= '<input type="number" class="bs-blog-page-jump__input" min="1" max="' . esc_attr( $total ) . '" value="' . esc_attr( $current ) . '">';
		$html .= '<button type="button" class="bs-blog-page bs-blog-page--jump" data-page="jump">' . esc_html__( 'Go', 'blazing-sun' ) . '</button>';
		$html .= '</div>';
		$html .= '</div>';

		return $html;
	}

	/**
	 * Render the blog filter block markup.
	 *
	 * @param array{per_page?: int, fixed_category_id?: int, show_categories?: bool} $args
	 */
	public static function render_block( array $args ): string {
		$per_page = isset( $args['per_page'] ) ? absint( $args['per_page'] ) : 16;
		if ( $per_page < 1 ) {
			$per_page = 16;
		}
		$fixed_category_id = isset( $args['fixed_category_id'] ) ? absint( $args['fixed_category_id'] ) : 0;
		$show_categories   = isset( $args['show_categories'] ) ? (bool) $args['show_categories'] : true;

		if ( ! self::enabled() ) {
			ob_start();
			get_template_part( 'template-parts/content', 'blog-disabled' );
			return (string) ob_get_clean();
		}

		$lang     = self::current_language_iso2();
		$block_id = 'bs-blog-' . wp_generate_uuid4();
		$rest_url = function_exists( 'rest_url' ) ? rest_url( 'blazing-sun/v1/blog-query' ) : '';

		$category_terms = array();
		if ( $show_categories ) {
			$lang_cat_ids = self::language_category_ids( $lang );
			$parent_id    = ! empty( $lang_cat_ids ) ? (int) $lang_cat_ids[0] : 0;

			if ( $parent_id > 0 ) {
				$category_terms = get_terms(
					array(
						'taxonomy'   => 'category',
						'child_of'   => $parent_id,
						'hide_empty' => true,
						'number'     => 200,
						'orderby'    => 'name',
						'order'      => 'ASC',
					)
				);
				if ( empty( $category_terms ) ) {
					$parent_term = get_term( $parent_id, 'category' );
					if ( $parent_term && ! is_wp_error( $parent_term ) && $parent_term->count > 0 ) {
						$category_terms = array( $parent_term );
					}
				}
			} else {
				$category_terms = get_terms(
					array(
						'taxonomy'   => 'category',
						'hide_empty' => true,
						'number'     => 200,
						'orderby'    => 'name',
						'order'      => 'ASC',
					)
				);
			}

			if ( ! empty( $category_terms ) && ! is_wp_error( $category_terms ) ) {
				$native_name = self::language_native_name( $lang );
				if ( '' !== $native_name ) {
					$native_lower   = function_exists( 'mb_strtolower' ) ? mb_strtolower( $native_name ) : strtolower( $native_name );
					$category_terms = array_values(
						array_filter(
							$category_terms,
							static function ( $term ) use ( $native_lower ) {
								if ( ! ( $term instanceof \WP_Term ) ) {
									return false;
								}
								$name = is_string( $term->name ) ? $term->name : '';
								if ( '' === $name ) {
									return true;
								}
								$name_lower = function_exists( 'mb_strtolower' ) ? mb_strtolower( $name ) : strtolower( $name );
								return $name_lower !== $native_lower;
							}
						)
					);
				}
			}
		}

		$tag_terms = array();
		$post_ids  = self::filter_post_ids( $lang, $fixed_category_id );
		if ( ! empty( $post_ids ) ) {
			$tag_terms = get_terms(
				array(
					'taxonomy'   => 'post_tag',
					'hide_empty' => true,
					'object_ids' => $post_ids,
					'number'     => 200,
					'orderby'    => 'name',
					'order'      => 'ASC',
				)
			);

			$lang_tag_id = self::language_tag_id( $lang );
			if ( $lang_tag_id > 0 && is_array( $tag_terms ) ) {
				$tag_terms = array_values(
					array_filter(
						$tag_terms,
						static function ( $term ) use ( $lang_tag_id ) {
							return (int) $term->term_id !== $lang_tag_id;
						}
					)
				);
			}
		}

		$current_page = 1;
		if ( function_exists( 'get_query_var' ) ) {
			$current_page = max( 1, (int) get_query_var( 'paged', 0 ), (int) get_query_var( 'page', 0 ) );
		}

		$query           = self::get_posts_query( $lang, $fixed_category_id, array(), array(), $per_page, $current_page );
		$posts_html      = self::render_posts_html( $query );
		$pagination_html = self::render_pagination_html( $current_page, (int) $query->max_num_pages );

		ob_start();
		?>
		<div class="bs-blog-filter" id="<?php echo esc_attr( $block_id ); ?>"
			data-wp-interactive="blazing-sun/blog"
			<?php
			// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- core helper returns a complete, already escaped data-wp-context attribute.
			echo wp_interactivity_data_wp_context(
				array(
					'restUrl'       => esc_url_raw( $rest_url ),
					'perPage'       => $per_page,
					'lang'          => $lang,
					'fixedCategory' => $fixed_category_id,
					'loading'       => false,
					'errorText'     => __( 'Unable to load posts.', 'blazing-sun' ),
				)
			);
			?>
			data-wp-class--bs-blog-filter--loading="context.loading"
			data-wp-on--change="actions.filter">
			<div class="bs-blog-filter__layout">
				<aside class="bs-blog-filter__sidebar">
					<div class="bs-blog-filter__title"><?php echo esc_html( bs_translate( 'FILTER_POST' ) ); ?></div>

					<?php if ( ! $show_categories ) : ?>
						<?php
						$fixed_term = ( $fixed_category_id > 0 ) ? get_term( $fixed_category_id, 'category' ) : null;
						if ( $fixed_term && ! is_wp_error( $fixed_term ) ) :
							?>
							<div class="bs-blog-filter__group">
								<div class="bs-blog-filter__group-title"><?php esc_html_e( 'Category', 'blazing-sun' ); ?></div>
								<div class="bs-blog-filter__option">
									<span><?php echo esc_html( $fixed_term->name ); ?></span>
									<em><?php echo esc_html( (string) $fixed_term->count ); ?></em>
								</div>
							</div>
						<?php endif; ?>
					<?php endif; ?>

					<?php if ( $show_categories ) : ?>
						<div class="bs-blog-filter__group">
							<div class="bs-blog-filter__group-title"><?php esc_html_e( 'Categories', 'blazing-sun' ); ?></div>
							<div class="bs-blog-filter__options" data-filter-group="categories">
								<?php if ( empty( $category_terms ) || is_wp_error( $category_terms ) ) : ?>
									<div class="bs-blog-filter__empty"><?php esc_html_e( 'No categories found.', 'blazing-sun' ); ?></div>
								<?php else : ?>
									<?php foreach ( $category_terms as $term ) : ?>
										<label class="bs-blog-filter__option">
											<input type="checkbox" value="<?php echo esc_attr( $term->term_id ); ?>" data-tax="category">
											<span><?php echo esc_html( $term->name ); ?></span>
											<em><?php echo esc_html( (string) $term->count ); ?></em>
										</label>
									<?php endforeach; ?>
								<?php endif; ?>
							</div>
						</div>
					<?php endif; ?>

					<div class="bs-blog-filter__group">
						<div class="bs-blog-filter__group-title"><?php esc_html_e( 'Tags', 'blazing-sun' ); ?></div>
						<div class="bs-blog-filter__options" data-filter-group="tags">
							<?php if ( empty( $tag_terms ) || is_wp_error( $tag_terms ) ) : ?>
								<div class="bs-blog-filter__empty"><?php esc_html_e( 'No tags found.', 'blazing-sun' ); ?></div>
							<?php else : ?>
								<?php foreach ( $tag_terms as $term ) : ?>
									<label class="bs-blog-filter__option">
										<input type="checkbox" value="<?php echo esc_attr( $term->term_id ); ?>" data-tax="tag">
										<span><?php echo esc_html( $term->name ); ?></span>
										<em><?php echo esc_html( (string) $term->count ); ?></em>
									</label>
								<?php endforeach; ?>
							<?php endif; ?>
						</div>
					</div>

					<button type="button" class="bs-blog-filter__clear" data-wp-on--click="actions.clear"><?php esc_html_e( 'Clear Filters', 'blazing-sun' ); ?></button>
				</aside>

				<div class="bs-blog-filter__content">
					<div class="bs-blog-filter__results" data-results>
						<?php bs_safe_html( $posts_html ); ?>
					</div>
					<div class="bs-blog-filter__pagination" data-pagination data-wp-on--click="actions.paginate" data-wp-on--keydown="actions.paginate">
						<?php bs_safe_html( $pagination_html ); ?>
					</div>
				</div>
			</div>
		</div>
		<?php
		return (string) ob_get_clean();
	}
}
