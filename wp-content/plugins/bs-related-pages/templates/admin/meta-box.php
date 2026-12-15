<?php
/**
 * Post edit screen box: the related pages of this page.
 *
 * Expects $bs_related_pages: settings (RelatedPagesService::sanitize()), choices (ID → WP_Post, chosen first), max, field, nonce_action, nonce_field.
 *
 * @package BlazingSun\RelatedPages
 */

defined( 'ABSPATH' ) || exit;

$bs_related_pages_settings = $bs_related_pages['settings'];
$bs_related_pages_field    = $bs_related_pages['field'];

wp_nonce_field( $bs_related_pages['nonce_action'], $bs_related_pages['nonce_field'] );
?>
<div class="bs-related-pages-box">
	<p class="description"><?php esc_html_e( 'The "BS Related Pages" block shows this list. Without a choice of its own, a page lists its child pages (or, without children, the pages next to it); a post lists the newest posts of its categories.', 'bs-related-pages' ); ?></p>
	<p>
		<label>
			<input type="checkbox" name="<?php echo esc_attr( $bs_related_pages_field ); ?>[hide]" value="1" <?php checked( $bs_related_pages_settings['hide'] ); ?>>
			<?php esc_html_e( 'Hide the related pages on this page', 'bs-related-pages' ); ?>
		</label>
	</p>
	<p>
		<label>
			<input type="checkbox" name="<?php echo esc_attr( $bs_related_pages_field ); ?>[custom]" value="1" <?php checked( $bs_related_pages_settings['custom'] ); ?>>
			<?php esc_html_e( 'Use the pages ticked below instead of the default list', 'bs-related-pages' ); ?>
		</label>
	</p>

	<?php if ( array() === $bs_related_pages['choices'] ) : ?>
		<p><?php esc_html_e( 'There are no other published pages to choose from yet.', 'bs-related-pages' ); ?></p>
	<?php else : ?>
		<p>
			<label for="bs-related-pages-search"><?php esc_html_e( 'Find a page', 'bs-related-pages' ); ?></label>
			<input type="search" id="bs-related-pages-search" class="bs-related-pages-box__search regular-text" autocomplete="off">
		</p>
		<fieldset>
			<legend class="screen-reader-text"><?php esc_html_e( 'Related pages', 'bs-related-pages' ); ?></legend>
			<ul class="bs-related-pages-box__list">
				<?php foreach ( $bs_related_pages['choices'] as $bs_related_pages_id => $bs_related_pages_page ) : ?>
					<?php $bs_related_pages_title = '' === $bs_related_pages_page->post_title ? __( '(no title)', 'bs-related-pages' ) : $bs_related_pages_page->post_title; ?>
					<li class="bs-related-pages-box__item">
						<label class="bs-related-pages-box__page">
							<input type="checkbox" name="<?php echo esc_attr( $bs_related_pages_field ); ?>[pages][]" value="<?php echo esc_attr( (string) $bs_related_pages_id ); ?>" <?php checked( in_array( $bs_related_pages_id, $bs_related_pages_settings['pages'], true ) ); ?>>
							<span class="bs-related-pages-box__title"><?php echo esc_html( $bs_related_pages_title ); ?></span>
						</label>
						<?php /* translators: %s: page title. */ ?>
						<input type="text" class="bs-related-pages-box__text" maxlength="150" name="<?php echo esc_attr( $bs_related_pages_field ); ?>[titles][<?php echo esc_attr( (string) $bs_related_pages_id ); ?>]" value="<?php echo esc_attr( $bs_related_pages_settings['titles'][ $bs_related_pages_id ] ?? '' ); ?>" placeholder="<?php esc_attr_e( 'Own link text (optional)', 'bs-related-pages' ); ?>" aria-label="<?php echo esc_attr( sprintf( __( 'Own link text for %s', 'bs-related-pages' ), $bs_related_pages_title ) ); ?>">
					</li>
				<?php endforeach; ?>
			</ul>
		</fieldset>
		<p class="description">
			<?php
			/* translators: %d: highest number of related pages. */
			echo esc_html( sprintf( __( 'Up to %d pages. They are shown in the order of this list; ticked pages move to the top after saving.', 'bs-related-pages' ), $bs_related_pages['max'] ) );
			?>
		</p>
	<?php endif; ?>
</div>
