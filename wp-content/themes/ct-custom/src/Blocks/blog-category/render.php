<?php
/**
 * BS Blog Category Block — Dynamic render.
 *
 * @package BS_Custom
 */

$per_page = isset( $attributes['itemsPerPage'] ) ? absint( $attributes['itemsPerPage'] ) : 16;
$fixed_category_id = isset( $attributes['fixedCategoryId'] ) ? absint( $attributes['fixedCategoryId'] ) : 0;

echo bs_blog_render_block( array(
    'per_page'         => $per_page,
    'fixed_category_id' => $fixed_category_id,
    'show_categories'  => false,
) );
