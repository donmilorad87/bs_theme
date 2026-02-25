<?php
/**
 * Blog — global wrapper functions.
 *
 * @package BS_Custom
 */

/**
 * Check if blog features (posts, archives, comments) are enabled.
 *
 * @return bool
 */
function bs_blog_enabled(): bool {
    $enabled = get_theme_mod( 'bs_blog_enabled', true );

    if ( is_string( $enabled ) ) {
        $normalized = strtolower( $enabled );
        if ( '0' === $enabled || 'off' === $normalized || 'false' === $normalized ) {
            return false;
        }
    }

    return ! empty( $enabled );
}

/**
 * Check if blog comments should be disabled.
 *
 * @return bool
 */
function bs_blog_comments_disabled(): bool {
    if ( ! function_exists( 'bs_blog_enabled' ) || ! bs_blog_enabled() ) {
        return true;
    }

    $disabled = get_theme_mod( 'bs_blog_comments_disabled', false );

    if ( is_string( $disabled ) ) {
        $normalized = strtolower( $disabled );
        if ( '1' === $disabled || 'on' === $normalized || 'true' === $normalized ) {
            return true;
        }
        if ( '0' === $disabled || 'off' === $normalized || 'false' === $normalized ) {
            return false;
        }
    }

    return ! empty( $disabled );
}

/**
 * Check if blog comments are enabled.
 *
 * @return bool
 */
function bs_blog_comments_enabled(): bool {
    return ! bs_blog_comments_disabled();
}

/**
 * Resolve the current language ISO2 code for blog filtering.
 *
 * @return string
 */
