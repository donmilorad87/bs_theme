<?php
/**
 * BS Related Pages — server render: a heading and the list of links.
 *
 * @package BlazingSun\RelatedPages
 */

use BlazingSun\RelatedPages\Service\RelatedPagesService;
use BlazingSun\RelatedPages\Service\Settings;

defined( 'ABSPATH' ) || exit;

$bs_related_pages_links = ( new RelatedPagesService() )->pages_to_show( (int) ( $block->context['postId'] ?? get_the_ID() ) );

if ( array() === $bs_related_pages_links ) {
	// Editor preview only: visitors never see an empty list.
	if ( defined( 'REST_REQUEST' ) && REST_REQUEST ) {
		echo '<p>' . esc_html__( 'Related pages: nothing to show here. The page has no related pages, or hides them in its "BS Related Pages" box.', 'bs-related-pages' ) . '</p>';
	}
	return;
}

// The block's own heading, else the one from the settings, else the standard one.
$bs_related_pages_heading = isset( $attributes['heading'] ) && is_string( $attributes['heading'] ) ? trim( $attributes['heading'] ) : '';
$bs_related_pages_heading = '' !== $bs_related_pages_heading ? $bs_related_pages_heading : Settings::get()['heading'];
$bs_related_pages_heading = '' !== $bs_related_pages_heading ? $bs_related_pages_heading : __( 'Related Pages', 'bs-related-pages' );
$bs_related_pages_id      = wp_unique_id( 'bs-related-pages-' );
?>
<nav <?php echo wp_kses_data( get_block_wrapper_attributes( array( 'class' => 'bs-related-pages' ) ) ); ?> aria-labelledby="<?php echo esc_attr( $bs_related_pages_id ); ?>">
	<h2 class="bs-related-pages__title" id="<?php echo esc_attr( $bs_related_pages_id ); ?>"><?php echo esc_html( $bs_related_pages_heading ); ?></h2>
	<ul class="bs-related-pages__list">
		<?php foreach ( $bs_related_pages_links as $bs_related_pages_link ) : ?>
			<li class="bs-related-pages__item"><a class="bs-related-pages__link" href="<?php echo esc_url( $bs_related_pages_link['url'] ); ?>"><?php echo esc_html( $bs_related_pages_link['title'] ); ?></a></li>
		<?php endforeach; ?>
	</ul>
</nav>
