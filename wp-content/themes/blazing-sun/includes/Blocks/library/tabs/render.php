<?php
/**
 * BS Tabs — render.
 *
 * Receives $attributes from WordPress.
 *
 * @package BlazingSun
 */

$bs_items = array();
foreach ( bs_block_items( $attributes, 'items' ) as $bs_row ) {
	if ( '' !== bs_block_string( $bs_row, 'label' ) ) {
		$bs_items[] = $bs_row;
	}
}
if ( array() === $bs_items ) {
	return;
}
// The same answers view.js gives, so the first tab is open before any script runs.
wp_interactivity_state(
	'blazing-sun/tabs',
	array(
		'isSelected' => static function (): bool {
			$bs_tab = wp_interactivity_get_context();
			return ( $bs_tab['active'] ?? 0 ) === ( $bs_tab['index'] ?? -1 );
		},
		'tabIndex'   => static function (): int {
			$bs_tab = wp_interactivity_get_context();
			return ( $bs_tab['active'] ?? 0 ) === ( $bs_tab['index'] ?? -1 ) ? 0 : -1;
		},
	)
);
$bs_id      = wp_unique_id( 'bs-tabs-' );
$bs_context = array(
	'active' => 0,
	'count'  => count( $bs_items ),
);
?>
<div <?php echo get_block_wrapper_attributes( array( 'class' => 'bs-tabs' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by core. ?> data-wp-interactive="blazing-sun/tabs" <?php echo wp_interactivity_data_wp_context( $bs_context ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by core. ?>>
	<div class="bs-tabs__list" role="tablist">
		<?php foreach ( $bs_items as $bs_index => $bs_row ) : ?>
			<button type="button" role="tab" class="bs-tabs__tab<?php echo 0 === $bs_index ? ' is-active' : ''; ?>" id="<?php echo esc_attr( $bs_id . '-tab-' . $bs_index ); ?>" aria-controls="<?php echo esc_attr( $bs_id . '-panel-' . $bs_index ); ?>" aria-selected="<?php echo 0 === $bs_index ? 'true' : 'false'; ?>" tabindex="<?php echo 0 === $bs_index ? '0' : '-1'; ?>" <?php echo wp_interactivity_data_wp_context( array( 'index' => $bs_index ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by core. ?> data-wp-on--click="actions.select" data-wp-on--keydown="actions.onKey" data-wp-bind--aria-selected="state.isSelected" data-wp-bind--tabindex="state.tabIndex" data-wp-class--is-active="state.isSelected"><?php echo esc_html( bs_block_string( $bs_row, 'label' ) ); ?></button>
		<?php endforeach; ?>
	</div>
	<?php foreach ( $bs_items as $bs_index => $bs_row ) : ?>
		<div role="tabpanel" class="bs-tabs__panel" id="<?php echo esc_attr( $bs_id . '-panel-' . $bs_index ); ?>" aria-labelledby="<?php echo esc_attr( $bs_id . '-tab-' . $bs_index ); ?>" tabindex="0"<?php echo 0 === $bs_index ? '' : ' hidden'; ?> <?php echo wp_interactivity_data_wp_context( array( 'index' => $bs_index ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by core. ?> data-wp-bind--hidden="!state.isSelected">
			<?php echo wp_kses_post( wpautop( bs_block_string( $bs_row, 'content' ) ) ); ?>
		</div>
	<?php endforeach; ?>
</div>
