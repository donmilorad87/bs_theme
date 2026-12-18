/**
 * Admin Page Block — Editor (vanilla JS).
 *
 * Placeholder-only block. When present on a page, non-admin users
 * are redirected away on the frontend.
 *
 * @package BlazingSun
 */
(function (wp) {
	'use strict';

	const el                = wp.element.createElement;
	const registerBlockType = wp.blocks.registerBlockType;
	const useBlockProps     = wp.blockEditor.useBlockProps;
	const __                = wp.i18n.__;

	registerBlockType('blazing-sun/admin-page', {
		edit: function () {
			const blockProps = useBlockProps({
				className: 'bs-access-block bs-access-block--admin',
				style: {
					padding:      '16px 20px',
					background:   '#fff3e0',
					border:       '2px dashed #e65100',
					borderRadius: '6px',
					display:      'flex',
					alignItems:   'center',
					gap:          '10px',
				},
			});

			return el('div', blockProps,
				el('span', {
					className: 'dashicons dashicons-shield',
					style: { fontSize: '22px', color: '#e65100' },
				}),
				el('span', { style: { fontWeight: '600', color: '#bf360c' } },
					__('BS Admin Page', 'blazing-sun')
				),
				el('span', { style: { color: '#555', marginLeft: '4px' } },
					__('— Only administrators can view this page.', 'blazing-sun')
				)
			);
		},

		save: function () {
			return null;
		},
	});

})(window.wp);
