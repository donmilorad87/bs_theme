/**
 * Page Layout Panel — Block Editor Plugin (vanilla JS, no build step).
 *
 * "Page layout" panel in the Document sidebar of pages and posts: for each
 * sidebar As the global setting / Show / Hide and where its content comes
 * from (global sidebar or this page's own "BS Sidebar Content" block), plus
 * Full width. It shows what the page will look like, with the same rules as
 * BlazingSun\Sidebar\LayoutRules (global data in window.bsLayout).
 *
 * @package BlazingSun
 */
(function (wp, data) {
	'use strict';

	const el                         = wp.element.createElement;
	const registerPlugin             = wp.plugins.registerPlugin;
	const PluginDocumentSettingPanel = (wp.editor && wp.editor.PluginDocumentSettingPanel) || wp.editPost.PluginDocumentSettingPanel;
	const SelectControl              = wp.components.SelectControl;
	const ToggleControl              = wp.components.ToggleControl;
	const Notice                     = wp.components.Notice;
	const useSelect                  = wp.data.useSelect;
	const useDispatch                = wp.data.useDispatch;
	const createBlock                = wp.blocks.createBlock;
	const __                         = wp.i18n.__;

	const BLOCK_NAME = 'blazing-sun/sidebar-content';
	const MAX_BLOCKS = 200;

	if (!data || !data.sides) {
		return;
	}

	function hasOwnBlock(blocks, side) {
		for (let i = 0; i < blocks.length && i < MAX_BLOCKS; i++) {
			const position = (blocks[i].attributes && blocks[i].attributes.position) || 'left';
			if (blocks[i].name === BLOCK_NAME && position === side) {
				return true;
			}
		}
		return false;
	}

	function pageType(postType, template, postId) {
		if (postType === 'post') {
			return 'post';
		}
		if (postId === data.postsPage) {
			return 'archive';
		}
		return data.templatesWithout.indexOf(template) === -1 ? 'page' : 'none';
	}

	/* Same rule as LayoutRules::visible(). */
	function visible(side, type, override, fullWidth) {
		if (override === 'show' || override === 'hide') {
			return override === 'show';
		}
		const global = data.sides[side];
		return !fullWidth && global.enabled && global.types.indexOf(type) !== -1;
	}

	function summary(side, isVisible, source, ownBlock) {
		if (!isVisible) {
			return __('not shown', 'blazing-sun');
		}
		if (source === 'page') {
			return ownBlock ? __("this page's own content", 'blazing-sun') : __('empty: add blocks to the "BS Sidebar Content" block of this page', 'blazing-sun');
		}
		return data.sides[side].hasGlobal ? __('global sidebar', 'blazing-sun') : __('global sidebar (nothing written yet)', 'blazing-sun');
	}

	function SideControls(props) {
		const side    = props.side;
		const meta    = props.meta;
		const key     = 'bs_layout_' + side;
		const inherit = visible(side, props.type, '', props.fullWidth);

		const children = [
			el(SelectControl, {
				key:      'show',
				label:    side === 'left' ? __('Left sidebar', 'blazing-sun') : __('Right sidebar', 'blazing-sun'),
				value:    meta[key] || '',
				options:  [
					{ value: '', label: inherit ? __('As the global setting (shown here)', 'blazing-sun') : __('As the global setting (hidden here)', 'blazing-sun') },
					{ value: 'show', label: __('Show', 'blazing-sun') },
					{ value: 'hide', label: __('Hide', 'blazing-sun') },
				],
				onChange: function (value) {
					props.setMeta(key, value);
				},
				__nextHasNoMarginBottom: true,
			}),
		];

		if (meta[key] !== 'hide') {
			children.push(el(SelectControl, {
				key:      'content',
				label:    __('Content', 'blazing-sun'),
				value:    meta[key + '_content'] || '',
				options:  [
					{ value: '', label: __('Global sidebar', 'blazing-sun') },
					{ value: 'page', label: __("This page's own content", 'blazing-sun') },
				],
				onChange: function (value) {
					props.setMeta(key + '_content', value);
					if (value === 'page' && !props.ownBlock) {
						props.insertOwnBlock(side);
					}
				},
				__nextHasNoMarginBottom: true,
			}));
		}

		return el('div', { className: 'bs-layout-panel__side' }, children);
	}

	function PageLayoutPanel() {
		const state = useSelect(function (select) {
			const editor = select('core/editor');
			return {
				meta:     editor.getEditedPostAttribute('meta') || {},
				postType: editor.getCurrentPostType(),
				postId:   editor.getCurrentPostId(),
				template: editor.getEditedPostAttribute('template') || '',
				blocks:   select('core/block-editor').getBlocks(),
			};
		}, []);
		const editPost    = useDispatch('core/editor').editPost;
		const insertBlock = useDispatch('core/block-editor').insertBlock;

		const meta      = state.meta;
		const fullWidth = meta.bs_layout_full_width === 'on';
		const type      = pageType(state.postType, state.template, state.postId);

		function setMeta(key, value) {
			const update  = {};
			update[key] = value;
			editPost({ meta: update });
		}

		function insertOwnBlock(side) {
			insertBlock(createBlock(BLOCK_NAME, { position: side }));
		}

		const lines = ['left', 'right'].map(function (side) {
			const key = 'bs_layout_' + side;
			const label = side === 'left' ? __('Left sidebar', 'blazing-sun') : __('Right sidebar', 'blazing-sun');
			return el('li', { key: side }, label + ': ' + summary(side, visible(side, type, meta[key] || '', fullWidth), meta[key + '_content'] || '', hasOwnBlock(state.blocks, side)));
		});

		return el(PluginDocumentSettingPanel, { name: 'bs-sb-settings', title: __('Page layout', 'blazing-sun'), icon: 'columns' },
			el(Notice, { status: 'info', isDismissible: false, className: 'bs-layout-panel__summary' },
				el('strong', null, __('On this page', 'blazing-sun')),
				el('ul', null, lines)
			),
			['left', 'right'].map(function (side) {
				return el(SideControls, {
					key:            side,
					side:           side,
					meta:           meta,
					type:           type,
					fullWidth:      fullWidth,
					ownBlock:       hasOwnBlock(state.blocks, side),
					setMeta:        setMeta,
					insertOwnBlock: insertOwnBlock,
				});
			}),
			el(ToggleControl, {
				label:    __('Full width', 'blazing-sun'),
				help:     __('The content uses the whole window width. Both sidebars are hidden unless set to "Show" above.', 'blazing-sun'),
				checked:  fullWidth,
				onChange: function (checked) {
					setMeta('bs_layout_full_width', checked ? 'on' : '');
				},
				__nextHasNoMarginBottom: true,
			}),
			el('p', { className: 'bs-layout-panel__links' },
				el('a', { href: data.sidebarsUrl, target: '_blank', rel: 'noopener' }, __('Edit the global sidebars', 'blazing-sun')),
				' · ',
				el('a', { href: data.settingsUrl, target: '_blank', rel: 'noopener' }, __('Where they show', 'blazing-sun'))
			)
		);
	}

	registerPlugin('bs-sb-settings', {
		render: PageLayoutPanel,
		icon:   null,
	});
})(window.wp, window.bsLayout);
