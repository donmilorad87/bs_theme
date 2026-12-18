/**
 * Email blocks — Editor.
 *
 * The seven blocks an email template is built from. They exist only while
 * an email template is edited; PHP (Email\EmailBlockRenderer) turns each
 * one into a table with inline styles when the email is sent. Text may
 * hold placeholders such as {code} or {sender_name}.
 *
 * @package BlazingSun
 */
(function (wp) {
	'use strict';

	if (window.typenow !== 'bs_email_template') {
		return;
	}

	const el                = wp.element.createElement;
	const registerBlockType = wp.blocks.registerBlockType;
	const useBlockProps     = wp.blockEditor.useBlockProps;
	const RichText          = wp.blockEditor.RichText;
	const BlockControls     = wp.blockEditor.BlockControls;
	const AlignmentToolbar  = wp.blockEditor.AlignmentToolbar;
	const InspectorControls = wp.blockEditor.InspectorControls;
	const MediaUpload       = wp.blockEditor.MediaUpload;
	const MediaUploadCheck  = wp.blockEditor.MediaUploadCheck;
	const PanelBody         = wp.components.PanelBody;
	const TextControl       = wp.components.TextControl;
	const SelectControl     = wp.components.SelectControl;
	const RangeControl      = wp.components.RangeControl;
	const Button            = wp.components.Button;
	const __                = wp.i18n.__;
	const look              = window.bsEmailBlocks || {};
	const accent            = look.accent || '#ff6b35';
	const TEXT_FORMATS      = ['core/bold', 'core/italic', 'core/link'];

	function setter(props, key) {
		return function (value) {
			const next  = {};
			next[key] = value;
			props.setAttributes(next);
		};
	}

	function alignment(props) {
		return el(BlockControls, null,
			el(AlignmentToolbar, {
				value:    props.attributes.align,
				onChange: function (value) {
					props.setAttributes({ align: value || 'left' });
				},
			})
		);
	}

	function panel(title) {
		const controls = Array.prototype.slice.call(arguments, 1);
		return el(InspectorControls, null, el.apply(null, [PanelBody, { title: title }].concat(controls)));
	}

	function register(slug, edit) {
		registerBlockType('blazing-sun/email-' + slug, {
			edit: edit,
			save: function () {
				return null;
			},
		});
	}

	register('heading', function (props) {
		const level = props.attributes.level;
		return el('div', useBlockProps({ style: { textAlign: props.attributes.align } }),
			alignment(props),
			panel(__('Heading', 'blazing-sun'),
				el(SelectControl, {
					label:                   __('Size', 'blazing-sun'),
					value:                   String(level),
					options:                 [
						{ value: '1', label: __('Large', 'blazing-sun') },
						{ value: '2', label: __('Medium', 'blazing-sun') },
						{ value: '3', label: __('Small', 'blazing-sun') },
					],
					onChange:                function (value) {
						props.setAttributes({ level: Number(value) });
					},
					__nextHasNoMarginBottom: true,
				})
			),
			el(RichText, {
				tagName:        'h' + level,
				value:          props.attributes.content,
				onChange:       setter(props, 'content'),
				allowedFormats: [],
				placeholder:    __('Heading…', 'blazing-sun'),
				style:          { margin: 0, color: look.title || '#333333' },
			})
		);
	});

	register('text', function (props) {
		return el('div', useBlockProps({ style: { textAlign: props.attributes.align } }),
			alignment(props),
			el(RichText, {
				tagName:        'p',
				value:          props.attributes.content,
				onChange:       setter(props, 'content'),
				allowedFormats: TEXT_FORMATS,
				placeholder:    __('Text… You can use placeholders such as {site_name}.', 'blazing-sun'),
				style:          { margin: 0 },
			})
		);
	});

	register('button', function (props) {
		return el('div', useBlockProps({ style: { textAlign: props.attributes.align } }),
			alignment(props),
			panel(__('Button', 'blazing-sun'),
				el(TextControl, {
					label:                   __('Link', 'blazing-sun'),
					help:                    __('A full address, or a placeholder such as {site_url}.', 'blazing-sun'),
					value:                   props.attributes.url,
					onChange:                setter(props, 'url'),
					__nextHasNoMarginBottom: true,
				})
			),
			el(RichText, {
				tagName:        'span',
				value:          props.attributes.text,
				onChange:       setter(props, 'text'),
				allowedFormats: [],
				placeholder:    __('Button text…', 'blazing-sun'),
				style:          {
					display:      'inline-block',
					padding:      '12px 28px',
					borderRadius: '6px',
					background:   accent,
					color:        '#ffffff',
					fontWeight:   'bold',
				},
			})
		);
	});

	register('image', function (props) {
		const attributes = props.attributes;
		const picker     = el(MediaUploadCheck, null,
			el(MediaUpload, {
				allowedTypes: ['image'],
				onSelect:     function (media) {
					props.setAttributes({ url: media.url, alt: media.alt || '' });
				},
				render:       function (obj) {
					return el(Button, { variant: 'secondary', onClick: obj.open },
						attributes.url ? __('Replace picture', 'blazing-sun') : __('Choose picture', 'blazing-sun')
					);
				},
			})
		);

		return el('div', useBlockProps({ style: { textAlign: attributes.align } }),
			alignment(props),
			panel(__('Picture', 'blazing-sun'),
				el(TextControl, {
					label:                   __('Description (for people who cannot see the picture)', 'blazing-sun'),
					value:                   attributes.alt,
					onChange:                setter(props, 'alt'),
					__nextHasNoMarginBottom: true,
				}),
				el(RangeControl, {
					label:                   __('Width in pixels', 'blazing-sun'),
					value:                   attributes.width,
					min:                     16,
					max:                     536,
					onChange:                setter(props, 'width'),
					__nextHasNoMarginBottom: true,
				}),
				el(TextControl, {
					label:                   __('Link (optional)', 'blazing-sun'),
					value:                   attributes.href,
					onChange:                setter(props, 'href'),
					__nextHasNoMarginBottom: true,
				})
			),
			attributes.url
				? el('img', { src: attributes.url, alt: attributes.alt, width: attributes.width, style: { maxWidth: '100%', height: 'auto' } })
				: null,
			el('div', { style: { marginTop: attributes.url ? '8px' : 0 } }, picker)
		);
	});

	register('box', function (props) {
		const isQuote = props.attributes.variant === 'quote';
		const style   = isQuote
			? { background: '#f8f8f8', borderLeft: '4px solid ' + accent, padding: '16px', borderRadius: '4px', whiteSpace: 'pre-wrap' }
			: {
				display:       'inline-block',
				fontSize:      '32px',
				fontWeight:    'bold',
				letterSpacing: '8px',
				color:         accent,
				background:    '#f8f8f8',
				padding:       '16px 32px',
				borderRadius:  '8px',
				fontFamily:    'monospace',
			};

		return el('div', useBlockProps({ style: { textAlign: isQuote ? 'left' : 'center' } }),
			panel(__('Box', 'blazing-sun'),
				el(SelectControl, {
					label:                   __('Kind', 'blazing-sun'),
					value:                   props.attributes.variant,
					options:                 [
						{ value: 'code', label: __('Large code, e.g. {code}', 'blazing-sun') },
						{ value: 'quote', label: __('Quoted message, e.g. {message}', 'blazing-sun') },
					],
					onChange:                setter(props, 'variant'),
					__nextHasNoMarginBottom: true,
				})
			),
			el(RichText, {
				tagName:        'div',
				value:          props.attributes.content,
				onChange:       setter(props, 'content'),
				allowedFormats: [],
				placeholder:    isQuote ? '{message}' : '{code}',
				style:          style,
			})
		);
	});

	register('divider', function () {
		return el('div', useBlockProps(),
			el('hr', { style: { border: 0, borderTop: '1px solid ' + (look.border || '#e5e5e5'), margin: '8px 0' } })
		);
	});

	register('spacer', function (props) {
		return el('div', useBlockProps({ style: { height: props.attributes.height + 'px', background: 'repeating-linear-gradient(45deg,#f6f7f7,#f6f7f7 6px,#fff 6px,#fff 12px)' } }),
			panel(__('Space', 'blazing-sun'),
				el(RangeControl, {
					label:                   __('Height in pixels', 'blazing-sun'),
					value:                   props.attributes.height,
					min:                     4,
					max:                     100,
					onChange:                setter(props, 'height'),
					__nextHasNoMarginBottom: true,
				})
			)
		);
	});

})(window.wp);
