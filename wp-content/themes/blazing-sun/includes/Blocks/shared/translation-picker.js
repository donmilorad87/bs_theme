/**
 * Translation Picker — Block Editor Component (vanilla JS).
 *
 * Provides a reusable translation key picker for Gutenberg blocks.
 * Supports singular, plural forms, and argumented translations.
 * Shows a live preview of the resolved translation.
 *
 * Usage in a block:
 *   window.bsTranslationPicker.createControl({
 *       label:    'Button Text',
 *       help:     'Optional help text.',
 *       value:    attrs.buttonText,
 *       onChange: function (val) { props.setAttributes({ buttonText: val }); }
 *   });
 *
 * @package BlazingSun
 */
(function (wp) {
    'use strict';

    const el            = wp.element.createElement;
    const Fragment      = wp.element.Fragment;
    const useState      = wp.element.useState;
    const TextControl   = wp.components.TextControl;
    const SelectControl = wp.components.SelectControl;
    const Button        = wp.components.Button;
    const Modal         = wp.components.Modal;
    const __            = wp.i18n.__;

    const MAX_DISPLAY_KEYS = 200;
    const MAX_PLACEHOLDERS = 10;

    /* ── Data helpers ──────────────────────────────── */

    /**
     * Get the translation keys list from PHP.
     *
     * @return {string[]}
     */
    function getKeys() {
        if (window.bsTranslationPickerData &&
            Array.isArray(window.bsTranslationPickerData.keys)) {
            return window.bsTranslationPickerData.keys;
        }

        return [];
    }

    /**
     * Get the full translations dictionary.
     *
     * @return {Object}
     */
    function getTranslations() {
        if (window.bsTranslationPreviewData &&
            window.bsTranslationPreviewData.translations) {
            return window.bsTranslationPreviewData.translations;
        }

        return {};
    }

    /**
     * Check if a translation key has plural forms (object value).
     *
     * @param {string} key
     * @return {boolean}
     */
    function keyHasForms(key) {
        const val = getTranslations()[key];

        return typeof val === 'object' && val !== null;
    }

    /**
     * Get available form names for a key.
     *
     * @param {string} key
     * @return {string[]}
     */
    function getAvailableForms(key) {
        const val = getTranslations()[key];

        if (typeof val !== 'object' || val === null) {
            return [];
        }

        return Object.keys(val);
    }

    /**
     * Detect ##placeholder## patterns in a key's translation strings.
     *
     * @param {string} key
     * @return {string[]} Unique placeholder names.
     */
    function detectPlaceholders(key) {
        const val     = getTranslations()[key];
        const strings = [];
        const seen    = {};
        const result  = [];

        if (typeof val === 'string') {
            strings.push(val);
        } else if (typeof val === 'object' && val !== null) {
            const keys = Object.keys(val);

            for (let i = 0; i < keys.length; i++) {
                if (typeof val[keys[i]] === 'string') {
                    strings.push(val[keys[i]]);
                }
            }
        }

        const re = /##([a-zA-Z0-9_]+)##/g;

        for (let j = 0; j < strings.length; j++) {
            let match;
            re.lastIndex = 0;

            while ((match = re.exec(strings[j])) !== null) {
                if (!seen[match[1]]) {
                    seen[match[1]] = true;
                    result.push(match[1]);

                    if (result.length >= MAX_PLACEHOLDERS) {
                        return result;
                    }
                }
            }
        }

        return result;
    }

    /**
     * Build a bs_translate() pattern string from key, args and form.
     *
     * @param {string} key
     * @param {Object} args  Placeholder → value map.
     * @param {string} form  Plural form name ('' for default/singular).
     * @return {string}
     */
    function buildPattern(key, args, form) {
        const parts = ["bs_translate('", key, "'"];

        /* Collect non-empty args */
        const argKeys  = Object.keys(args);
        const argParts = [];

        for (let i = 0; i < argKeys.length; i++) {
            if (args[argKeys[i]] !== '') {
                argParts.push("'" + argKeys[i] + "'=>'" + args[argKeys[i]] + "'");
            }
        }

        const hasArgs = argParts.length > 0;

        if (hasArgs || form) {
            parts.push(",[");
            parts.push(argParts.join(","));
            parts.push("]");

            if (form) {
                parts.push(",'" + form + "'");
            }
        }

        parts.push(")");

        return parts.join('');
    }

    /**
     * Resolve a pattern to its translated text.
     *
     * @param {string} pattern
     * @return {string}
     */
    function resolvePattern(pattern) {
        if (window.bsEditorTranslator) {
            return window.bsEditorTranslator.resolve(pattern);
        }

        return pattern;
    }

    /* ── Key filter ────────────────────────────────── */

    /**
     * Filter keys by search term.
     *
     * @param {string[]} allKeys
     * @param {string}   term
     * @return {string[]}
     */
    function filterKeys(allKeys, term) {
        if (!term) {
            return allKeys.length <= MAX_DISPLAY_KEYS
                ? allKeys
                : allKeys.slice(0, MAX_DISPLAY_KEYS);
        }

        const lower  = term.toLowerCase();
        const result = [];

        for (let i = 0; i < allKeys.length; i++) {
            if (allKeys[i].toLowerCase().indexOf(lower) !== -1) {
                result.push(allKeys[i]);

                if (result.length >= MAX_DISPLAY_KEYS) {
                    break;
                }
            }
        }

        return result;
    }

    /* ── Config panel (plural/args) ────────────────── */

    /**
     * Build the configuration panel for a key with forms/args.
     *
     * @param {Object} opts
     * @return {Object} React element.
     */
    function ConfigPanel(opts) {
        const key     = opts.configKey;
        const form    = opts.configForm;
        const args    = opts.configArgs;
        const setForm = opts.setForm;
        const setArgs = opts.setArgs;

        const forms        = getAvailableForms(key);
        const placeholders = detectPlaceholders(key);

        /* Form dropdown options */
        const formOptions = [
            { label: __('Default (singular)', 'blazing-sun'), value: '' }
        ];

        for (let i = 0; i < forms.length; i++) {
            formOptions.push({ label: forms[i], value: forms[i] });
        }

        /* Live preview */
        const pattern     = buildPattern(key, args, form);
        const resolved    = resolvePattern(pattern);
        const previewText = (resolved !== pattern)
            ? resolved
            : __('(no translation found)', 'blazing-sun');

        /* Arg text inputs */
        const argInputs = [];

        for (let j = 0; j < placeholders.length; j++) {
            (function (name) {
                argInputs.push(
                    el(TextControl, {
                        key:         'arg-' + name,
                        label:       name,
                        value:       args[name] || '',
                        placeholder: __('Value for ##', 'blazing-sun') + name + '##',
                        onChange:     function (val) {
                            const updated    = {};
                            const existKeys  = Object.keys(args);

                            for (let x = 0; x < existKeys.length; x++) {
                                updated[existKeys[x]] = args[existKeys[x]];
                            }

                            updated[name] = val;
                            setArgs(updated);
                        }
                    })
                );
            })(placeholders[j]);
        }

        return el('div', { className: 'bs-tp-config' },

            /* Back button */
            el(Button, {
                variant:   'tertiary',
                size:      'compact',
                className: 'bs-tp-config__back',
                onClick:   opts.onBack,
                icon:      'arrow-left-alt2'
            }, __('Back to list', 'blazing-sun')),

            /* Key display */
            el('div', { className: 'bs-tp-config__key' },
                el('strong', null, __('Key:', 'blazing-sun') + ' '),
                el('code', null, key)
            ),

            /* Form selector */
            forms.length > 0
                ? el(SelectControl, {
                      label:     __('Plural Form', 'blazing-sun'),
                      value:     form,
                      options:   formOptions,
                      onChange:  setForm,
                      className: 'bs-tp-config__form'
                  })
                : null,

            /* Arg inputs */
            argInputs.length > 0
                ? el('div', { className: 'bs-tp-config__args' },
                      el('p', { className: 'bs-tp-config__args-label' },
                          __('Arguments:', 'blazing-sun')
                      ),
                      argInputs
                  )
                : null,

            /* Live preview */
            el('div', { className: 'bs-tp-config__preview' },
                el('span', { className: 'bs-tp-config__preview-label' },
                    __('Preview:', 'blazing-sun') + ' '
                ),
                el('span', { className: 'bs-tp-config__preview-value' }, previewText)
            ),

            /* Generated pattern */
            el('div', { className: 'bs-tp-config__pattern' },
                el('code', null, pattern)
            ),

            /* Insert button */
            el(Button, {
                variant:   'primary',
                className: 'bs-tp-config__insert',
                onClick:   opts.onInsert
            }, __('Insert Pattern', 'blazing-sun'))
        );
    }

    /* ── Main component ────────────────────────────── */

    function TranslationPickerControl(props) {
        const stOpen    = useState(false);
        const stSearch  = useState('');
        const stCfgKey  = useState(null);
        const stCfgForm = useState('');
        const stCfgArgs = useState({});

        const modalOpen   = stOpen[0];
        const setOpen     = stOpen[1];
        const searchTerm  = stSearch[0];
        const setSearch   = stSearch[1];
        const activeKey   = stCfgKey[0];
        const setKey      = stCfgKey[1];
        const activeForm  = stCfgForm[0];
        const setForm     = stCfgForm[1];
        const activeArgs  = stCfgArgs[0];
        const setArgs     = stCfgArgs[1];

        const hasTranslation = typeof props.value === 'string' &&
                             props.value.indexOf('bs_translate(') !== -1;

        /* ── Actions ── */

        function resetModal() {
            setSearch('');
            setKey(null);
            setForm('');
            setArgs({});
        }

        function onOpenModal() {
            resetModal();
            setOpen(true);
        }

        function onCloseModal() {
            resetModal();
            setOpen(false);
        }

        function insertAndClose(pattern) {
            props.onChange(pattern);
            onCloseModal();
        }

        function onPickKey(key) {
            const hasPlural = keyHasForms(key);
            const hasArgs   = detectPlaceholders(key).length > 0;

            if (hasPlural || hasArgs) {
                setKey(key);
                setForm('');
                setArgs({});
            } else {
                insertAndClose("bs_translate('" + key + "')");
            }
        }

        function onInsertConfigured() {
            insertAndClose(buildPattern(activeKey, activeArgs, activeForm));
        }

        function onBackToList() {
            setKey(null);
            setForm('');
            setArgs({});
        }

        function onClearTranslation() {
            props.onChange('');
        }

        /* ── Preview below input ── */

        let previewEl = null;

        if (hasTranslation && window.bsEditorTranslator) {
            const resolved = resolvePattern(props.value);

            if (resolved !== props.value) {
                previewEl = el('div', { className: 'bs-translation-picker__preview' },
                    el('span', { className: 'bs-translation-picker__preview-arrow' }, '\u2192 '),
                    el('span', { className: 'bs-translation-picker__preview-text' }, resolved)
                );
            }
        }

        /* ── Modal ── */

        let modalEl = null;

        if (modalOpen) {
            let innerContent;

            if (activeKey) {
                /* Configuration panel for plural/argumented key */
                innerContent = el(ConfigPanel, {
                    configKey:  activeKey,
                    configForm: activeForm,
                    configArgs: activeArgs,
                    setForm:    setForm,
                    setArgs:    setArgs,
                    onInsert:   onInsertConfigured,
                    onBack:     onBackToList
                });
            } else {
                /* Key search & list */
                const allKeys      = getKeys();
                const filtered     = filterKeys(allKeys, searchTerm);
                const translations = getTranslations();
                const keyItems     = [];

                for (let k = 0; k < filtered.length; k++) {
                    (function (key) {
                        const isPlural = typeof translations[key] === 'object' &&
                                       translations[key] !== null;

                        keyItems.push(
                            el('button', {
                                key:       key,
                                className: 'bs-translation-picker__key-item',
                                type:      'button',
                                onClick:   function () { onPickKey(key); }
                            },
                                el('span', { className: 'bs-translation-picker__key-name' }, key),
                                isPlural
                                    ? el('span', {
                                          className: 'bs-translation-picker__key-badge'
                                      }, 'plural')
                                    : null
                            )
                        );
                    })(filtered[k]);
                }

                if (keyItems.length === 0) {
                    keyItems.push(
                        el('p', {
                            key:       'empty',
                            className: 'bs-translation-picker__empty'
                        }, __('No matching keys found.', 'blazing-sun'))
                    );
                }

                innerContent = el(Fragment, null,
                    el(TextControl, {
                        label:       __('Search keys', 'blazing-sun'),
                        value:       searchTerm,
                        onChange:    setSearch,
                        placeholder: __('Type to filter\u2026', 'blazing-sun'),
                        className:   'bs-translation-picker__search'
                    }),
                    el('div', { className: 'bs-translation-picker__list' }, keyItems)
                );
            }

            modalEl = el(Modal, {
                title: activeKey
                    ? __('Configure Translation', 'blazing-sun')
                    : __('Pick Translation Key', 'blazing-sun'),
                onRequestClose: onCloseModal,
                className:      'bs-translation-picker__modal'
            }, innerContent);
        }

        /* ── Render ── */

        return el(Fragment, null,
            el('div', { className: 'bs-translation-picker' },
                el(TextControl, {
                    label:    props.label || '',
                    help:     props.help || '',
                    value:    props.value || '',
                    onChange: props.onChange
                }),
                previewEl,
                el('div', { className: 'bs-translation-picker__actions' },
                    el(Button, {
                        variant:   'secondary',
                        size:      'compact',
                        className: 'bs-translation-picker__pick-btn',
                        onClick:   onOpenModal
                    }, __('Pick Key', 'blazing-sun')),
                    hasTranslation
                        ? el(Button, {
                              variant:       'tertiary',
                              size:          'compact',
                              isDestructive: true,
                              className:     'bs-translation-picker__clear-btn',
                              onClick:       onClearTranslation
                          }, __('Clear', 'blazing-sun'))
                        : null
                )
            ),
            modalEl
        );
    }

    /* ── Public API ── */

    window.bsTranslationPicker = {
        /**
         * Create a translation picker control element.
         *
         * @param {Object}   props
         * @param {string}   props.label
         * @param {string}   [props.help]
         * @param {string}   props.value
         * @param {Function} props.onChange
         * @return {Object}  React element
         */
        createControl: function (props) {
            return el(TranslationPickerControl, props);
        }
    };

})(window.wp);
