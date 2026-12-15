/**
 * BS Author Info — editor (React through wp.element, no build step).
 *
 * Shows the server render; who the author is comes from the page's "BS Authors" box.
 */
( function ( wp ) {
	'use strict';

	const el = wp.element.createElement;
	const __ = wp.i18n.__;
	const BLOCK_NAME = 'bs/author-info';

	function Edit( props ) {
		return el(
			'div',
			wp.blockEditor.useBlockProps(),
			el(
				wp.blockEditor.InspectorControls,
				null,
				el(
					wp.components.PanelBody,
					{ title: __( 'Settings', 'bs-authors' ) },
					el( wp.components.ToggleControl, {
						label: __( 'Show when the page was last updated', 'bs-authors' ),
						checked: props.attributes.showUpdated,
						onChange: function ( value ) {
							props.setAttributes( { showUpdated: value } );
						},
						__nextHasNoMarginBottom: true,
					} )
				)
			),
			// Disabled: the links must not navigate away from the editor.
			el( wp.components.Disabled, null, el( wp.serverSideRender, { block: BLOCK_NAME, attributes: props.attributes } ) )
		);
	}

	wp.blocks.registerBlockType( BLOCK_NAME, {
		edit: Edit,
		save: function () {
			return null;
		},
	} );
} )( window.wp );
