/**
 * Customizer Translation Control.
 *
 * Handles the "Pick Key" button, searchable dropdown, and value setting
 * for BS_Translation_Control in the Customizer panel.
 *
 * @package BlazingSun
 */

export function init() {
    if (typeof wp === 'undefined' || !wp.customize) {
        return;
    }

    wp.customize.controlConstructor.bs_translation = wp.customize.Control.extend({
        ready: function () {
            const control = this;
            const container = control.container[0] ?? control.container;

            const input = container.querySelector('.bs-translation-control__input');
            const pickBtn = container.querySelector('.bs-translation-control__pick-btn');
            const dropdown = container.querySelector('.bs-translation-control__dropdown');
            const search = container.querySelector('.bs-translation-control__search');
            const keyList = container.querySelector('.bs-translation-control__key-list');

            if (!input || !pickBtn || !dropdown || !keyList) {
                return;
            }

            const keys = control.params.translationKeys ?? [];
            let isOpen = false;
            let previewEl = null;

            /**
             * Resolve a bs_translate() pattern to its translated text.
             */
            const resolveTranslation = (value) => {
                if (!value?.includes('bs_translate(')) {
                    return null;
                }
                if (window.bsEditorTranslator?.resolve && typeof window.bsEditorTranslator.resolve === 'function') {
                    return window.bsEditorTranslator.resolve(value);
                }
                return null;
            };

            /**
             * Show, update, or hide the yellow preview element.
             */
            const updatePreview = () => {
                const value = input.value ?? '';
                const resolved = resolveTranslation(value);

                if (resolved === null || resolved === value) {
                    if (previewEl) {
                        previewEl.style.display = 'none';
                    }
                    return;
                }

                if (!previewEl) {
                    previewEl = document.createElement('div');
                    previewEl.className = 'bs-translation-control__preview';

                    const arrow = document.createElement('span');
                    arrow.className = 'bs-translation-control__preview-arrow';
                    arrow.textContent = '\u2192 ';

                    const text = document.createElement('span');
                    text.className = 'bs-translation-control__preview-text';

                    previewEl.appendChild(arrow);
                    previewEl.appendChild(text);

                    const ctrlEl = container.querySelector('.bs-translation-control');
                    if (ctrlEl) {
                        ctrlEl.appendChild(previewEl);
                    }
                }

                previewEl.querySelector('.bs-translation-control__preview-text').textContent = resolved;
                previewEl.style.display = 'flex';
            };

            /* Render key list */
            const renderKeys = (filter) => {
                keyList.innerHTML = '';
                const lower = (filter ?? '').toLowerCase();
                const max = 500;
                let count = 0;

                for (const key of keys) {
                    if (count >= max) {
                        break;
                    }

                    if (lower && !key.toLowerCase().includes(lower)) {
                        continue;
                    }
                    count++;

                    const li = document.createElement('li');
                    li.className = 'bs-translation-control__key-item';
                    li.textContent = key;
                    li.dataset.key = key;

                    li.addEventListener('click', () => {
                        input.value = `bs_translate('${key}')`;
                        control.setting.set(input.value);
                        closeDropdown();
                        updatePreview();
                    });

                    keyList.appendChild(li);
                }

                if (count === 0) {
                    keyList.innerHTML = '<li class="bs-translation-control__key-empty">No keys found</li>';
                }
            };

            const openDropdown = () => {
                isOpen = true;
                dropdown.style.display = 'block';
                renderKeys('');
                if (search) {
                    search.value = '';
                    search.focus();
                }
            };

            const closeDropdown = () => {
                isOpen = false;
                dropdown.style.display = 'none';
            };

            pickBtn.addEventListener('click', () => {
                if (isOpen) {
                    closeDropdown();
                } else {
                    openDropdown();
                }
            });

            if (search) {
                search.addEventListener('input', () => {
                    renderKeys(search.value);
                });
            }

            /* Close on outside click */
            document.addEventListener('click', (e) => {
                if (isOpen && !container.contains(e.target)) {
                    closeDropdown();
                }
            });

            /* Sync text input changes and update preview */
            input.addEventListener('input', () => {
                control.setting.set(input.value);
                updatePreview();
            });

            /* Initialize preview for existing value */
            updatePreview();
        },
    });
}
