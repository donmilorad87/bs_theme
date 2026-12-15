<?php
/**
 * Template for blog pages (slug: blog).
 *
 * Displays Gutenberg content. Use the BS Blog blocks for listings.
 *
 * @package BlazingSun
 */

get_header();
?>

<div id="bs-primary" class="content-area">
	<main id="bs-main" class="site-main" role="main">
		<?php
		while ( have_posts() ) :
			the_post();
			get_template_part( 'template-parts/content', 'page' );
		endwhile;
		?>
	</main>
</div>

<?php
get_footer();
