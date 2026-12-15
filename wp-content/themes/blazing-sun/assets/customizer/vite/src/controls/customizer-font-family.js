/**
 * CustomizerFontFamily - Datalist-backed font family input.
 *
 * When the user picks a font from the datalist (or types a valid name),
 * fires a bs-font-family-changed custom event so the font-weights
 * module can update its available variant checkboxes.
 *
 * @package BlazingSun
 */

import { assert } from './utils.js';

const DEBOUNCE_MS = 300;

/**
 * Look up the data-variants string for a given family name
 * from the datalist options.
 *
 * @param {HTMLDataListElement} datalist  The datalist element.
 * @param {string}             family    Font family name.
 * @return {string}  Comma-separated variants or empty string.
 */
/**
 * Look up font data for a given family name from the datalist options.
 *
 * @param {HTMLDataListElement} datalist  The datalist element.
 * @param {string}             family    Font family name (display name).
 * @return {object}  Object with variants and apiFamily, or empty strings.
 */
function getFontDataForFamily(datalist, family) {
    assert(datalist instanceof HTMLElement, 'datalist must be an HTMLElement');
    assert(typeof family === 'string', 'family must be a string');

    if (!family) {
        return { variants: '', apiFamily: '' };
    }

    const options = datalist.options ?? datalist.querySelectorAll('option');
    const max = 2000;

    for (let i = 0; i < options.length && i < max; i++) {
        if (options[i].value === family) {
            return {
                variants: options[i].getAttribute('data-variants') ?? '',
                apiFamily: options[i].getAttribute('data-api-family') ?? family,
            };
        }
    }

    return null;
}

/**
 * Set up the family change handler on the datalist input.
 *
 * @param {HTMLElement} container  The .bs-font-family-control element.
 */
function setupFamilyInput(container) {
    assert(container instanceof HTMLElement, 'container must be an HTMLElement');

    const inputEl = container.querySelector('.bs-font-family-control__input');
    if (!inputEl) {
        return;
    }

    const listId = inputEl.getAttribute('list');
    const datalist = listId ? document.getElementById(listId) : null;

    assert(inputEl instanceof HTMLInputElement, 'input must be an HTMLInputElement');

    let timer = null;
    let lastFamily = inputEl.value ?? '';

    inputEl.addEventListener('input', () => {
        if (timer) {
            clearTimeout(timer);
        }

        timer = setTimeout(() => {
            const value = inputEl.value.trim();

            if (value === lastFamily) {
                return;
            }

            /* Only dispatch when value matches a real font in the datalist */
            const fontData = datalist ? getFontDataForFamily(datalist, value) : null;

            if (!fontData) {
                return;
            }

            lastFamily = value;

            document.dispatchEvent(
                new CustomEvent('bs-font-family-changed', {
                    detail: {
                        family: value,
                        apiFamily: fontData.apiFamily,
                        variants: fontData.variants,
                    },
                })
            );
        }, DEBOUNCE_MS);
    });
}

/**
 * Bootstrap — runs in the customizer panel.
 */
export function init() {
    if (typeof wp === 'undefined' || !wp.customize) {
        return;
    }

    wp.customize.control('bs_font_family', function (control) {
        control.deferred.embedded.done(function () {
            const container = control.container.find('.bs-font-family-control')[0];
            if (container) {
                setupFamilyInput(container);
            }
        });
    });
}