function bs_blog_get_current_language_iso2(): string {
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
 * Get the native language name for a given ISO2 code.
 *
 * @param string $lang ISO2 language code.
 * @return string
 */
function bs_blog_get_language_native_name( string $lang ): string {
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
 * Get category IDs representing the language (parent + descendants).
 *
 * @param string $lang ISO2 language code.
 * @return array<int, int>
 */
function bs_blog_get_language_category_ids( string $lang ): array {
    if ( '' === $lang || ! taxonomy_exists( 'category' ) ) {
        return array();
    }

    $native = bs_blog_get_language_native_name( $lang );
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

    $children = get_terms( array(
        'taxonomy'   => 'category',
        'child_of'   => $parent_id,
        'hide_empty' => false,
        'fields'     => 'ids',
        'number'     => 500,
    ) );

    if ( is_array( $children ) ) {
        foreach ( $children as $child_id ) {
            $ids[] = (int) $child_id;
        }
    }

    return array_values( array_unique( array_filter( $ids ) ) );
}

/**
 * Get tag ID representing the language.
 *
 * @param string $lang ISO2 language code.
 * @return int
 */
function bs_blog_get_language_tag_id( string $lang ): int {
    if ( '' === $lang || ! taxonomy_exists( 'post_tag' ) ) {
        return 0;
    }

    $native = bs_blog_get_language_native_name( $lang );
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
 * @param string $lang ISO2 language code.
 * @return array
 */
function bs_blog_build_language_tax_query( string $lang ): array {
    $clauses = array();
    $cat_ids = bs_blog_get_language_category_ids( $lang );
    $tag_id  = bs_blog_get_language_tag_id( $lang );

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

    if ( count( $clauses ) === 1 ) {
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
 * @param array $ids Raw IDs.
 * @return array<int, int>
 */
function bs_blog_normalize_term_ids( array $ids ): array {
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
 * @param string $lang ISO2 language code.
 * @param int    $fixed_category_id Fixed category ID (0 for none).
 * @param array  $category_ids Selected category IDs.
 * @param array  $tag_ids Selected tag IDs.
 * @param int    $per_page Posts per page.
 * @param int    $page Current page.
 * @return WP_Query
 */
function bs_blog_get_posts_query( string $lang, int $fixed_category_id, array $category_ids, array $tag_ids, int $per_page, int $page ): WP_Query {
    $per_page = max( 1, min( 50, $per_page ) );
    $page     = max( 1, $page );

    $category_ids = bs_blog_normalize_term_ids( $category_ids );
    $tag_ids      = bs_blog_normalize_term_ids( $tag_ids );
    $fixed_category_id = absint( $fixed_category_id );

    $tax_query = array();
    $lang = sanitize_key( $lang );

    $lang_tax = bs_blog_build_language_tax_query( $lang );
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
 * @param string $lang ISO2 language code.
 * @param int    $fixed_category_id Fixed category ID.
 * @return array<int, int>
 */
function bs_blog_get_filter_post_ids( string $lang, int $fixed_category_id ): array {
    $lang = sanitize_key( $lang );
    $fixed_category_id = absint( $fixed_category_id );

    $tax_query = array();
    $lang_tax = bs_blog_build_language_tax_query( $lang );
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
        'posts_per_page'         => 2000,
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
 * Render blog posts as card grid HTML.
 *
 * @param WP_Query $query Posts query.
 * @return string
 */
function bs_blog_render_posts_html( WP_Query $query ): string {
    if ( ! $query->have_posts() ) {
        return '<div class="ct-blog-filter__empty">' . esc_html__( 'No posts found.', 'ct-custom' ) . '</div>';
    }

    ob_start();
    ?>
    <div class="ct-blog-filter__grid">
        <?php
        $count = 0;
        while ( $query->have_posts() ) :
            $query->the_post();
            if ( $count >= 200 ) {
                break;
            }
            $count++;
            $post_id = get_the_ID();
            $title   = get_the_title();
            $permalink = get_permalink();
            $date    = get_the_date();
            $excerpt = get_the_excerpt();
            if ( '' === $excerpt ) {
                $excerpt = wp_trim_words( wp_strip_all_tags( get_the_content( '' ) ), 22, '…' );
            }
            $thumb_url = get_the_post_thumbnail_url( $post_id, 'medium_large' );
            ?>
            <article class="ct-blog-card">
                <a class="ct-blog-card__link" href="<?php echo esc_url( $permalink ); ?>">
                    <div class="ct-blog-card__media">
                        <?php if ( $thumb_url ) : ?>
                            <img src="<?php echo esc_url( $thumb_url ); ?>" alt="<?php echo esc_attr( $title ); ?>" loading="lazy">
                        <?php else : ?>
                            <div class="ct-blog-card__placeholder"></div>
                        <?php endif; ?>
                    </div>
                    <div class="ct-blog-card__body">
                        <div class="ct-blog-card__meta"><?php echo esc_html( $date ); ?></div>
                        <h3 class="ct-blog-card__title"><?php echo esc_html( $title ); ?></h3>
                        <?php if ( $excerpt ) : ?>
                            <p class="ct-blog-card__excerpt"><?php echo esc_html( $excerpt ); ?></p>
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
 *
 * @param int $current Current page.
 * @param int $total Total pages.
 * @return string
 */
function bs_blog_render_pagination_html( int $current, int $total ): string {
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

    $html  = '<div class="ct-blog-pagination" data-current="' . esc_attr( $current ) . '" data-total="' . esc_attr( $total ) . '">';
    $html .= '<button type="button" class="ct-blog-page ct-blog-page--first" data-page="first"' . ( $current === 1 ? ' disabled' : '' ) . '>' . esc_html__( 'First', 'ct-custom' ) . '</button>';
    $html .= '<button type="button" class="ct-blog-page ct-blog-page--prev" data-page="prev"' . ( $current === 1 ? ' disabled' : '' ) . '>' . esc_html__( 'Prev', 'ct-custom' ) . '</button>';
    $html .= '<div class="ct-blog-page-list">';

    for ( $i = $start; $i <= $end; $i++ ) {
        $active = ( $i === $current ) ? ' is-active' : '';
        $html  .= '<button type="button" class="ct-blog-page' . $active . '" data-page="' . esc_attr( $i ) . '">' . esc_html( (string) $i ) . '</button>';
    }

    $html .= '</div>';
    $html .= '<button type="button" class="ct-blog-page ct-blog-page--next" data-page="next"' . ( $current >= $total ? ' disabled' : '' ) . '>' . esc_html__( 'Next', 'ct-custom' ) . '</button>';
    $html .= '<button type="button" class="ct-blog-page ct-blog-page--last" data-page="last"' . ( $current >= $total ? ' disabled' : '' ) . '>' . esc_html__( 'Last', 'ct-custom' ) . '</button>';
    $html .= '<div class="ct-blog-page-jump">';
    $html .= '<label class="ct-blog-page-jump__label">' . esc_html__( 'Go to page', 'ct-custom' ) . '</label>';
    $html .= '<input type="number" class="ct-blog-page-jump__input" min="1" max="' . esc_attr( $total ) . '" value="' . esc_attr( $current ) . '">';
    $html .= '<button type="button" class="ct-blog-page ct-blog-page--jump" data-page="jump">' . esc_html__( 'Go', 'ct-custom' ) . '</button>';
    $html .= '</div>';
    $html .= '</div>';

    return $html;
}

/**
 * Render the blog filter block markup.
 *
 * @param array $args {
 *     @type int  $per_page         Posts per page.
 *     @type int  $fixed_category_id Fixed category ID (0 for none).
 *     @type bool $show_categories  Whether to render category filters.
 * }
 * @return string
 */
function bs_blog_render_block( array $args ): string {
    $per_page = isset( $args['per_page'] ) ? absint( $args['per_page'] ) : 16;
    if ( $per_page < 1 ) {
        $per_page = 16;
    }
    $fixed_category_id = isset( $args['fixed_category_id'] ) ? absint( $args['fixed_category_id'] ) : 0;
    $show_categories   = isset( $args['show_categories'] ) ? (bool) $args['show_categories'] : true;

    if ( function_exists( 'bs_blog_enabled' ) && ! bs_blog_enabled() ) {
        ob_start();
        get_template_part( 'template-parts/content', 'blog-disabled' );
        return (string) ob_get_clean();
    }

    $lang = bs_blog_get_current_language_iso2();
    $block_id = 'ct-blog-' . wp_generate_uuid4();
    $rest_url = function_exists( 'rest_url' ) ? rest_url( 'ct-custom/v1/blog-query' ) : '';
    $nonce    = function_exists( 'wp_create_nonce' ) ? wp_create_nonce( 'wp_rest' ) : '';

    $category_terms = array();
    if ( $show_categories ) {
        $lang_cat_ids = bs_blog_get_language_category_ids( $lang );
        $parent_id    = ! empty( $lang_cat_ids ) ? (int) $lang_cat_ids[0] : 0;

        if ( $parent_id > 0 ) {
            $category_terms = get_terms( array(
                'taxonomy'   => 'category',
                'child_of'   => $parent_id,
                'hide_empty' => true,
                'number'     => 200,
                'orderby'    => 'name',
                'order'      => 'ASC',
            ) );

            if ( empty( $category_terms ) ) {
                $parent_term = get_term( $parent_id, 'category' );
                if ( $parent_term && ! is_wp_error( $parent_term ) && $parent_term->count > 0 ) {
                    $category_terms = array( $parent_term );
                }
            }
        } else {
            $category_terms = get_terms( array(
                'taxonomy'   => 'category',
                'hide_empty' => true,
                'number'     => 200,
                'orderby'    => 'name',
                'order'      => 'ASC',
            ) );
        }

        if ( ! empty( $category_terms ) && ! is_wp_error( $category_terms ) ) {
            $native_name = bs_blog_get_language_native_name( $lang );
            if ( '' !== $native_name ) {
                $native_lower = function_exists( 'mb_strtolower' ) ? mb_strtolower( $native_name ) : strtolower( $native_name );
                $category_terms = array_values( array_filter( $category_terms, function ( $term ) use ( $native_lower ) {
                    if ( ! ( $term instanceof \WP_Term ) ) {
                        return false;
                    }
                    $name = is_string( $term->name ) ? $term->name : '';
                    if ( '' === $name ) {
                        return true;
                    }
                    $name_lower = function_exists( 'mb_strtolower' ) ? mb_strtolower( $name ) : strtolower( $name );
                    return $name_lower !== $native_lower;
                } ) );
            }
        }
    }

    $tag_terms = array();
    $post_ids  = bs_blog_get_filter_post_ids( $lang, $fixed_category_id );
    if ( ! empty( $post_ids ) ) {
        $tag_terms = get_terms( array(
            'taxonomy'   => 'post_tag',
            'hide_empty' => true,
            'object_ids' => $post_ids,
            'number'     => 200,
            'orderby'    => 'name',
            'order'      => 'ASC',
        ) );

        $lang_tag_id = bs_blog_get_language_tag_id( $lang );
        if ( $lang_tag_id > 0 && is_array( $tag_terms ) ) {
            $tag_terms = array_values( array_filter( $tag_terms, function ( $term ) use ( $lang_tag_id ) {
                return (int) $term->term_id !== $lang_tag_id;
            } ) );
        }
    }

    $current_page = 1;
    if ( function_exists( 'get_query_var' ) ) {
        $current_page = max( 1, (int) get_query_var( 'paged', 0 ), (int) get_query_var( 'page', 0 ) );
    }

    $query = bs_blog_get_posts_query( $lang, $fixed_category_id, array(), array(), $per_page, $current_page );
    $posts_html = bs_blog_render_posts_html( $query );
    $pagination_html = bs_blog_render_pagination_html( $current_page, (int) $query->max_num_pages );

    ob_start();
    ?>
    <div class="ct-blog-filter" id="<?php echo esc_attr( $block_id ); ?>"
         data-rest-url="<?php echo esc_url( $rest_url ); ?>"
         data-nonce="<?php echo esc_attr( $nonce ); ?>"
         data-per-page="<?php echo esc_attr( $per_page ); ?>"
         data-lang="<?php echo esc_attr( $lang ); ?>"
         data-fixed-category="<?php echo esc_attr( $fixed_category_id ); ?>">
        <div class="ct-blog-filter__layout">
            <aside class="ct-blog-filter__sidebar">
                <div class="ct-blog-filter__title"><?php esc_html_e( bs_translate('FILTER_POST'), 'ct-custom' ); ?></div>

                <?php if ( ! $show_categories ) : ?>
                    <?php
                    $fixed_term = ( $fixed_category_id > 0 ) ? get_term( $fixed_category_id, 'category' ) : null;
                    if ( $fixed_term && ! is_wp_error( $fixed_term ) ) :
                        ?>
                        <div class="ct-blog-filter__group">
                            <div class="ct-blog-filter__group-title"><?php esc_html_e( 'Category', 'ct-custom' ); ?></div>
                            <div class="ct-blog-filter__option">
                                <span><?php echo esc_html( $fixed_term->name ); ?></span>
                                <em><?php echo esc_html( (string) $fixed_term->count ); ?></em>
                            </div>
                        </div>
                    <?php endif; ?>
                <?php endif; ?>

                <?php if ( $show_categories ) : ?>
                    <div class="ct-blog-filter__group">
                        <div class="ct-blog-filter__group-title"><?php esc_html_e( 'Categories', 'ct-custom' ); ?></div>
                        <div class="ct-blog-filter__options" data-filter-group="categories">
                            <?php if ( empty( $category_terms ) || is_wp_error( $category_terms ) ) : ?>
                                <div class="ct-blog-filter__empty"><?php esc_html_e( 'No categories found.', 'ct-custom' ); ?></div>
                            <?php else : ?>
                                <?php foreach ( $category_terms as $term ) : ?>
                                    <label class="ct-blog-filter__option">
                                        <input type="checkbox" value="<?php echo esc_attr( $term->term_id ); ?>" data-tax="category">
                                        <span><?php echo esc_html( $term->name ); ?></span>
                                        <em><?php echo esc_html( (string) $term->count ); ?></em>
                                    </label>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </div>
                    </div>
                <?php endif; ?>

                <div class="ct-blog-filter__group">
                    <div class="ct-blog-filter__group-title"><?php esc_html_e( 'Tags', 'ct-custom' ); ?></div>
                    <div class="ct-blog-filter__options" data-filter-group="tags">
                        <?php if ( empty( $tag_terms ) || is_wp_error( $tag_terms ) ) : ?>
                            <div class="ct-blog-filter__empty"><?php esc_html_e( 'No tags found.', 'ct-custom' ); ?></div>
                        <?php else : ?>
                            <?php foreach ( $tag_terms as $term ) : ?>
                                <label class="ct-blog-filter__option">
                                    <input type="checkbox" value="<?php echo esc_attr( $term->term_id ); ?>" data-tax="tag">
                                    <span><?php echo esc_html( $term->name ); ?></span>
                                    <em><?php echo esc_html( (string) $term->count ); ?></em>
                                </label>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </div>
                </div>

                <button type="button" class="ct-blog-filter__clear"><?php esc_html_e( 'Clear Filters', 'ct-custom' ); ?></button>
            </aside>

            <div class="ct-blog-filter__content">
                <div class="ct-blog-filter__results" data-results>
                    <?php echo $posts_html; ?>
                </div>
                <div class="ct-blog-filter__pagination" data-pagination>
                    <?php echo $pagination_html; ?>
                </div>
            </div>
        </div>
    </div>
    <?php

    return (string) ob_get_clean();
}
