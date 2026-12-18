/**
 * BS Sidebar Block — Editor.
 *
 * Shows where the sidebar sits in a block template. Its content comes from
 * the page or from Appearance → Sidebars; the blocks placed inside are the
 * template's default, shown when neither has content.
 *
 * @package BlazingSun
 */
(function (wp) {
	'use strict';

	const el                = wp.element.createElement;
	const registerBlockType = wp.blocks.registerBlockType;
	const useBlockProps     = wp.blockEditor.useBlockProps;
	const InnerBlocks       = wp.blockEditor.InnerBlocks;
	const __                = wp.i18n.__;

	registerBlockType('blazing-sun/sidebar', {
		edit: function (props) {
			const label = props.attributes.position === 'right'
				? __('Right sidebar', 'blazing-sun')
				: __('Left sidebar', 'blazing-sun');

			return el('aside', useBlockProps({ className: 'bs-sb bs-sb--' + props.attributes.position }),
				el('p', { style: { fontSize: '12px', opacity: 0.7, margin: '0 0 8px' } },
					label + ' — ' + __('content from the page or Appearance → Sidebars; the blocks below show when there is none.', 'blazing-sun')
				),
				el(InnerBlocks, { templateLock: false })
			);
		},

		save: function () {
			return el(InnerBlocks.Content);
		},
	});
})(window.wp);
