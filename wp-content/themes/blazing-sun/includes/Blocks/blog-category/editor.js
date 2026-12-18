/**
 * BS Blog Category Block — Editor (vanilla JS).
 *
 * Dynamic block: save() returns null.
 */
(function (wp) {
    'use strict';

    const el = wp.element.createElement;
    const Fragment = wp.element.Fragment;
    const useState = wp.element.useState;
    const useEffect = wp.element.useEffect;
    const registerBlockType = wp.blocks.registerBlockType;
    const useBlockProps = wp.blockEditor.useBlockProps;
    const InspectorControls = wp.blockEditor.InspectorControls;
    const PanelBody = wp.components.PanelBody;
    const RangeControl = wp.components.RangeControl;
    const Disabled = wp.components.Disabled;
    const ServerSideRender = wp.serverSideRender;
    const SelectControl = wp.components.SelectControl;
    const Spinner = wp.components.Spinner;
    const __ = wp.i18n.__;
    const apiFetch = wp.apiFetch;

    registerBlockType('blazing-sun/blog-category', {
        edit: function (props) {
            const attrs = props.attributes;
            const setAttributes = props.setAttributes;
            const itemsPerPage = attrs.itemsPerPage || 16;
            const fixedCategoryId = attrs.fixedCategoryId || 0;

            const _useState = useState([]);
            const categories = _useState[0];
            const setCategories = _useState[1];
            const _useState2 = useState(true);
            const loading = _useState2[0];
            const setLoading = _useState2[1];

            useEffect(function () {
                let isMounted = true;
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

            const options = [{ label: __('Select category', 'blazing-sun'), value: 0 }];
            if (Array.isArray(categories)) {
                categories.forEach(function (term) {
                    options.push({ label: term.name, value: term.id });
                });
            }

            const blockProps = useBlockProps({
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
