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
    var Disabled = wp.components.Disabled;
    var ServerSideRender = wp.serverSideRender;
    var __ = wp.i18n.__;

    registerBlockType('blazing-sun/blog-filter', {
        edit: function (props) {
            var attrs = props.attributes;
            var setAttributes = props.setAttributes;
            var itemsPerPage = attrs.itemsPerPage || 16;

            var blockProps = useBlockProps({
                className: 'bs-blog-block-editor',
            });

            return el(Fragment, null,
                el(InspectorControls, null,
                    el(PanelBody, { title: __('Blog Settings', 'blazing-sun') },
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
                    el(Disabled, null,
                        el(ServerSideRender, { block: 'blazing-sun/blog-filter', attributes: attrs })
                    )
                )
            );
        },

        save: function () {
            return null;
        },
    });

})(window.wp);
