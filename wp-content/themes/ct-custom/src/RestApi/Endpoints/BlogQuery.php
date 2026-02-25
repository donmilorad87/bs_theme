<?php
/**
 * REST Blog Query Endpoint
 *
 * Filters posts by categories/tags for the blog block.
 * GET /wp-json/ct-custom/v1/blog-query
 *
 * @package BSCustom\RestApi\Endpoints
 */

namespace BSCustom\RestApi\Endpoints;

class BlogQuery {

    const NAMESPACE = 'ct-custom/v1';
    const ROUTE     = '/blog-query';

    /**
     * Register the route.
     */
    public function register() {
        register_rest_route( self::NAMESPACE, self::ROUTE, array(
            'methods'             => \WP_REST_Server::READABLE,
            'callback'            => array( $this, 'handle' ),
            'permission_callback' => '__return_true',
            'args'                => array(
                'categories' => array(
                    'required'          => false,
                    'type'              => 'string',
                    'sanitize_callback' => 'sanitize_text_field',
                ),
                'tags' => array(
                    'required'          => false,
                    'type'              => 'string',
                    'sanitize_callback' => 'sanitize_text_field',
                ),
                'page' => array(
                    'required'          => false,
                    'type'              => 'integer',
                    'sanitize_callback' => 'absint',
                ),
                'per_page' => array(
                    'required'          => false,
                    'type'              => 'integer',
                    'sanitize_callback' => 'absint',
                ),
                'lang' => array(
                    'required'          => false,
                    'type'              => 'string',
                    'sanitize_callback' => 'sanitize_text_field',
                ),
                'fixed_category' => array(
                    'required'          => false,
                    'type'              => 'integer',
                    'sanitize_callback' => 'absint',
                ),
            ),
        ) );
    }

    /**
     * Handle the blog query request.
     *
     * @param \WP_REST_Request $request Request object.
     * @return \WP_REST_Response
     */
    public function handle( \WP_REST_Request $request ) {
        if ( function_exists( 'bs_blog_enabled' ) && ! bs_blog_enabled() ) {
            $disabled_html = '';
            if ( function_exists( 'get_template_part' ) ) {
                ob_start();
                get_template_part( 'template-parts/content', 'blog-disabled' );
                $disabled_html = (string) ob_get_clean();
            }

            return new \WP_REST_Response( array(
                'success' => false,
                'message' => __( 'Blog is not active.', 'ct-custom' ),
                'data'    => array(
                    'html'       => $disabled_html,
                    'pagination' => '',
                ),
            ), 403 );
        }

        $categories_raw = $request->get_param( 'categories' );
        $tags_raw       = $request->get_param( 'tags' );
        $page           = absint( $request->get_param( 'page' ) );
        $per_page       = absint( $request->get_param( 'per_page' ) );
        $lang           = $request->get_param( 'lang' );
        $fixed_category = absint( $request->get_param( 'fixed_category' ) );

        $categories = array();
        $tags       = array();

        if ( is_string( $categories_raw ) && '' !== $categories_raw ) {
            $categories = array_filter( array_map( 'absint', explode( ',', $categories_raw ) ) );
        } elseif ( is_array( $categories_raw ) ) {
            $categories = array_filter( array_map( 'absint', $categories_raw ) );
        }

        if ( is_string( $tags_raw ) && '' !== $tags_raw ) {
            $tags = array_filter( array_map( 'absint', explode( ',', $tags_raw ) ) );
        } elseif ( is_array( $tags_raw ) ) {
            $tags = array_filter( array_map( 'absint', $tags_raw ) );
        }

        $page     = $page > 0 ? $page : 1;
        $per_page = $per_page > 0 ? $per_page : 16;

        if ( ! is_string( $lang ) ) {
            $lang = '';
        }

        if ( '' === $lang && function_exists( 'bs_blog_get_current_language_iso2' ) ) {
            $lang = bs_blog_get_current_language_iso2();
        }

        $query = bs_blog_get_posts_query( $lang, $fixed_category, $categories, $tags, $per_page, $page );
        $html  = bs_blog_render_posts_html( $query );
        $pagination = bs_blog_render_pagination_html( $page, (int) $query->max_num_pages );

        return new \WP_REST_Response( array(
            'success' => true,
            'data'    => array(
                'html'         => $html,
                'pagination'   => $pagination,
                'current_page' => $page,
                'total_pages'  => (int) $query->max_num_pages,
                'total_items'  => (int) $query->found_posts,
            ),
        ), 200 );
    }
}
