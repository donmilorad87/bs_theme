/**
 * Site Element Block — Editor.
 *
 * The element is drawn by PHP (it depends on menus, language and theme
 * settings), so the editor asks the server for the same markup and shows it.
 * The element picker sits in the block sidebar.
 *
 * @package BlazingSun
 */
(function (wp) {
	'use strict';

	const el                = wp.element.createElement;
	const registerBlockType = wp.blocks.registerBlockType;
	const useBlockProps     = wp.blockEditor.useBlockProps;
	const InspectorControls = wp.blockEditor.InspectorControls;
	const PanelBody         = wp.components.PanelBody;
	const ServerSideRender  = wp.serverSideRender;
	const SelectControl     = wp.components.SelectControl;
	const __                = wp.i18n.__;

	const ELEMENTS = [
		{ value: 'logo', label: __('Logo', 'blazing-sun') },
		{ value: 'topbar-contact', label: __('Top bar text and phone', 'blazing-sun') },
		{ value: 'main-menu', label: __('Main menu', 'blazing-sun') },
		{ value: 'top-bar-menu', label: __('Top bar menu', 'blazing-sun') },
		{ value: 'footer-menu', label: __('Footer menu', 'blazing-sun') },
		{ value: 'auth-links', label: __('Sign-in links', 'blazing-sun') },
		{ value: 'language-switcher', label: __('Language switcher', 'blazing-sun') },
		{ value: 'search', label: __('Search', 'blazing-sun') },
		{ value: 'theme-toggle', label: __('Dark mode switch', 'blazing-sun') },
		{ value: 'breadcrumbs', label: __('Breadcrumbs', 'blazing-sun') },
		{ value: 'copyright', label: __('Copyright text', 'blazing-sun') },
		{ value: 'back-to-top', label: __('Back to top button', 'blazing-sun') },
		{ value: 'author-profile', label: __('Author profile (author pages)', 'blazing-sun') },
		{ value: 'contact-section', label: __('Contact form and contact details', 'blazing-sun') },
	];

	registerBlockType('blazing-sun/site-element', {
		edit: function (props) {
			const element = props.attributes.element;
			const label   = ELEMENTS.filter(function (item) {
				return item.value === element;
			})[0];

			function placeholder() {
				return el('span', { style: { padding: '4px 8px', border: '1px dashed #949494', opacity: 0.7 } }, label ? label.label : element);
			}

			return el('div', useBlockProps(),
				el(InspectorControls, null,
					el(PanelBody, { title: __('BS Site Element', 'blazing-sun') },
						el(SelectControl, {
							label:                   __('Element', 'blazing-sun'),
							value:                   element,
							options:                 ELEMENTS,
							onChange:                function (value) {
								props.setAttributes({ element: value });
							},
							__nextHasNoMarginBottom: true,
						})
					)
				),
				// Links and buttons in the preview must not navigate away from the editor.
				el('div', { style: { display: 'contents', pointerEvents: 'none' } },
					el(ServerSideRender, {
						block:                    'blazing-sun/site-element',
						attributes:               props.attributes,
						EmptyResponsePlaceholder: placeholder,
					})
				)
			);
		},

		save: function () {
			return null;
		},
	});

})(window.wp);
