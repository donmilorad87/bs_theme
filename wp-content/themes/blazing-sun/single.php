<?php
/**
 * The template for displaying all single posts
 *
 * @link https://developer.wordpress.org/themes/basics/template-hierarchy/#single-post
 *
 * @package BlazingSun
 */

get_header();
?>

	<div id="bs-primary" class="content-area">
		<main id="bs-main" class="site-main">
		<?php
		while ( have_posts() ) :
			the_post();

			get_template_part( 'template-parts/content', get_post_type() );

			the_post_navigation();

			if ( comments_open() || get_comments_number() ) :
				comments_template();
			endif;

		endwhile;
		?>
		</main><!-- #bs-main -->
	</div><!-- #bs-primary -->

<?php
get_footer();
