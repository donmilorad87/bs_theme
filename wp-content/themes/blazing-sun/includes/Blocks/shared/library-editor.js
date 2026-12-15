/**
 * Block library — one editor for every block in includes/Blocks/library/.
 *
 * A library block has no editor script of its own. Its block.json lists the
 * fields it needs under "bsFields"; this script builds the sidebar controls
 * from that list and shows the block exactly as PHP renders it.
 *
 * Field types: text, textarea, url, number, toggle, select (options),
 * image (stores <key>Id + <key>Url) and repeater (fields, addLabel).
 *
 * @package BlazingSun
 */
(function (wp, library) {
	'use strict';

	var el                = wp.element.createElement;
	var Fragment          = wp.element.Fragment;
	var __                = wp.i18n.__;
	var blockEditor       = wp.blockEditor;
	var components        = wp.components;
	var ServerSideRender  = wp.serverSideRender;
	var MAX_REPEATER_ROWS = 100;

	function patch(key, value) {
		var out  = {};
		out[key] = value;
		return out;
	}

	function imageControl(field, values, change) {
		var url = values[field.key + 'Url'] || '';

		function set(id, src) {
			var next                 = {};
			next[field.key + 'Id']  = id;
			next[field.key + 'Url'] = src;
			change(next);
		}

		return el('div', { key: field.key, style: { marginBottom: '16px' } },
			el('div', { style: { marginBottom: '8px' } }, field.label),
			url ? el('img', { src: url, alt: '', style: { display: 'block', maxWidth: '100%', maxHeight: '120px', marginBottom: '8px' } }) : null,
			el(blockEditor.MediaUploadCheck, null,
				el(blockEditor.MediaUpload, {
					allowedTypes: ['image'],
					value:        values[field.key + 'Id'] || 0,
					onSelect:     function (media) {
						set(media.id, media.url);
					},
					render:       function (media) {
						return el(Fragment, null,
							el(components.Button, { variant: 'secondary', onClick: media.open },
								url ? __('Replace', 'blazing-sun') : __('Select image', 'blazing-sun')),
							url ? el(components.Button, { variant: 'link', isDestructive: true, onClick: function () {
								set(0, '');
							} }, __('Remove', 'blazing-sun')) : null
						);
					},
				})
			)
		);
	}

	function repeaterControl(field, values, change) {
		var rows = Array.isArray(values[field.key]) ? values[field.key] : [];

		function setRows(next) {
			change(patch(field.key, next));
		}

		function move(index, delta) {
			var next            = rows.slice();
			var item            = next[index];
			next[index]         = next[index + delta];
			next[index + delta] = item;
			setRows(next);
		}

		return el(components.PanelBody, { key: field.key, title: field.label, initialOpen: false },
			rows.map(function (row, index) {
				return el('div', { key: index, style: { borderBottom: '1px solid #ddd', marginBottom: '16px', paddingBottom: '8px' } },
					controls(field.fields, row, function (changed) {
						setRows(rows.map(function (item, i) {
							return i === index ? Object.assign({}, item, changed) : item;
						}));
					}),
					el(components.Button, { variant: 'tertiary', disabled: index === 0, onClick: function () {
						move(index, -1);
					} }, '↑'),
					el(components.Button, { variant: 'tertiary', disabled: index === rows.length - 1, onClick: function () {
						move(index, 1);
					} }, '↓'),
					el(components.Button, { variant: 'link', isDestructive: true, onClick: function () {
						setRows(rows.filter(function (_item, i) {
							return i !== index;
						}));
					} }, __('Remove', 'blazing-sun'))
				);
			}),
			el(components.Button, { variant: 'primary', disabled: rows.length >= MAX_REPEATER_ROWS, onClick: function () {
				setRows(rows.concat([{}]));
			} }, field.addLabel || __('Add item', 'blazing-sun'))
		);
	}

	function control(field, values, change) {
		var common = {
			key:                     field.key,
			label:                   field.label,
			help:                    field.help,
			__nextHasNoMarginBottom: true,
			onChange:                function (value) {
				change(patch(field.key, value));
			},
		};
		var value  = values[field.key];

		switch (field.type) {
			case 'textarea':
				return el(components.TextareaControl, Object.assign(common, { value: value || '' }));
			case 'toggle':
				return el(components.ToggleControl, Object.assign(common, { checked: !!value }));
			case 'select':
				return el(components.SelectControl, Object.assign(common, { value: value, options: field.options || [] }));
			case 'number':
				return el(components.TextControl, Object.assign(common, {
					type:     'number',
					value:    value === undefined ? '' : value,
					onChange: function (next) {
						change(patch(field.key, next === '' ? 0 : Number(next)));
					},
				}));
			case 'image':
				return imageControl(field, values, change);
			case 'repeater':
				return repeaterControl(field, values, change);
			default:
				return el(components.TextControl, Object.assign(common, { type: field.type === 'url' ? 'url' : 'text', value: value || '' }));
		}
	}

	function controls(fields, values, change) {
		return (fields || []).map(function (field) {
			return el('div', { key: field.key, style: { marginBottom: '16px' } }, control(field, values, change));
		});
	}

	Object.keys(library).forEach(function (name) {
		var fields    = library[name];
		var simple    = fields.filter(function (field) {
			return field.type !== 'repeater';
		});
		var repeaters = fields.filter(function (field) {
			return field.type === 'repeater';
		});

		wp.blocks.registerBlockType(name, {
			edit: function (props) {
				return el('div', blockEditor.useBlockProps(),
					el(blockEditor.InspectorControls, null,
						simple.length ? el(components.PanelBody, { title: __('Content', 'blazing-sun') },
							controls(simple, props.attributes, props.setAttributes)) : null,
						repeaters.map(function (field) {
							return repeaterControl(field, props.attributes, props.setAttributes);
						})
					),
					// Links and buttons in the preview must not navigate away from the editor.
					el('div', { style: { pointerEvents: 'none' } },
						el(ServerSideRender, {
							block:                    name,
							attributes:               props.attributes,
							EmptyResponsePlaceholder: function () {
								return el(components.Placeholder, {
									label:        wp.blocks.getBlockType(name).title,
									instructions: __('Fill in this block in the sidebar.', 'blazing-sun'),
								});
							},
						})
					)
				);
			},

			save: function () {
				return null;
			},
		});
	});
})(window.wp, window.bsLibraryBlocks || {});
