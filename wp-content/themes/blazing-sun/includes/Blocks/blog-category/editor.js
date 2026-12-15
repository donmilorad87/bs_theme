/**
 * BS Blog Category Block — Editor (vanilla JS).
 *
 * Dynamic block: save() returns null.
 */
(function (wp) {
    'use strict';

    var el = wp.element.createElement;
    var Fragment = wp.element.Fragment;
    var useState = wp.element.useState;
    var useEffect = wp.element.useEffect;
    var registerBlockType = wp.blocks.registerBlockType;
    var useBlockProps = wp.blockEditor.useBlockProps;
    var InspectorControls = wp.blockEditor.InspectorControls;
    var PanelBody = wp.components.PanelBody;
    var RangeControl = wp.components.RangeControl;
    var Disabled = wp.components.Disabled;
    var ServerSideRender = wp.serverSideRender;
    var SelectControl = wp.components.SelectControl;
    var Spinner = wp.components.Spinner;
    var __ = wp.i18n.__;
    var apiFetch = wp.apiFetch;

    registerBlockType('blazing-sun/blog-category', {
        edit: function (props) {
            var attrs = props.attributes;
            var setAttributes = props.setAttributes;
            var itemsPerPage = attrs.itemsPerPage || 16;
            var fixedCategoryId = attrs.fixedCategoryId || 0;

            var _useState = useState([]);
            var categories = _useState[0];
            var setCategories = _useState[1];
            var _useState2 = useState(true);
            var loading = _useState2[0];
            var setLoading = _useState2[1];

            useEffect(function () {
                var isMounted = true;
                apiFetch({ path: '/wp/v2/categories?per_page=100&orderby=name&order=asc' })
                    .then(function (data) {
                        if (!isMounted) {
                            return;
                        }
                        setCategories(Array.isArray(data) ? data : []);
                        setLoading(false);
                    })
                    .catch(function () {
                        if (!isMounted) {
                            return;
                        }
                        setCategories([]);
                        setLoading(false);
                    });
                return function () { isMounted = false; };
            }, []);

            var options = [{ label: __('Select category', 'blazing-sun'), value: 0 }];
            if (Array.isArray(categories)) {
                categories.forEach(function (term) {
                    options.push({ label: term.name, value: term.id });
                });
            }

            var blockProps = useBlockProps({
                className: 'bs-blog-block-editor',
            });

            return el(Fragment, null,
                el(InspectorControls, null,
                    el(PanelBody, { title: __('Blog Settings', 'blazing-sun') },
                        loading ? el('div', { className: 'bs-blog-block-editor__loading' }, el(Spinner, null), __('Loading categories…', 'blazing-sun'))
                            : el(SelectControl, {
                                label: __('Fixed Category', 'blazing-sun'),
                                value: fixedCategoryId,
                                options: options,
                                onChange: function (value) {
                                    setAttributes({ fixedCategoryId: parseInt(value, 10) || 0 });
                                }
                            }),
                        el(RangeControl, {
                            label: __('Posts per page', 'blazing-sun'),
                            value: itemsPerPage,
                            min: 4,
                            max: 40,
                            step: 1,
                            onChange: function (value) {
                                setAttributes({ itemsPerPage: value || 16 });
                            }
                        })
                    )
                ),
                el('div', blockProps,
                    fixedCategoryId
                        ? el(Disabled, null, el(ServerSideRender, { block: 'blazing-sun/blog-category', attributes: attrs }))
                        : el('p', { className: 'bs-blog-block-editor__warning' }, __('Select a category in the block settings.', 'blazing-sun'))
                )
            );
        },

        save: function () {
            return null;
        },
    });

})(window.wp);
