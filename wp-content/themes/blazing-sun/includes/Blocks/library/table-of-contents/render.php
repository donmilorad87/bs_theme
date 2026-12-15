<?php
/**
 * BS Table of Contents — render.
 *
 * Prints the empty bar. The headings are read from the page in the browser
 * (view.js), so every heading counts, whichever block printed it.
 *
 * Receives $attributes from WordPress.
 *
 * @package BlazingSun
 */

$bs_label    = bs_block_string( $attributes, 'label' );
$bs_label    = '' !== $bs_label ? $bs_label : __( 'Contents', 'blazing-sun' );
$bs_panel_id = wp_unique_id( 'bs-toc-' );
$bs_context  = array(
	'items'     => array(),
	'active'    => 0,
	'pct'       => 0,
	'pinned'    => false,
	'open'      => false,
	'selector'  => ! isset( $attributes['includeSubheadings'] ) || $attributes['includeSubheadings'] ? 'h2, h3' : 'h2',
	/* translators: %s: how much of the page was read, as a number from 0 to 100. */
	'readLabel' => __( '%s% read', 'blazing-sun' ),
);
?>
<div
	<?php echo get_block_wrapper_attributes( array( 'class' => 'bs-toc' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by core. ?>
	data-wp-interactive="blazing-sun/toc"
	<?php echo wp_interactivity_data_wp_context( $bs_context ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by core. ?>
	data-wp-init="callbacks.init"
	data-wp-on-async-window--scroll="callbacks.measure"
	data-wp-on-async-window--resize="callbacks.measure"
	data-wp-on-window--keydown="actions.closeOnEscape"
	data-wp-class--is-pinned="context.pinned"
	data-wp-class--is-open="context.open"
>
	<div class="bs-toc__inner">
		<button type="button" class="bs-toc__toggle" aria-expanded="false" aria-controls="<?php echo esc_attr( $bs_panel_id ); ?>" data-wp-on--click="actions.toggle" data-wp-bind--aria-expanded="context.open">
			<svg class="bs-toc__icon" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true" focusable="false"><circle cx="4.5" cy="6" r="1.3" fill="currentColor" stroke="none"></circle><path d="M9 6h11"></path><circle cx="4.5" cy="12" r="1.3" fill="currentColor" stroke="none"></circle><path d="M9 12h11"></path><circle cx="4.5" cy="18" r="1.3" fill="currentColor" stroke="none"></circle><path d="M9 18h7"></path></svg>
			<span class="bs-toc__meta">
				<span class="bs-toc__label"><?php echo esc_html( $bs_label ); ?></span>
				<span class="bs-toc__pct" data-wp-text="state.pctText"></span>
			</span>
			<span class="bs-toc__active" data-wp-text="state.activeLabel"></span>
			<svg class="bs-toc__chevron" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true" focusable="false"><path d="m6 9 6 6 6-6"></path></svg>
		</button>
		<div id="<?php echo esc_attr( $bs_panel_id ); ?>" class="bs-toc__panel" hidden data-wp-bind--hidden="!context.open">
			<nav aria-label="<?php echo esc_attr( $bs_label ); ?>">
				<ol class="bs-toc__list">
					<template data-wp-each--item="context.items" data-wp-each-key="context.item.id">
						<li class="bs-toc__item" data-wp-class--bs-toc__item--sub="context.item.sub" data-wp-class--is-active="state.isActive" data-wp-class--is-visited="state.isVisited">
							<a class="bs-toc__link" data-wp-bind--href="context.item.href" data-wp-on--click="actions.jump">
								<span class="bs-toc__num" aria-hidden="true" data-wp-text="context.item.num"></span>
								<span class="bs-toc__title" data-wp-text="context.item.label"></span>
							</a>
						</li>
					</template>
				</ol>
			</nav>
		</div>
	</div>
	<div class="bs-toc__progress" role="progressbar" aria-label="<?php esc_attr_e( 'Reading progress', 'blazing-sun' ); ?>" aria-valuemin="0" aria-valuemax="100" aria-valuenow="0" data-wp-bind--aria-valuenow="context.pct">
		<div class="bs-toc__fill" data-wp-style--width="state.pctWidth"></div>
	</div>
</div>
