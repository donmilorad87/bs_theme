/**
 * Protected Page Block — Editor (vanilla JS).
 *
 * Placeholder-only block. When present on a page, guests
 * are redirected to the login page on the frontend.
 *
 * @package BlazingSun
 */
(function (wp) {
	'use strict';

	const el                = wp.element.createElement;
	const registerBlockType = wp.blocks.registerBlockType;
	const useBlockProps     = wp.blockEditor.useBlockProps;
	const __                = wp.i18n.__;

	registerBlockType('blazing-sun/protected-page', {
		edit: function () {
			const blockProps = useBlockProps({
				className: 'bs-access-block bs-access-block--protected',
				style: {
					padding:      '16px 20px',
					background:   '#e3f2fd',
					border:       '2px dashed #1976d2',
					borderRadius: '6px',
					display:      'flex',
					alignItems:   'center',
					gap:          '10px',
				},
			});

			return el('div', blockProps,
				el('span', {
					className: 'dashicons dashicons-lock',
					style: { fontSize: '22px', color: '#1565c0' },
				}),
				el('span', { style: { fontWeight: '600', color: '#0d47a1' } },
					__('BS Protected Page', 'blazing-sun')
				),
				el('span', { style: { color: '#555', marginLeft: '4px' } },
					__('— Only logged-in users can view this page.', 'blazing-sun')
				)
			);
		},

		save: function () {
			return null;
		},
	});

})(window.wp);
