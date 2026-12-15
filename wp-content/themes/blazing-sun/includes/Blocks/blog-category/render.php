<?php
/**
 * BS Blog Category Block — Dynamic render.
 *
 * @package BlazingSun
 */

$bs_per_page          = isset( $attributes['itemsPerPage'] ) ? absint( $attributes['itemsPerPage'] ) : 16;
$bs_fixed_category_id = isset( $attributes['fixedCategoryId'] ) ? absint( $attributes['fixedCategoryId'] ) : 0;

bs_safe_html(
	bs_blog_render_block(
		array(
			'per_page'          => $bs_per_page,
			'fixed_category_id' => $bs_fixed_category_id,
			'show_categories'   => false,
		)
	)
);
