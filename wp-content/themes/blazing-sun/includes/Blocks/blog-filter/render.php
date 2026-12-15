<?php
/**
 * BS Blog Filter Block — Dynamic render.
 *
 * @package BlazingSun
 */

$bs_per_page = isset( $attributes['itemsPerPage'] ) ? absint( $attributes['itemsPerPage'] ) : 16;

bs_safe_html(
	bs_blog_render_block(
		array(
			'per_page'          => $bs_per_page,
			'fixed_category_id' => 0,
			'show_categories'   => true,
		)
	)
);
