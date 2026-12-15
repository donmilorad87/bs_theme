/**
 * BS Related Pages — editor (React through wp.element, no build step).
 *
 * Shows the server render; which pages are listed comes from the page's "BS Related Pages" box.
 */
( function ( wp ) {
	'use strict';

	const el = wp.element.createElement;
	const __ = wp.i18n.__;
	const BLOCK_NAME = 'bs/related-pages';

	function Edit( props ) {
		return el(
			'div',
			wp.blockEditor.useBlockProps(),
			el(
				wp.blockEditor.InspectorControls,
				null,
				el(
					wp.components.PanelBody,
					{ title: __( 'Settings', 'bs-related-pages' ) },
					el( wp.components.TextControl, {
						label: __( 'Heading', 'bs-related-pages' ),
						help: __( 'Leave empty to use the heading from the BS Related Pages settings.', 'bs-related-pages' ),
						value: props.attributes.heading,
						onChange: function ( value ) {
							props.setAttributes( { heading: value } );
						},
						__nextHasNoMarginBottom: true,
						__next40pxDefaultSize: true,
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
