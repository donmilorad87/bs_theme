<?php
/**
 * Template Name: Contact
 *
 * @package BlazingSun
 */

$bs_contact_data = bs_get_contact_template_data();
$contact_heading = $bs_contact_data['contact_heading'];
$contact_content = $bs_contact_data['contact_content'];

get_header();
?>

<div id="bs-primary" class="content-area">
	<main id="bs-main" class="site-main" role="main">
			<!-- hentry (mf1) + h-entry (mf2) microformat markup for parsers/SEO -->
			<article class="bs-ct hentry h-entry">
				<div class="bs-c">
					<h1 class="entry-title p-name bs-ct-hd"><?php echo esc_html( $contact_heading ); ?></h1>

					<div class="entry-content e-content bs-mb24">
						<p class="bs-p bs-ct-tx"><?php echo esc_html( $contact_content ); ?></p>
					</div>

					<!-- Hidden microformat metadata: permalink, publish date, modified date -->
					<a class="u-url" href="<?php echo esc_url( get_permalink() ); ?>" hidden></a>
					<time class="dt-published" datetime="<?php echo esc_attr( get_the_date( 'c' ) ); ?>" hidden><?php echo esc_html( get_the_date() ); ?></time>
					<time class="dt-updated updated" datetime="<?php echo esc_attr( get_the_modified_date( 'c' ) ); ?>" hidden><?php echo esc_html( get_the_modified_date() ); ?></time>
				</div>

				<?php bs_render_contact_section(); ?>
			</article>

	</main>
</div>

<?php
get_footer();
