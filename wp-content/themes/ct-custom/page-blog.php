<?php
/**
 * Template for blog pages (slug: blog).
 *
 * Displays Gutenberg content. Use the BS Blog blocks for listings.
 *
 * @package BS_Custom
 */

get_header();
?>

<div id="primary" class="content-area">
    <main id="main" class="site-main" role="main">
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
