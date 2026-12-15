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

	var el                = wp.element.createElement;
	var registerBlockType = wp.blocks.registerBlockType;
	var InnerBlocks       = wp.blockEditor.InnerBlocks;
	var InspectorControls = wp.blockEditor.InspectorControls;
	var useBlockProps      = wp.blockEditor.useBlockProps;
	var PanelBody         = wp.components.PanelBody;
	var SelectControl     = wp.components.SelectControl;
	var Notice            = wp.components.Notice;
	var useSelect         = wp.data.useSelect;
	var __                = wp.i18n.__;

	var POSITION_OPTIONS = [
		{ label: __('Left Sidebar', 'blazing-sun'),  value: 'left' },
		{ label: __('Right Sidebar', 'blazing-sun'), value: 'right' },
	];

	var MAX_BLOCKS_SCAN = 200;

	registerBlockType('blazing-sun/sidebar-content', {
		edit: function (props) {
			var position = props.attributes.position;
			var clientId = props.clientId;

			var blockProps = useBlockProps({
				className: 'bs-sb-content-editor bs-sb-content-editor--' + position,
			});

			var hasDuplicate = useSelect(function (select) {
				var blocks = select('core/block-editor').getBlocks();
				var count  = 0;
				var found  = 0;
				var limit  = Math.min(blocks.length, MAX_BLOCKS_SCAN);

				for (var i = 0; i < limit; i++) {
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

			var positionLabel = position === 'left'
				? __('Left Sidebar', 'blazing-sun')
				: __('Right Sidebar', 'blazing-sun');

			var duplicateNotice = null;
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
