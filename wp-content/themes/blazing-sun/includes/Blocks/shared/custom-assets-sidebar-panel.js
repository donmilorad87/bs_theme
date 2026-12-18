/**
 * Custom Assets Sidebar Panel — Block Editor Plugin (vanilla JS).
 *
 * Adds a PluginSidebar next to the SEO sidebar with two CodeMirror
 * instances (CSS + JS) wired to the `_bs_post_custom_css` / `_bs_post_custom_js`
 * post meta. CodeMirror syntax highlighting + CSSLint/JSHint error
 * squiggles are provided by WP core via wp_enqueue_code_editor().
 *
 * No JSX. No imports. IIFE pattern matching seo-sidebar-panel.js.
 *
 * @package BlazingSun
 */
(function (wp) {
	'use strict';

	if (!wp || !wp.plugins || !wp.element) {
		return;
	}

	const el             = wp.element.createElement;
	const Fragment       = wp.element.Fragment;
	const useRef         = wp.element.useRef;
	const useEffect      = wp.element.useEffect;
	const registerPlugin = wp.plugins.registerPlugin;
	/* WP 6.6+: PluginSidebar moved from wp.editPost to wp.editor */
	const PluginSidebar = (wp.editor && wp.editor.PluginSidebar) || (wp.editPost && wp.editPost.PluginSidebar);
	const PluginSidebarMoreMenuItem = (wp.editor && wp.editor.PluginSidebarMoreMenuItem) || (wp.editPost && wp.editPost.PluginSidebarMoreMenuItem);
	const useSelect   = wp.data.useSelect;
	const useDispatch = wp.data.useDispatch;
	const __          = wp.i18n.__;

	const SIDEBAR_NAME = 'bs-custom-assets-sidebar';
	const META_CSS     = '_bs_post_custom_css';
	const META_JS      = '_bs_post_custom_js';

	function getMeta(meta, key) {
		if (meta && typeof meta[key] === 'string') {
			return meta[key];
		}
		return '';
	}

	/**
	 * CodeMirror-backed textarea.
	 *
	 * Lifecycle:
	 *   mount   -> wp.codeEditor.initialize(textarea, settings)
	 *   change  -> onChange(cm.getValue())
	 *   value   -> if external value differs from cm.getValue(), cm.setValue()
	 *              (guards against re-render loop on our own edits).
	 *   unmount -> cm.toTextArea()
	 */
	function CodeEditor(props) {
		const type     = props.type;
		const value    = props.value || '';
		const onChange = props.onChange;

		const textareaRef = useRef(null);
		const cmRef       = useRef(null);
		const handlerRef  = useRef(onChange);

		handlerRef.current = onChange;

		useEffect(function () {
			const ta = textareaRef.current;
			if (!ta || !window.wp || !window.wp.codeEditor || typeof window.wp.codeEditor.initialize !== 'function') {
				return;
			}

			const all = window.bsCustomAssetsEditor || {};
			const settings = all[type];
			if (!settings) {
				return;
			}

			ta.value = value;

			let inst;
			try {
				inst = wp.codeEditor.initialize(ta, settings);
			} catch (error) {
				console.error('bs-custom-assets: code editor failed to start', error);
				return;
			}
			if (!inst || !inst.codemirror) {
				return;
			}

			cmRef.current = inst;

			inst.codemirror.on('change', function (cm) {
				if (typeof handlerRef.current === 'function') {
					handlerRef.current(cm.getValue());
				}
			});

			/* Force layout pass so CodeMirror measures gutters correctly
			   when the sidebar opens. */
			setTimeout(function () {
				if (cmRef.current) {
					cmRef.current.codemirror.refresh();
				}
			}, 50);

			return function () {
				if (cmRef.current && typeof cmRef.current.codemirror.toTextArea === 'function') {
					cmRef.current.codemirror.toTextArea();
				}
				cmRef.current = null;
			};
		}, []);

		useEffect(function () {
			if (!cmRef.current) {
				return;
			}
			const current = cmRef.current.codemirror.getValue();
			if (current !== value) {
				cmRef.current.codemirror.setValue(value);
			}
		}, [value]);

		return el('textarea', {
			ref:          textareaRef,
			defaultValue: value,
			className:    'bs-custom-assets-sidebar__ta',
		});
	}

	function CustomAssetsSidebarPanel() {
		const meta = useSelect(function (select) {
			return select('core/editor').getEditedPostAttribute('meta') || {};
		}, []);

		const editPost = useDispatch('core/editor');

		const css = getMeta(meta, META_CSS);
		const js  = getMeta(meta, META_JS);

		function updateMeta(key, value) {
			const update = {};
			update[key] = value;
			editPost.editPost({ meta: update });
		}

		return el(
			Fragment,
			null,
			el(PluginSidebarMoreMenuItem, {
				target: SIDEBAR_NAME,
				icon:   'editor-code',
			}, __('Custom CSS & JS', 'blazing-sun')),
			el(PluginSidebar, {
				name:  SIDEBAR_NAME,
				title: __('Custom CSS & JS', 'blazing-sun'),
				icon:  'editor-code',
			},
				el('div', { className: 'bs-custom-assets-sidebar' },
					el('p', { className: 'bs-custom-assets-sidebar__help' },
						__('Code entered here is emitted on the front-end of this page only, at the highest priority so it overrides theme and plugin CSS/JS.', 'blazing-sun')
					),
					el('label', { className: 'bs-custom-assets-sidebar__label' }, __('Custom CSS', 'blazing-sun')),
					el(CodeEditor, {
						type:     'css',
						value:    css,
						onChange: function (val) { updateMeta(META_CSS, val); },
					}),
					el('label', { className: 'bs-custom-assets-sidebar__label' }, __('Custom JavaScript', 'blazing-sun')),
					el(CodeEditor, {
						type:     'js',
						value:    js,
						onChange: function (val) { updateMeta(META_JS, val); },
					})
				)
			)
		);
	}

	registerPlugin('bs-custom-assets-sidebar', {
		render: CustomAssetsSidebarPanel,
		icon:   'editor-code',
	});

})(window.wp);
