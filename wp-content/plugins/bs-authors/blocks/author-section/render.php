<?php
/**
 * BS Author Section — server render: a card for the author and one for the fact checker.
 *
 * @package BlazingSun\Authors
 */

use BlazingSun\Authors\Model\Author;
use BlazingSun\Authors\Service\AuthorshipService;

defined( 'ABSPATH' ) || exit;

$bs_authors_post_id = (int) ( $block->context['postId'] ?? get_the_ID() );
$bs_authors_service = new AuthorshipService();
$bs_authors_people  = array_filter(
	array(
		__( 'Author', 'bs-authors' )       => $bs_authors_service->author( $bs_authors_post_id ),
		__( 'Fact checker', 'bs-authors' ) => $bs_authors_service->fact_checker( $bs_authors_post_id ),
	)
);

if ( array() === $bs_authors_people ) {
	// Editor preview only: visitors never see an empty section.
	if ( defined( 'REST_REQUEST' ) && REST_REQUEST ) {
		echo '<p>' . esc_html__( 'Author section: shows the author and the fact checker of the page it is on. Nothing to show here — set a default author under BS Authors, and check that this content type is ticked there.', 'bs-authors' ) . '</p>';
	}
	return;
}
?>
<section <?php echo wp_kses_data( get_block_wrapper_attributes( array( 'class' => 'bs-author-section' ) ) ); ?> aria-label="<?php esc_attr_e( 'About the author', 'bs-authors' ); ?>">
	<?php foreach ( $bs_authors_people as $bs_authors_role => $bs_authors_person ) : ?>
		<div class="bs-author-section__card">
			<?php if ( '' !== $bs_authors_person->get_image() ) : ?>
				<?php // Empty alt: the name is right next to the photo. ?>
				<img class="bs-author-section__image" src="<?php echo esc_url( $bs_authors_person->get_image() ); ?>" alt="" width="64" height="64" loading="lazy" decoding="async">
			<?php endif; ?>
			<div class="bs-author-section__info">
				<p class="bs-author-section__role"><?php echo esc_html( $bs_authors_role ); ?></p>
				<p class="bs-author-section__name"><a href="<?php echo esc_url( $bs_authors_person->get_url() ); ?>"><?php echo esc_html( $bs_authors_person->get_name() ); ?></a></p>
				<?php if ( '' !== $bs_authors_person->get_job_title() ) : ?>
					<p class="bs-author-section__job"><?php echo esc_html( $bs_authors_person->get_job_title() ); ?></p>
				<?php endif; ?>
			</div>
			<?php if ( '' !== $bs_authors_person->get_description() || array() !== $bs_authors_person->get_socials() ) : ?>
				<div class="bs-author-section__text">
					<?php if ( '' !== $bs_authors_person->get_description() ) : ?>
						<p class="bs-author-section__description"><?php echo esc_html( $bs_authors_person->get_description() ); ?></p>
					<?php endif; ?>
					<?php if ( array() !== $bs_authors_person->get_socials() ) : ?>
						<ul class="bs-author-section__socials">
							<?php foreach ( $bs_authors_person->get_socials() as $bs_authors_key => $bs_authors_url ) : ?>
								<li>
									<?php /* translators: 1: person's name, 2: network, e.g. LinkedIn. */ ?>
									<a href="<?php echo esc_url( $bs_authors_url ); ?>" target="_blank" rel="nofollow noopener" aria-label="<?php echo esc_attr( sprintf( __( '%1$s on %2$s (opens in a new tab)', 'bs-authors' ), $bs_authors_person->get_name(), Author::SOCIALS[ $bs_authors_key ] ) ); ?>"><?php echo esc_html( Author::SOCIALS[ $bs_authors_key ] ); ?></a>
								</li>
							<?php endforeach; ?>
						</ul>
					<?php endif; ?>
				</div>
			<?php endif; ?>
		</div>
	<?php endforeach; ?>
</section>
