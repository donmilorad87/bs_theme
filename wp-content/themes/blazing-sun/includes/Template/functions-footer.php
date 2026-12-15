<?php
/**
 * Footer template functions — global wrapper functions.
 *
 * Thin backward-compatible wrappers that delegate to BS_Footer.
 *
 * @package BlazingSun
 */

use BlazingSun\Template\Footer;

/**
 * Gather all data needed by the footer template.
 *
 * @return array{footer_columns: int, has_footer_widgets: bool, footer_copyright: string, current_language: string}
 */
function bs_get_footer_data(): array {
	return Footer::instance()->get_footer_data();
}

/**
 * Build the floating back-to-top button (#bs-btt, driven by back-to-top.ts).
 *
 * @return string Button HTML.
 */
function bs_get_back_to_top_markup(): string {
	$bs_btt_enabled  = get_theme_mod( 'bs_back_to_top_enabled', true );
	$bs_btt_position = get_theme_mod( 'bs_back_to_top_position', 'right' );
	$bs_btt_label    = get_theme_mod( 'bs_back_to_top_label', '' );
	$bs_btt_icon_id  = get_theme_mod( 'bs_back_to_top_icon', 0 );
	$bs_btt_class    = ( 'left' === $bs_btt_position ) ? 'bs-btt-l' : 'bs-btt-r';
	if ( ! $bs_btt_enabled ) {
		$bs_btt_class .= ' bs-btt-d';
	}
	if ( $bs_btt_label ) {
		$bs_btt_class .= ' bs-btt-hl';
	}
	$bs_btt_class .= ' bs-btt-f';
	$bs_btt_aria   = $bs_btt_label ? $bs_btt_label : __( 'Back to top', 'blazing-sun' );
	ob_start();
	?>
	<button id="bs-btt" class="bs-btt bs-df bs-aic bs-jcc bs-cur-p bs-p0 <?php echo esc_attr( $bs_btt_class ); ?>" aria-label="<?php echo esc_attr( $bs_btt_aria ); ?>">
		<span class="bs-btt-ic bs-df bs-aic bs-jcc">
			<?php if ( $bs_btt_icon_id ) : ?>
				<?php
				echo wp_get_attachment_image(
					$bs_btt_icon_id,
					'thumbnail',
					false,
					array(
						'aria-hidden' => 'true',
						'loading'     => 'lazy',
					)
				);
				?>
			<?php else : ?>
				<svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="18 15 12 9 6 15"></polyline></svg>
			<?php endif; ?>
		</span>
		<?php if ( $bs_btt_label ) : ?>
			<span class="bs-btt-lb bs-fs12"><?php echo esc_html( $bs_btt_label ); ?></span>
		<?php endif; ?>
	</button>
	<?php
	return (string) ob_get_clean();
}
