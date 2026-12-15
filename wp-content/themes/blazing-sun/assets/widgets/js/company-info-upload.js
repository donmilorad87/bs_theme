/**
 * Company Info Widget — media upload handler.
 *
 * Handles the "Select Logo" and "Reset to Default" buttons
 * in the CompanyInfoWidget admin form. Uses event delegation
 * on document so dynamically-added widget forms (block editor,
 * Customizer) are handled automatically.
 */
(function () {
    'use strict';

    if (typeof jQuery === 'undefined') {
        return;
    }

    const $ = jQuery;

    /* -- Select Logo ---------------------------------------------------- */
    $(document)
        .off('click.bsUploadLogo', '.bs-upload-logo')
        .on('click.bsUploadLogo', '.bs-upload-logo', function (e) {
            e.preventDefault();

            if (typeof wp === 'undefined' || typeof wp.media !== 'function') {
                return;
            }

            const button      = $(this);
            const targetInput = $(button.data('target'));
            const preview     = $(button.data('preview'));
            const removeBtn   = button.siblings('.bs-remove-logo');
            const frameTitle  = button.data('frame-title') ?? 'Select Logo';
            const resetLabel  = button.data('reset-label') ?? 'Reset to Default';

            const frame = wp.media({
                title:    frameTitle,
                multiple: false,
                library:  { type: 'image' }
            });

            frame.on('select', () => {
                const attachment = frame.state().get('selection').first().toJSON();

                targetInput.val(attachment.id).trigger('change');

                const url = attachment.sizes?.thumbnail?.url ?? attachment.url;

                preview.attr('src', url).show();

                if (removeBtn.length) {
                    removeBtn.show();
                } else {
                    button.after(
                        `<button type="button" class="button bs-remove-logo"`
                        + ` data-target="${button.data('target')}"`
                        + ` data-preview="${button.data('preview')}"`
                        + ` data-customizer-logo="${button.data('customizer-logo') ?? ''}">`
                        + resetLabel
                        + `</button>`
                    );
                }

                button.siblings('em').hide();
            });

            frame.open();
        });

    /* -- Reset to Default ----------------------------------------------- */
    $(document)
        .off('click.bsRemoveLogo', '.bs-remove-logo')
        .on('click.bsRemoveLogo', '.bs-remove-logo', function (e) {
            e.preventDefault();

            const button         = $(this);
            const customizerLogo = button.data('customizer-logo');

            $(button.data('target')).val('0').trigger('change');

            if (customizerLogo) {
                $(button.data('preview')).attr('src', customizerLogo).show();
            } else {
                $(button.data('preview')).hide().attr('src', '');
            }

            button.remove();
        });
})();
