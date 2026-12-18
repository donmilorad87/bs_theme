/**
 * Popup Block — Editor.
 *
 * Shows the popup opened in place: its heading, then the inner blocks.
 * On the site PHP wraps the inner blocks in the theme's shared popup.
 *
 * @package BlazingSun
 */
(function (wp) {
	'use strict';

	const el                = wp.element.createElement;
	const registerBlockType = wp.blocks.registerBlockType;
	const useBlockProps     = wp.blockEditor.useBlockProps;
	const InnerBlocks       = wp.blockEditor.InnerBlocks;
	const InspectorControls = wp.blockEditor.InspectorControls;
	const PanelBody         = wp.components.PanelBody;
	const TextControl       = wp.components.TextControl;
	const SelectControl     = wp.components.SelectControl;
	const __                = wp.i18n.__;

	const POSITIONS = [
		{ value: 'center', label: __('Centre (blurs the page, blocks scrolling)', 'blazing-sun') },
		{ value: 'top-left', label: __('Top left', 'blazing-sun') },
		{ value: 'top-right', label: __('Top right', 'blazing-sun') },
		{ value: 'bottom-left', label: __('Bottom left', 'blazing-sun') },
		{ value: 'bottom-right', label: __('Bottom right', 'blazing-sun') },
	];

	registerBlockType('blazing-sun/popup', {
		edit: function (props) {
			const attributes = props.attributes;
			const set        = function (key) {
				return function (value) {
					const next  = {};
					next[key] = value;
					props.setAttributes(next);
				};
			};
			const blockProps = useBlockProps({
				style: { border: '1px dashed #949494', borderRadius: '8px', padding: '12px' },
			});

			return el('div', blockProps,
				el(InspectorControls, null,
					el(PanelBody, { title: __('Popup', 'blazing-sun') },
						el(TextControl, {
							label:                   __('Heading', 'blazing-sun'),
							value:                   attributes.title,
							onChange:                set('title'),
							__nextHasNoMarginBottom: true,
						}),
						el(TextControl, {
							label:                   __('Button text', 'blazing-sun'),
							value:                   attributes.buttonText,
							onChange:                set('buttonText'),
							__nextHasNoMarginBottom: true,
						}),
						el(SelectControl, {
							label:                   __('Position', 'blazing-sun'),
							value:                   attributes.position,
							options:                 POSITIONS,
							onChange:                set('position'),
							__nextHasNoMarginBottom: true,
						})
					)
				),
				el('p', { style: { fontWeight: '600', margin: '0 0 8px' } },
					__('BS Popup', 'blazing-sun') + ': ' + (attributes.title || __('(no heading)', 'blazing-sun'))
				),
				el(InnerBlocks)
			);
		},

		save: function () {
			return el(InnerBlocks.Content);
		},
	});

})(window.wp);
