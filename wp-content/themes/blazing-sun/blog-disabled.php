<?php
/**
 * Template for disabled blog content.
 *
 * @package BlazingSun
 */

get_header();
?>

	<div id="bs-primary" class="content-area">
		<main id="bs-main" class="site-main" role="main">
			<?php get_template_part( 'template-parts/content', 'blog-disabled' ); ?>
		</main>
	</div>

<?php
get_footer();
