<?php
/**
 * BS Author Info — server render: "Author: … · Fact checker: … · Updated: …".
 *
 * @package BlazingSun\Authors
 */

use BlazingSun\Authors\Service\AuthorshipService;

defined( 'ABSPATH' ) || exit;

$bs_authors_post_id = (int) ( $block->context['postId'] ?? get_the_ID() );
$bs_authors_service = new AuthorshipService();
$bs_authors_author  = $bs_authors_service->author( $bs_authors_post_id );

if ( null === $bs_authors_author ) {
	// Editor preview only: visitors never see an empty byline.
	if ( defined( 'REST_REQUEST' ) && REST_REQUEST ) {
		echo '<p>' . esc_html__( 'Author info: shows the author of the page it is on. Nothing to show here — set a default author under BS Authors, and check that this content type is ticked there.', 'bs-authors' ) . '</p>';
	}
	return;
}

$bs_authors_checker = $bs_authors_service->fact_checker( $bs_authors_post_id );
?>
<div <?php echo wp_kses_data( get_block_wrapper_attributes( array( 'class' => 'bs-author-info' ) ) ); ?>>
	<span class="bs-author-info__item">
		<?php esc_html_e( 'Author:', 'bs-authors' ); ?>
		<a class="bs-author-info__link" rel="author" href="<?php echo esc_url( $bs_authors_author->get_url() ); ?>"><?php echo esc_html( $bs_authors_author->get_name() ); ?></a>
	</span>
	<?php if ( null !== $bs_authors_checker ) : ?>
		<span class="bs-author-info__item bs-author-info__item--fact-checker">
			<?php esc_html_e( 'Fact checker:', 'bs-authors' ); ?>
			<a class="bs-author-info__link" href="<?php echo esc_url( $bs_authors_checker->get_url() ); ?>"><?php echo esc_html( $bs_authors_checker->get_name() ); ?></a>
		</span>
	<?php endif; ?>
	<?php if ( ! empty( $attributes['showUpdated'] ) ) : ?>
		<span class="bs-author-info__item bs-author-info__item--updated">
			<?php esc_html_e( 'Updated:', 'bs-authors' ); ?>
			<time datetime="<?php echo esc_attr( (string) get_the_modified_date( 'c', $bs_authors_post_id ) ); ?>"><?php echo esc_html( (string) get_the_modified_date( '', $bs_authors_post_id ) ); ?></time>
		</span>
	<?php endif; ?>
</div>
