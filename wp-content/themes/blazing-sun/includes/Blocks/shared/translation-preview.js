/**
 * Translation Preview — Block Editor Plugin (vanilla JS).
 *
 * Adds a "Translation Preview" sidebar panel listing all translations
 * found in the current post.
 *
 * Depends on window.bsEditorTranslator (editor-translator.js).
 *
 * @package BlazingSun
 */
(function (wp) {
	'use strict';

	if ( ! wp.editPost || ! wp.editPost.PluginDocumentSettingPanel ) {
		return;
	}

	const el                        = wp.element.createElement;
	const useMemo                   = wp.element.useMemo;
	const useSelect                 = wp.data.useSelect;
	const registerPlugin            = wp.plugins.registerPlugin;
	const PluginDocumentSettingPanel = wp.editPost.PluginDocumentSettingPanel;
	const __                        = wp.i18n.__;

	const MAX_BLOCKS_SCAN    = 500;
	const MAX_PATTERNS_BLOCK = 50;
	const MAX_ATTR_SCAN      = 20;

	/**
	 * Coerce an attribute value to a plain string.
	 * Handles both plain strings and WP 6.2+ RichTextData objects
	 * (which have toString/valueOf but typeof === 'object').
	 *
	 * @param {*} val Attribute value.
	 * @return {string} Plain string or empty string.
	 */
	function attrToString(val) {
		if (typeof val === 'string') {
			return val;
		}

		/* RichTextData: has toString() that returns HTML string */
		if (val && typeof val === 'object' && typeof val.toString === 'function' && val.toString !== Object.prototype.toString) {
			return val.toString();
		}

		return '';
	}

	/**
	 * Extract all attribute values from a block that might
	 * contain bs_translate() patterns. Handles plain strings
	 * and RichTextData objects. Scans all attributes to support
	 * any block type (core/paragraph, core/details, etc.).
	 *
	 * @param {string} blockName  Block type name.
	 * @param {Object} attributes Block attributes.
	 * @return {string} Concatenated text or empty string.
	 */
	function extractText(blockName, attributes) {
		if (!attributes) {
			return '';
		}

		const parts = [];
		const keys  = Object.keys(attributes);
		const limit = Math.min(keys.length, MAX_ATTR_SCAN);

		for (let i = 0; i < limit; i++) {
			const str = attrToString(attributes[keys[i]]);
			if (str && str.indexOf('bs_translate(') !== -1) {
				parts.push(str);
			}
		}

		return parts.join(' ');
	}

	/* ── Sidebar panel: list all translations ──────────────── */

	function TranslationPreviewPanel() {
		const blocks = useSelect(function (select) {
			return select('core/block-editor').getBlocks();
		}, []);

		const allPatterns = useMemo(function () {
			if (!window.bsEditorTranslator || !blocks) {
				return [];
			}

			const results = [];
			let scanned = 0;
			const stack   = blocks.slice();

			while (stack.length > 0 && scanned < MAX_BLOCKS_SCAN) {
				const block = stack.shift();
				scanned++;

				const text = extractText(block.name, block.attributes);

				if (text && text.indexOf('bs_translate(') !== -1) {
					const found = window.bsEditorTranslator.findPatterns(text);
					const limit = Math.min(found.length, MAX_PATTERNS_BLOCK);

					for (let j = 0; j < limit; j++) {
						results.push(found[j]);
					}
				}

				/* Add inner blocks to scan */
				if (block.innerBlocks && block.innerBlocks.length > 0) {
					const innerLimit = Math.min(block.innerBlocks.length, MAX_BLOCKS_SCAN - scanned);
					for (let k = 0; k < innerLimit; k++) {
						stack.push(block.innerBlocks[k]);
					}
				}
			}

			return results;
		}, [blocks]);

		/* Don't render panel when no patterns exist */
		if (!allPatterns || allPatterns.length === 0) {
			return null;
		}

		const items = [];

		for (let i = 0; i < allPatterns.length; i++) {
			items.push(
				el('li', {
					key:       'item-' + i,
					className: 'bs-translation-preview-panel__item'
				},
					el('span', {
						className: 'bs-translation-preview-panel__key'
					}, allPatterns[i].key),
					el('span', {
						className: 'bs-translation-preview-panel__resolved'
					},
						el('span', {
							className: 'bs-translation-preview-panel__resolved-arrow'
						}, '\u2192'),
						allPatterns[i].resolved
					)
				)
			);
		}

		return el(PluginDocumentSettingPanel, {
			name:  'bs-translation-preview',
			title: __('Translation Preview', 'blazing-sun'),
			icon:  'translation'
		},
			el('ul', { className: 'bs-translation-preview-panel__list' }, items)
		);
	}

	registerPlugin('bs-translation-preview', {
		render: TranslationPreviewPanel,
		icon:   null
	});

})(window.wp);
