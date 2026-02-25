/**
 * BS Blog Filter Block — Editor (vanilla JS).
 *
 * Dynamic block: save() returns null.
 */
(function (wp) {
    'use strict';

    var el = wp.element.createElement;
    var Fragment = wp.element.Fragment;
    var registerBlockType = wp.blocks.registerBlockType;
    var useBlockProps = wp.blockEditor.useBlockProps;
    var InspectorControls = wp.blockEditor.InspectorControls;
    var PanelBody = wp.components.PanelBody;
    var RangeControl = wp.components.RangeControl;
    var __ = wp.i18n.__;

    registerBlockType('ct-custom/blog-filter', {
        edit: function (props) {
            var attrs = props.attributes;
            var setAttributes = props.setAttributes;
            var itemsPerPage = attrs.itemsPerPage || 16;

            var blockProps = useBlockProps({
                className: 'ct-blog-block-editor',
            });

            return el(Fragment, null,
                el(InspectorControls, null,
                    el(PanelBody, { title: __('Blog Settings', 'ct-custom') },
                        el(RangeControl, {
                            label: __('Posts per page', 'ct-custom'),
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
                    el('div', { className: 'ct-blog-block-editor__sidebar' },
                        el('strong', null, __('Filters', 'ct-custom')),
                        el('p', null, __('Categories and tags will appear here on the frontend.', 'ct-custom'))
                    ),
                    el('div', { className: 'ct-blog-block-editor__content' },
                        el('strong', null, __('Blog Posts', 'ct-custom')),
                        el('p', null, __('Posts will render here with pagination on the frontend.', 'ct-custom'))
                    )
                )
            );
        },

        save: function () {
            return null;
        },
    });

})(window.wp);
