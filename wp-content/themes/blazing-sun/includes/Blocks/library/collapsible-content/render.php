<?php
/**
 * BS Collapsible Content — render.
 *
 * Receives $attributes from WordPress.
 *
 * @package BlazingSun
 */

$bs_title = bs_block_string( $attributes, 'title' );
$bs_text  = bs_block_string( $attributes, 'description' );
if ( '' === $bs_title && '' === $bs_text ) {
	return;
}
$bs_tag      = bs_block_tag( bs_block_string( $attributes, 'titleTag' ), array( 'h2', 'h3', 'h4', 'h5', 'h6', 'p' ), 'h3' );
$bs_open     = ! empty( $attributes['open'] );
$bs_panel_id = wp_unique_id( 'bs-collapsible-' );
?>
<div <?php echo get_block_wrapper_attributes( array( 'class' => 'bs-collapsible' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by core. ?> data-wp-interactive="blazing-sun/toggle" <?php echo wp_interactivity_data_wp_context( array( 'open' => $bs_open ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by core. ?> data-wp-class--is-open="context.open">
	<<?php echo esc_html( $bs_tag ); ?> class="bs-collapsible__title">
		<button type="button" class="bs-collapsible__btn" aria-expanded="<?php echo $bs_open ? 'true' : 'false'; ?>" aria-controls="<?php echo esc_attr( $bs_panel_id ); ?>" data-wp-on--click="actions.toggle" data-wp-bind--aria-expanded="context.open">
			<span><?php echo bs_block_inline( $bs_title ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- wp_kses() in bs_block_inline(). ?></span>
			<span class="bs-collapsible__icon" aria-hidden="true"></span>
		</button>
	</<?php echo esc_html( $bs_tag ); ?>>
	<div id="<?php echo esc_attr( $bs_panel_id ); ?>" class="bs-collapsible__panel"<?php echo $bs_open ? '' : ' hidden'; ?> data-wp-bind--hidden="!context.open">
		<?php echo wp_kses_post( wpautop( $bs_text ) ); ?>
	</div>
</div>
