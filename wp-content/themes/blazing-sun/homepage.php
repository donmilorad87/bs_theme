<?php
/**
 * Template Name: Homepage
 *
 * @package BlazingSun
 */

$bs_hero_data     = bs_get_homepage_hero_data();
$hero_title       = $bs_hero_data['hero_title'];
$hero_description = $bs_hero_data['hero_description'];
$section2_title   = $bs_hero_data['section2_title'];
$section2_desc    = $bs_hero_data['section2_desc'];

get_header();
?>

<div id="bs-primary" class="content-area">
	<main id="bs-main" class="site-main" role="main">

		<!-- hentry (mf1) + h-entry (mf2) microformat markup for parsers/SEO -->
		<article class="homepage-article hentry h-entry">

			<!-- Hidden microformat metadata: permalink, publish date, modified date -->
			<a class="u-url" href="<?php echo esc_url( get_permalink() ); ?>" hidden></a>
			<time class="dt-published" datetime="<?php echo esc_attr( get_the_date( 'c' ) ); ?>" hidden><?php echo esc_html( get_the_date() ); ?></time>
			<time class="dt-updated updated" datetime="<?php echo esc_attr( get_the_modified_date( 'c' ) ); ?>" hidden><?php echo esc_html( get_the_modified_date() ); ?></time>

			<section class="bs-hr">
				<div class="bs-c">
					<h1 class="bs-hr-t p-name bs-mb16"><?php echo esc_html( $hero_title ); ?></h1>
					<p class="bs-hr-d p-summary"><?php echo esc_html( $hero_description ); ?></p>
				</div>
			</section>

			<div class="e-content">
				<section class="bs-ig">
					<div class="bs-c">
						<div class="bs-ig-cols bs-df bs-fww" id="bs-homepage-bs-ig">
							<?php bs_render_image_grid_items(); ?>
						</div>
					</div>
				</section>

				<section class="bs-cs">
					<div class="bs-c">
						<h2 class="bs-cs-t bs-mb16"><?php echo esc_html( $section2_title ); ?></h2>
						<p class="bs-cs-d"><?php echo esc_html( $section2_desc ); ?></p>
					</div>
				</section>

				<?php
				// Blocks added to the page in the editor. Empty content prints nothing, so pages without blocks look as before.
				while ( have_posts() ) :
					the_post();
					if ( '' !== trim( get_the_content() ) ) :
						?>
						<section class="bs-hp-content">
							<div class="bs-c entry-content">
								<?php the_content(); ?>
							</div>
						</section>
						<?php
					endif;
				endwhile;
				?>
			</div>

		</article>

	</main>
</div>

<?php
get_footer();
