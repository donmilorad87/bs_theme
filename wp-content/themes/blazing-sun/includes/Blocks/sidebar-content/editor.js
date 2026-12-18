/**
 * Sidebar Content Block — Editor (vanilla JS).
 *
 * Provides a container with InnerBlocks for custom sidebar content.
 * Position attribute (left/right) is controlled via InspectorControls.
 * Warns if duplicate blocks share the same position.
 *
 * @package BlazingSun
 */
(function (wp) {
	'use strict';

	const el                = wp.element.createElement;
	const registerBlockType = wp.blocks.registerBlockType;
	const InnerBlocks       = wp.blockEditor.InnerBlocks;
	const InspectorControls = wp.blockEditor.InspectorControls;
	const useBlockProps      = wp.blockEditor.useBlockProps;
	const PanelBody         = wp.components.PanelBody;
	const SelectControl     = wp.components.SelectControl;
	const Notice            = wp.components.Notice;
	const useSelect         = wp.data.useSelect;
	const __                = wp.i18n.__;

	const POSITION_OPTIONS = [
		{ label: __('Left Sidebar', 'blazing-sun'),  value: 'left' },
		{ label: __('Right Sidebar', 'blazing-sun'), value: 'right' },
	];

	const MAX_BLOCKS_SCAN = 200;

	registerBlockType('blazing-sun/sidebar-content', {
		edit: function (props) {
			const position = props.attributes.position;

			const blockProps = useBlockProps({
				className: 'bs-sb-content-editor bs-sb-content-editor--' + position,
			});

			const hasDuplicate = useSelect(function (select) {
				const blocks = select('core/block-editor').getBlocks();
				let found  = 0;
				const limit  = Math.min(blocks.length, MAX_BLOCKS_SCAN);

				for (let i = 0; i < limit; i++) {
					if (blocks[i].name !== 'blazing-sun/sidebar-content') {
						continue;
					}
					if (blocks[i].attributes.position !== position) {
						continue;
					}
					found++;
					if (found > 1) {
						return true;
					}
				}

				return false;
			}, [position]);

			const positionLabel = position === 'left'
				? __('Left Sidebar', 'blazing-sun')
				: __('Right Sidebar', 'blazing-sun');

			let duplicateNotice = null;
			if (hasDuplicate) {
				duplicateNotice = el(Notice, {
					status:      'warning',
					isDismissible: false,
					className:   'bs-sb-content-editor__notice',
				}, __('Multiple sidebar content blocks share this position. Only the first will be used.', 'blazing-sun'));
			}

			return el('div', blockProps,
				el(InspectorControls, null,
					el(PanelBody, {
						title:       __('Sidebar Position', 'blazing-sun'),
						initialOpen: true,
					},
						el(SelectControl, {
							label:    __('Position', 'blazing-sun'),
							value:    position,
							options:  POSITION_OPTIONS,
							onChange: function (val) {
								props.setAttributes({ position: val });
							},
						})
					)
				),
				el('div', { className: 'bs-sb-content-editor__header' },
					el('span', {
						className: 'bs-sb-content-editor__label',
					}, positionLabel + ' ' + __('Content', 'blazing-sun'))
				),
				duplicateNotice,
				el('div', { className: 'bs-sb-content-editor__body' },
					el(InnerBlocks, {
						templateLock: false,
					})
				)
			);
		},

		save: function () {
			return el(InnerBlocks.Content);
		},
	});

})(window.wp);
