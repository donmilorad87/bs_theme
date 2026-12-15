/**
 * Widget Translation Picker.
 *
 * Adds a "Pick Key" button next to widget text inputs that opens
 * a searchable dropdown of available translation keys. Selecting
 * a key sets the input value to bs_translate('KEY').
 *
 * Shows a yellow preview element below the input with the resolved
 * translation text when the value contains a bs_translate() pattern.
 *
 * Uses event delegation on document so dynamically-added widget
 * forms (Customizer, block widget editor) work automatically.
 */
(function () {
    'use strict';

    if (typeof jQuery === 'undefined') {
        return;
    }

    const $ = jQuery;
    const MAX_VISIBLE_KEYS = 200;

    /**
     * Get the translation keys array from localized data.
     *
     * @return {string[]}
     */
    const getKeys = () => {
        if (typeof bsWidgetTranslationPicker !== 'undefined' && Array.isArray(bsWidgetTranslationPicker.keys)) {
            return bsWidgetTranslationPicker.keys;
        }
        return [];
    };

    /**
     * Resolve a bs_translate() pattern to its translated text.
     * Delegates to window.bsEditorTranslator if available.
     *
     * @param {string} value Input value (may contain bs_translate pattern).
     * @return {string|null} Resolved text, or null if not a pattern.
     */
    const resolveTranslation = (value) => {
        if (!value || !value.includes('bs_translate(')) {
            return null;
        }

        if (window.bsEditorTranslator?.resolve) {
            return window.bsEditorTranslator.resolve(value);
        }

        return null;
    };

    /**
     * Update or create the preview element for a .bs-wtp wrapper.
     *
     * @param {jQuery} $wrapper The .bs-wtp container.
     */
    const updatePreview = ($wrapper) => {
        const $target  = $wrapper.find('.bs-wtp__target');
        const value    = $target.val() ?? '';
        const resolved = resolveTranslation(value);

        let $preview = $wrapper.next('.bs-wtp__preview');

        if (resolved === null || resolved === value) {
            /* No bs_translate pattern or resolver unavailable — hide preview */
            if ($preview.length) {
                $preview.remove();
            }
            return;
        }

        if (!$preview.length) {
            $preview = $(
                '<div class="bs-wtp__preview">'
                    + '<span class="bs-wtp__preview-arrow">\u2192 </span>'
                    + '<span class="bs-wtp__preview-text"></span>'
                + '</div>'
            );
            $wrapper.after($preview);
        }

        $preview.find('.bs-wtp__preview-text').text(resolved);
    };

    /**
     * Render key list items into a dropdown <ul>.
     *
     * @param {jQuery}   $list  The <ul> element.
     * @param {string}   filter Search string (case-insensitive).
     */
    const renderKeys = ($list, filter) => {
        const keys   = getKeys();
        let html     = '';
        let count    = 0;
        const needle = (filter ?? '').toUpperCase();

        for (let i = 0; i < keys.length; i++) {
            if (count >= MAX_VISIBLE_KEYS) {
                break;
            }

            if (needle && !keys[i].toUpperCase().includes(needle)) {
                continue;
            }

            const safeKey = keys[i].replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
            html += `<li class="bs-wtp__key-item" data-key="${safeKey}">${safeKey}</li>`;
            count++;
        }

        if (count === 0) {
            html = '<li class="bs-wtp__no-results">No keys found</li>';
        }

        $list.html(html);
    };

    /* -- Toggle dropdown ------------------------------------------------ */
    $(document)
        .off('click.bsWtpToggle', '.bs-wtp__pick-btn')
        .on('click.bsWtpToggle', '.bs-wtp__pick-btn', function (e) {
            e.preventDefault();
            e.stopPropagation();

            const $wrapper  = $(this).closest('.bs-wtp');
            const $dropdown = $wrapper.find('.bs-wtp__dropdown');
            const $list     = $wrapper.find('.bs-wtp__key-list');
            const $search   = $wrapper.find('.bs-wtp__search');

            /* Close any other open dropdowns first */
            $('.bs-wtp__dropdown').not($dropdown).hide();

            if ($dropdown.is(':visible')) {
                $dropdown.hide();
                return;
            }

            $search.val('');
            renderKeys($list, '');
            $dropdown.show();
            $search.trigger('focus');
        });

    /* -- Search filter -------------------------------------------------- */
    $(document)
        .off('input.bsWtpSearch', '.bs-wtp__search')
        .on('input.bsWtpSearch', '.bs-wtp__search', function () {
            const $wrapper = $(this).closest('.bs-wtp');
            const $list    = $wrapper.find('.bs-wtp__key-list');

            renderKeys($list, $(this).val());
        });

    /* -- Select key ------------------------------------------------------ */
    $(document)
        .off('click.bsWtpSelect', '.bs-wtp__key-item')
        .on('click.bsWtpSelect', '.bs-wtp__key-item', function (e) {
            e.preventDefault();

            const $item    = $(this);
            const key      = $item.data('key');
            const $wrapper = $item.closest('.bs-wtp');
            const $target  = $wrapper.find('.bs-wtp__target');

            $target.val(`bs_translate('${key}')`).trigger('change');
            $wrapper.find('.bs-wtp__dropdown').hide();

            updatePreview($wrapper);
        });

    /* -- Update preview on manual input --------------------------------- */
    $(document)
        .off('input.bsWtpPreview change.bsWtpPreview', '.bs-wtp__target')
        .on('input.bsWtpPreview change.bsWtpPreview', '.bs-wtp__target', function () {
            const $wrapper = $(this).closest('.bs-wtp');
            updatePreview($wrapper);
        });

    /* -- Close on outside click ----------------------------------------- */
    $(document)
        .off('click.bsWtpOutside')
        .on('click.bsWtpOutside', (e) => {
            if (!$(e.target).closest('.bs-wtp').length) {
                $('.bs-wtp__dropdown').hide();
            }
        });

    /* -- Initialize previews for existing widgets on page load ---------- */
    $(() => {
        $('.bs-wtp').each(function () {
            updatePreview($(this));
        });
    });

    /* -- Re-initialize previews when widgets are updated (WP fires this) */
    $(document).on('widget-updated widget-added', () => {
        setTimeout(() => {
            $('.bs-wtp').each(function () {
                updatePreview($(this));
            });
        }, 100);
    });
})();
