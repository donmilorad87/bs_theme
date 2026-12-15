<?php
/**
 * BS Share Buttons — render.
 *
 * Receives $attributes from WordPress.
 *
 * @package BlazingSun
 */

$bs_url = get_permalink();
if ( false === $bs_url ) {
	$bs_url = home_url( '/' );
}
$bs_title   = wp_strip_all_tags( get_the_title() );
$bs_label   = bs_block_string( $attributes, 'label' );
$bs_label   = '' !== $bs_label ? $bs_label : __( 'Share', 'blazing-sun' );
$bs_links   = array(
	'Facebook' => 'https://www.facebook.com/sharer/sharer.php?u=' . rawurlencode( $bs_url ),
	'X'        => 'https://twitter.com/intent/tweet?url=' . rawurlencode( $bs_url ) . '&text=' . rawurlencode( $bs_title ),
	'LinkedIn' => 'https://www.linkedin.com/sharing/share-offsite/?url=' . rawurlencode( $bs_url ),
	'WhatsApp' => 'https://wa.me/?text=' . rawurlencode( $bs_title . ' ' . $bs_url ),
	'Email'    => 'mailto:?subject=' . rawurlencode( $bs_title ) . '&body=' . rawurlencode( $bs_url ),
);
$bs_context = array(
	'url'    => $bs_url,
	'copied' => false,
);
?>
<div <?php echo get_block_wrapper_attributes( array( 'class' => 'bs-share' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by core. ?> data-wp-interactive="blazing-sun/share" <?php echo wp_interactivity_data_wp_context( $bs_context ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by core. ?>>
	<span class="bs-share__label"><?php echo esc_html( $bs_label ); ?></span>
	<ul class="bs-share__list">
		<?php foreach ( $bs_links as $bs_name => $bs_href ) : ?>
			<li><a class="bs-share__link" href="<?php echo esc_url( $bs_href, array( 'https', 'mailto' ) ); ?>"<?php echo 'Email' === $bs_name ? '' : ' target="_blank" rel="noopener noreferrer"'; ?>><?php echo esc_html( $bs_name ); ?></a></li>
		<?php endforeach; ?>
		<li>
			<button type="button" class="bs-share__link" data-wp-on--click="actions.copy">
				<span data-wp-bind--hidden="context.copied"><?php esc_html_e( 'Copy link', 'blazing-sun' ); ?></span>
				<span hidden data-wp-bind--hidden="!context.copied" role="status"><?php esc_html_e( 'Copied', 'blazing-sun' ); ?></span>
			</button>
		</li>
	</ul>
</div>
