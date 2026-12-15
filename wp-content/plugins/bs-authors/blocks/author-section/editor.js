/**
 * BS Author Section — editor (React through wp.element, no build step).
 *
 * The block has no settings: who is shown comes from the page's "BS Authors" box.
 */
( function ( wp ) {
	'use strict';

	const el = wp.element.createElement;
	const BLOCK_NAME = 'bs/author-section';

	function Edit() {
		return el(
			'div',
			wp.blockEditor.useBlockProps(),
			// Disabled: the links must not navigate away from the editor.
			el( wp.components.Disabled, null, el( wp.serverSideRender, { block: BLOCK_NAME } ) )
		);
	}

	wp.blocks.registerBlockType( BLOCK_NAME, {
		edit: Edit,
		save: function () {
			return null;
		},
	} );
} )( window.wp );
