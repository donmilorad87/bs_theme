<?php
/**
 * BS Blog Filter Block — Dynamic render.
 *
 * @package BS_Custom
 */

$per_page = isset( $attributes['itemsPerPage'] ) ? absint( $attributes['itemsPerPage'] ) : 16;

echo bs_blog_render_block( array(
    'per_page'         => $per_page,
    'fixed_category_id' => 0,
    'show_categories'  => true,
) );
