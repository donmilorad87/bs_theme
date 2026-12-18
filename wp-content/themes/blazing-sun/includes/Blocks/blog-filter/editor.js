/**
 * BS Blog Filter Block — Editor (vanilla JS).
 *
 * Dynamic block: save() returns null.
 */
(function (wp) {
    'use strict';

    const el = wp.element.createElement;
    const Fragment = wp.element.Fragment;
    const registerBlockType = wp.blocks.registerBlockType;
    const useBlockProps = wp.blockEditor.useBlockProps;
    const InspectorControls = wp.blockEditor.InspectorControls;
    const PanelBody = wp.components.PanelBody;
    const RangeControl = wp.components.RangeControl;
    const Disabled = wp.components.Disabled;
    const ServerSideRender = wp.serverSideRender;
    const __ = wp.i18n.__;

    registerBlockType('blazing-sun/blog-filter', {
        edit: function (props) {
            const attrs = props.attributes;
            const setAttributes = props.setAttributes;
            const itemsPerPage = attrs.itemsPerPage || 16;

            const blockProps = useBlockProps({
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
