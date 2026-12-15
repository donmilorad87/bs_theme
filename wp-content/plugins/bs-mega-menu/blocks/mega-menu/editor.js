/**
 * BS Mega Menu — editor (React through wp.element, no build step).
 *
 * The block has no settings: the menu is built under "Mega Menu" in wp-admin.
 * The editor shows the server render, with clicks disabled so links do not navigate away.
 */
( function ( wp ) {
	'use strict';

	const el = wp.element.createElement;
	const BLOCK_NAME = 'bs/mega-menu';

	function Edit() {
		return el(
			'div',
			wp.blockEditor.useBlockProps(),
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
