<?php
/**
 * The template for displaying 404 pages (not found)
 *
 * Uses the block-based 404 pattern for consistent Gutenberg editing.
 * The pattern provides a clean illustration, heading, description,
 * search form, and a button to return home.
 *
 * @link https://codex.wordpress.org/Creating_an_Error_404_Page
 *
 * @package BlazingSun
 */

get_header();
?>

	<div id="bs-primary" class="content-area">
		<main id="bs-main" class="site-main" role="main">

			<?php
			$bs_pattern_slug = 'blazing-sun/error-404';
			if ( class_exists( 'WP_Block_Patterns_Registry' ) && \WP_Block_Patterns_Registry::get_instance()->is_registered( $bs_pattern_slug ) ) {
				$bs_pattern = \WP_Block_Patterns_Registry::get_instance()->get_registered( $bs_pattern_slug );
				assert( is_array( $bs_pattern ) && isset( $bs_pattern['content'] ), '404 pattern must have content' );
				echo wp_kses_post( do_blocks( $bs_pattern['content'] ) );
			} else {
				// Fallback if the pattern is not registered.
				?>
				<section class="bs-404">
					<div class="bs-404__inner">
						<h1 class="bs-404__code">404</h1>
						<h2 class="bs-404__title"><?php esc_html_e( 'Page Not Found', 'blazing-sun' ); ?></h2>
						<p class="bs-404__text"><?php esc_html_e( 'The page you are looking for might have been removed, had its name changed, or is temporarily unavailable.', 'blazing-sun' ); ?></p>
						<?php get_search_form(); ?>
						<a href="<?php echo esc_url( home_url( '/' ) ); ?>" class="bs-404__home-btn"><?php esc_html_e( 'Back to Home', 'blazing-sun' ); ?></a>
					</div>
				</section>
				<?php
			}
			?>

		</main>
	</div>

<?php
get_footer();
