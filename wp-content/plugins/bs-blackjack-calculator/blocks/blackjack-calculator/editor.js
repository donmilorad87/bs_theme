/**
 * BS Blackjack Calculator — editor (React through wp.element, no build step).
 *
 * The block is rendered on the server; the editor shows that render as a
 * static preview and sets the table rules in the sidebar.
 */
( function ( wp ) {
	'use strict';

	const el = wp.element.createElement;
	const __ = wp.i18n.__;
	const { InspectorControls, useBlockProps } = wp.blockEditor;
	const { PanelBody, SelectControl, ToggleControl } = wp.components;
	const ServerSideRender = wp.serverSideRender;

	const BLOCK_NAME = 'bs/blackjack-calculator';
	// Mirrors the "decks" enum in block.json; the server validates the saved value.
	const DECK_COUNTS = [ 1, 2, 4, 6, 8 ];

	function deckOptions() {
		return DECK_COUNTS.map( function ( count ) {
			/* translators: %d: number of decks. */
			const label = wp.i18n._n( '%d Deck', '%d Decks', count, 'bs-blackjack-calculator' );
			return { label: wp.i18n.sprintf( label, count ), value: String( count ) };
		} );
	}

	function Edit( props ) {
		const attributes = props.attributes;
		const setAttributes = props.setAttributes;

		const rules = el(
			PanelBody,
			{ title: __( 'Table rules', 'bs-blackjack-calculator' ), initialOpen: true },
			el( SelectControl, {
				label: __( 'Decks', 'bs-blackjack-calculator' ),
				value: String( attributes.decks ),
				options: deckOptions(),
				onChange: function ( value ) {
					setAttributes( { decks: parseInt( value, 10 ) } );
				},
			} ),
			el( ToggleControl, {
				label: __( 'Allow surrender', 'bs-blackjack-calculator' ),
				checked: attributes.surrender,
				onChange: function ( value ) {
					setAttributes( { surrender: value } );
				},
			} ),
			el( ToggleControl, {
				label: __( 'Dealer hits soft 17', 'bs-blackjack-calculator' ),
				checked: attributes.dealerHitsSoft17,
				onChange: function ( value ) {
					setAttributes( { dealerHitsSoft17: value } );
				},
			} )
		);

		return el(
			wp.element.Fragment,
			null,
			el( InspectorControls, null, rules ),
			el( 'div', useBlockProps(), el( ServerSideRender, { block: BLOCK_NAME, attributes: attributes } ) )
		);
	}

	wp.blocks.registerBlockType( BLOCK_NAME, {
		edit: Edit,
		save: function () {
			return null;
		},
	} );
} )( window.wp );
