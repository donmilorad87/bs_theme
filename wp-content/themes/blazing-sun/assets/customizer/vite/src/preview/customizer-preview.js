/**
 * CustomizerPreview - Live preview bindings for the WordPress Customizer.
 *
 * Runs inside the customizer preview iframe. Rebuilds an inline
 * <style> element whenever any bound theme_mod changes, giving
 * the user instant visual feedback.
 *
 * Depends on wp.customize and jQuery (provided by WordPress).
 *
 * @package BlazingSun
 */

const MAX_COLOR_VARS = 64;
const MAX_SETTINGS = 300;
const STYLE_ELEMENT_ID = 'blazing-sun-live-preview';

function assert(condition, message) {
    if (!condition) {
        throw new Error(`Assertion failed: ${message ?? ''}`);
    }
}

function CustomizerPreview(api, $) {
    assert(typeof api === 'function', 'wp.customize API must be a function');
    assert(typeof $ === 'function', 'jQuery must be a function');

    this._api = api;
    this._$ = $;

    this._colorVariableMap = this._buildColorVariableMap();
    this._cssSettings = this._buildCssSettingsList();
    this._allSettings = this._buildAllSettingsList();

    this._bindTextSwaps();
    this._bindCssRebuilds();
    this._bindFontPreview();
    this._bindBackToTopPosition();
    this._bindBackToTopSettings();
    this._bindSiteIcon();
    this._bindContactPoint();
    this._bindScrollbarMetrics();
    this._bindSearchPlaceholder();
    this._scanPageTranslations();
}

CustomizerPreview.prototype._bindScrollbarMetrics = function () {
    assert(typeof this._api === 'function', 'API required');

    const api = this._api;
    const setVar = (name, value) => {
        document.documentElement.style.setProperty(name, value);
    };

    api('bs_scroll_width', function (value) {
        value.bind(function (to) {
            const px = Math.max(4, Math.min(30, parseInt(to, 10) || 10));
            setVar('--bs-scroll-width', `${px}px`);
        });
    });

    api('bs_scroll_radius', function (value) {
        value.bind(function (to) {
            const px = Math.max(0, Math.min(20, parseInt(to, 10) || 6));
            setVar('--bs-scroll-radius', `${px}px`);
        });
    });
};

CustomizerPreview.prototype._bindSearchPlaceholder = function () {
    assert(typeof this._api === 'function', 'API required');

    const api = this._api;
    const MAX_INPUTS = 20;

    api('bs_search_placeholder', function (value) {
        value.bind(function (to) {
            const inputs = document.querySelectorAll('.bs-sr-input');
            const len = Math.min(inputs.length, MAX_INPUTS);
            for (let i = 0; i < len; i++) {
                inputs[i].setAttribute('placeholder', String(to ?? ''));
            }
        });
    });
};

CustomizerPreview.prototype._buildColorVariableMap = function () {
    assert(typeof this._api === 'function', 'API required');

    return {
        '--bs-topbar-bg-color': ['bs_topbar_bg_color', 'bs_topbar_bg_color_dark'],
        '--bs-topbar-text1-color': ['bs_topbar_text1_color', 'bs_topbar_text1_color_dark'],
        '--bs-topbar-text2-color': ['bs_topbar_text2_color', 'bs_topbar_text2_color_dark'],
        '--bs-topbar-links-color': ['bs_topbar_links_color', 'bs_topbar_links_color_dark'],
        '--bs-topbar-links-hover-color': ['bs_topbar_links_hover_color', 'bs_topbar_links_hover_color_dark'],
        '--bs-header-bg-color': ['bs_header_bg_color', 'bs_header_bg_color_dark'],
        '--bs-header-border-color': ['bs_header_border_color', 'bs_header_border_color_dark'],
        '--bs-site-title-color': ['bs_site_title_color', 'bs_site_title_color_dark'],
        '--bs-menu-top-color': ['bs_menu_top_color', 'bs_menu_top_color_dark'],
        '--bs-menu-active-underline-color': ['bs_menu_active_underline_color', 'bs_menu_active_underline_color_dark'],
        '--bs-menu-sub-color': ['bs_menu_sub_color', 'bs_menu_sub_color_dark'],
        '--bs-menu-sub-border-color': ['bs_menu_sub_border_color', 'bs_menu_sub_border_color_dark'],
        '--bs-menu-sub-bg-color': ['bs_menu_sub_bg_color', 'bs_menu_sub_bg_color_dark'],
        '--bs-menu-sub-hover-bg-color': ['bs_menu_sub_hover_bg_color', 'bs_menu_sub_hover_bg_color_dark'],
        '--bs-mobile-menu-bg-color': ['bs_mobile_menu_bg_color', 'bs_mobile_menu_bg_color_dark'],
        '--bs-mobile-menu-border-color': ['bs_mobile_menu_border_color', 'bs_mobile_menu_border_color_dark'],
        '--bs-breadcrumb-color': ['bs_breadcrumb_color', 'bs_breadcrumb_color_dark'],
        '--bs-breadcrumb-active-color': ['bs_breadcrumb_active_color', 'bs_breadcrumb_active_color_dark'],
        '--bs-body-bg-color': ['bs_body_bg_color', 'bs_body_bg_color_dark'],
        '--bs-h1-color': ['bs_h1_color', 'bs_h1_color_dark'],
        '--bs-h2-color': ['bs_h2_color', 'bs_h2_color_dark'],
        '--bs-h3-color': ['bs_h3_color', 'bs_h3_color_dark'],
        '--bs-h4-color': ['bs_h4_color', 'bs_h4_color_dark'],
        '--bs-h5-color': ['bs_h5_color', 'bs_h5_color_dark'],
        '--bs-paragraph-color': ['bs_paragraph_color', 'bs_paragraph_color_dark'],
        '--bs-special-color': ['bs_special_color', 'bs_special_color_dark'],
        '--bs-form-input-bg-color': ['bs_form_input_bg_color', 'bs_form_input_bg_color_dark'],
        '--bs-form-input-border-color': ['bs_form_input_border_color', 'bs_form_input_border_color_dark'],
        '--bs-form-submit-hover-color': ['bs_form_submit_hover_color', 'bs_form_submit_hover_color_dark'],
        '--bs-footer-bg-color': ['bs_footer_bg_color', 'bs_footer_bg_color_dark'],
        '--bs-footer-text-color': ['bs_footer_text_color', 'bs_footer_text_color_dark'],
        '--bs-footer-link-color': ['bs_footer_link_color', 'bs_footer_link_color_dark'],
        '--bs-footer-link-hover-color': ['bs_footer_link_hover_color', 'bs_footer_link_hover_color_dark'],
        '--bs-social-bg-color': ['bs_social_bg_color', 'bs_social_bg_color_dark'],
        '--bs-btt-bg': ['bs_back_to_top_bg_color', 'bs_back_to_top_bg_color_dark'],
        '--bs-btt-border-color': ['bs_back_to_top_border_color', 'bs_back_to_top_border_color_dark'],
        '--bs-scroll-track': ['bs_scroll_track_color', 'bs_scroll_track_color_dark'],
        '--bs-scroll-thumb': ['bs_scroll_thumb_color', 'bs_scroll_thumb_color_dark'],
        '--bs-scroll-thumb-hover': ['bs_scroll_thumb_hover_color', 'bs_scroll_thumb_hover_color_dark'],
        '--bs-sr-bg': ['bs_search_bg_color', 'bs_search_bg_color_dark'],
        '--bs-sr-color': ['bs_search_text_color', 'bs_search_text_color_dark'],
        '--bs-sr-border': ['bs_search_border_color', 'bs_search_border_color_dark'],
        '--bs-sr-focus': ['bs_search_focus_color', 'bs_search_focus_color_dark'],
        '--bs-sr-placeholder': ['bs_search_placeholder_color', 'bs_search_placeholder_color_dark'],
        '--bs-sr-icon': ['bs_search_icon_color', 'bs_search_icon_color_dark'],
        '--bs-sr-dd-bg': ['bs_search_dd_bg_color', 'bs_search_dd_bg_color_dark'],
        '--bs-sr-dd-border': ['bs_search_dd_border_color', 'bs_search_dd_border_color_dark'],
        '--bs-sr-hover': ['bs_search_hover_bg_color', 'bs_search_hover_bg_color_dark'],
        '--bs-sr-title-color': ['bs_search_title_color', 'bs_search_title_color_dark'],
        '--bs-sr-excerpt-color': ['bs_search_excerpt_color', 'bs_search_excerpt_color_dark'],
        '--bs-sr-hl-bg': ['bs_search_highlight_bg_color', 'bs_search_highlight_bg_color_dark'],
        '--bs-sr-hl-color': ['bs_search_highlight_color', 'bs_search_highlight_color_dark'],
    };
};

CustomizerPreview.prototype._buildCssSettingsList = function () {
    assert(typeof this._api === 'function', 'API required');

    return [
        'bs_topbar_text1_size',
        'bs_topbar_text1_bold',
        'bs_topbar_text1_italic',
        'bs_topbar_text1_uppercase',
        'bs_topbar_text1_margin_left',
        'bs_topbar_text1_margin_right',
        'bs_topbar_text1_margin_top',
        'bs_topbar_text2_size',
        'bs_topbar_text2_bold',
        'bs_topbar_text2_italic',
        'bs_topbar_text2_uppercase',
        'bs_topbar_text2_margin_left',
        'bs_topbar_text2_margin_right',
        'bs_topbar_text2_margin_top',
        'bs_topbar_links_size',
        'bs_topbar_links_bold',
        'bs_topbar_links_italic',
        'bs_topbar_links_uppercase',
        'bs_topbar_links_margin_left',
        'bs_topbar_links_margin_right',
        'bs_topbar_links_margin_top',
        'bs_header_logo_height',
        'bs_header_logo_margin_left',
        'bs_header_logo_margin_right',
        'bs_header_logo_margin_top',
        'bs_header_logo_margin_bottom',
        'bs_menu_top_font_size',
        'bs_menu_top_bold',
        'bs_menu_top_italic',
        'bs_menu_top_uppercase',
        'bs_menu_top_margin_left',
        'bs_menu_top_margin_right',
        'bs_menu_top_margin_top',
        'bs_menu_sub_font_size',
        'bs_menu_sub_bold',
        'bs_menu_sub_italic',
        'bs_menu_sub_uppercase',
        'bs_menu_sub_margin_left',
        'bs_menu_sub_margin_right',
        'bs_menu_sub_margin_top',
        'bs_menu_sub_border_width',
        'bs_menu_sub_border_style',
        'bs_mobile_menu_border_width',
        'bs_breadcrumb_font_size',
        'bs_breadcrumb_transform',
        'bs_breadcrumb_active_bold',
        'bs_breadcrumb_active_underline',
        'bs_h1_font_size',
        'bs_h1_bold',
        'bs_h1_italic',
        'bs_h1_transform',
        'bs_h2_font_size',
        'bs_h2_bold',
        'bs_h2_italic',
        'bs_h2_transform',
        'bs_h3_font_size',
        'bs_h3_bold',
        'bs_h3_italic',
        'bs_h3_transform',
        'bs_h4_font_size',
        'bs_h4_bold',
        'bs_h4_italic',
        'bs_h4_transform',
        'bs_h5_font_size',
        'bs_h5_bold',
        'bs_h5_italic',
        'bs_h5_transform',
        'bs_paragraph_font_size',
        'bs_paragraph_bold',
        'bs_paragraph_italic',
        'bs_paragraph_transform',
        'bs_paragraph_line_height',
        'bs_paragraph_margin_top',
        'bs_paragraph_margin_right',
        'bs_paragraph_margin_bottom',
        'bs_paragraph_margin_left',
        'bs_special_font_size',
        'bs_special_bold',
        'bs_special_italic',
        'bs_special_transform',
        'bs_back_to_top_border_width',
        'bs_back_to_top_border_radius',
        'bs_back_to_top_position',
        'bs_social_icon_width',
        'bs_social_icon_height',
    ];
};

CustomizerPreview.prototype._buildAllSettingsList = function () {
    const colorIds = [];
    let count = 0;

    for (const varName in this._colorVariableMap) {
        if (count >= MAX_COLOR_VARS) {
            break;
        }
        if (Object.prototype.hasOwnProperty.call(this._colorVariableMap, varName)) {
            colorIds.push(this._colorVariableMap[varName][0]);
            colorIds.push(this._colorVariableMap[varName][1]);
            count++;
        }
    }

    assert(colorIds.length > 0, 'Color IDs must not be empty');

    return this._cssSettings.concat(colorIds);
};

/**
 * Resolve CLDR plural category for a language + count.
 * Mirrors PHP BS_CLDR_Plural_Rules and frontend translator.js.
 *
 * @param {string} iso2  Two-letter language code.
 * @param {number} count Integer count.
 * @return {string} Plural category (zero|one|two|few|many|other).
 */
CustomizerPreview.prototype._resolvePluralCategory = function (iso2, count) {
    assert(typeof iso2 === 'string', 'iso2 must be a string');
    assert(typeof count === 'number', 'count must be a number');

    const n = Math.abs(count);
    const mod10 = n % 10;
    const mod100 = n % 100;

    const noPluralLangs = ['ja', 'zh', 'ko', 'tr', 'vi', 'th', 'id', 'ms'];
    for (const lang of noPluralLangs) {
        if (iso2 === lang) {
            return 'other';
        }
    }

    const frenchLangs = ['fr', 'hi', 'fa'];
    for (const lang of frenchLangs) {
        if (iso2 === lang) {
            return n <= 1 ? 'one' : 'other';
        }
    }

    const eastSlavicLangs = ['sr', 'ru', 'uk', 'be', 'hr', 'bs'];
    for (const lang of eastSlavicLangs) {
        if (iso2 === lang) {
            if (mod10 === 1 && mod100 !== 11) {
                return 'one';
            }
            if (mod10 >= 2 && mod10 <= 4 && (mod100 < 12 || mod100 > 14)) {
                return 'few';
            }
            return 'other';
        }
    }

    const westSlavicLangs = ['cs', 'sk'];
    for (const lang of westSlavicLangs) {
        if (iso2 === lang) {
            if (n === 1) {
                return 'one';
            }
            if (n >= 2 && n <= 4) {
                return 'few';
            }
            return 'other';
        }
    }

    if (iso2 === 'pl') {
        if (n === 1) {
            return 'one';
        }
        if (mod10 >= 2 && mod10 <= 4 && (mod100 < 12 || mod100 > 14)) {
            return 'few';
        }
        return 'many';
    }

    if (iso2 === 'ar') {
        if (n === 0) {
            return 'zero';
        }
        if (n === 1) {
            return 'one';
        }
        if (n === 2) {
            return 'two';
        }
        if (mod100 >= 3 && mod100 <= 10) {
            return 'few';
        }
        if (mod100 >= 11 && mod100 <= 99) {
            return 'many';
        }
        return 'other';
    }

    /* Germanic / default */
    return n === 1 ? 'one' : 'other';
};

/**
 * Resolve bs_translate() patterns in a string using local translation data.
 * Handles full syntax: bs_translate('KEY'), bs_translate('KEY', {args}, count/form).
 *
 * @param {string} value Text potentially containing bs_translate() patterns.
 * @return {string} Text with patterns resolved (or original keys as fallback).
 */
CustomizerPreview.prototype._resolveTranslation = function (value) {
    if (typeof value !== 'string') {
        return value;
    }

    if (!value.includes('bs_translate(')) {
        return value;
    }

    const translations = window.bsTranslationData?.translations ?? {};
    const iso2 = window.bsTranslationData?.iso2 ?? 'en';
    const self = this;
    const maxMatches = 50;
    let matchCount = 0;
    const validForms = ['singular', 'zero', 'one', 'two', 'few', 'many', 'other'];

    /* Full bs_translate pattern matching PHP's parse_bs_translate_patterns */
    const pattern =
        /bs_translate\(\s*['"]([A-Z][A-Z0-9_]*)['"]\s*(?:,\s*[[{](.*?)[\]}]\s*(?:,\s*(?:['"]([a-z]+)['"]|(\d+))\s*)?)?\)/g;

    value = value.replaceAll(pattern, (match, key, argsStr, formStr, countStr) => {
        if (matchCount >= maxMatches) {
            return match;
        }
        matchCount++;

        const val = translations[key];
        if (typeof val === 'undefined') {
            return key;
        }

        /* Parse args from inline string (e.g. "'count': 5, 'name': 'test'") */
        const args = {};
        if (argsStr) {
            const argPattern = /['"]([a-zA-Z0-9_]+)['"]\s*:\s*(?:'([^']*)'|"([^"]*)"|(\d+(?:\.\d+)?))/g;
            let argMatch;
            let argCount = 0;
            while ((argMatch = argPattern.exec(argsStr)) !== null && argCount < 50) {
                argCount++;
                args[argMatch[1]] = argMatch[2] ?? argMatch[3] ?? argMatch[4] ?? '';
            }
        }

        /* Determine count/form for plural resolution */
        let count = null;
        let form = null;
        if (countStr) {
            count = parseInt(countStr, 10);
        } else if (formStr) {
            let isValidForm = false;
            for (const vf of validForms) {
                if (formStr === vf) {
                    isValidForm = true;
                    break;
                }
            }
            if (isValidForm) {
                form = formStr;
            } else {
                count = parseInt(formStr, 10);
                if (isNaN(count)) {
                    count = null;
                    form = formStr;
                }
            }
        }

        /* Resolve plural / singular */
        let resolved;
        if (typeof val === 'string') {
            resolved = val;
        } else if (typeof val === 'object' && val !== null) {
            if (form) {
                resolved = val[form] ?? val.other ?? key;
            } else if (count !== null) {
                const category = self._resolvePluralCategory(iso2, count);
                resolved = val[category] ?? val.other ?? key;
            } else {
                resolved = val.singular ?? val.other ?? key;
            }
        } else {
            resolved = key;
        }

        if (typeof resolved !== 'string') {
            return key;
        }

        /* Replace ##placeholder## with arg values */
        let placeholderCount = 0;
        for (const placeholder in args) {
            if (placeholderCount >= 50) {
                break;
            }
            if (Object.prototype.hasOwnProperty.call(args, placeholder)) {
                placeholderCount++;
                const re = new RegExp(`##${placeholder}##`, 'g');
                resolved = resolved.replace(re, String(args[placeholder]));
            }
        }

        /* Strip unresolved placeholders */
        resolved = resolved.replaceAll(/##[a-zA-Z0-9_]+##/g, '');

        return resolved;
    });

    return value;
};

CustomizerPreview.prototype._resolveCtTranslateAsync = function (value, selector) {
    assert(typeof value === 'string', 'Value must be a string');
    assert(typeof selector === 'string', 'Selector must be a string');

    if (!value.includes('bs_translate(')) {
        return;
    }

    if (typeof bsCustomizerData === 'undefined' || !bsCustomizerData.translationUrl) {
        console.warn('[bs-preview] bsCustomizerData or translationUrl is missing — cannot resolve bs_translate()');
        return;
    }

    const $ = this._$;
    const url = bsCustomizerData.translationUrl;
    const nonce = bsCustomizerData.nonce;
    const iso2 = window.bsTranslationData?.iso2 ?? '';

    /* Debounce per selector */
    if (!this._translateTimers) {
        this._translateTimers = {};
    }

    if (this._translateTimers[selector]) {
        clearTimeout(this._translateTimers[selector]);
    }

    const MAX_RETRIES = 1;
    const RETRY_DELAY_MS = 500;

    /* Use native fetch to bypass WordPress Customizer jQuery AJAX prefilter */
    const doRequest = (attempt) => {
        assert(attempt >= 0, 'Attempt must be non-negative');
        assert(attempt <= MAX_RETRIES, 'Attempt must not exceed max retries');

        fetch(url, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'X-WP-Nonce': nonce,
            },
            body: JSON.stringify({ text: value, iso2 }),
        })
            .then((res) => {
                if (!res.ok) {
                    throw new Error(`HTTP ${res.status}`);
                }
                return res.json();
            })
            .then((response) => {
                if (response?.success && response?.data?.resolved) {
                    $(selector).text(response.data.resolved);
                } else {
                    console.warn('[bs-preview] bs_translate API returned unexpected response:', response);
                }
            })
            .catch((err) => {
                console.error(
                    `[bs-preview] bs_translate fetch failed (attempt ${attempt + 1}):`,
                    err.message,
                    'URL:',
                    url
                );
                if (attempt < MAX_RETRIES) {
                    setTimeout(() => {
                        doRequest(attempt + 1);
                    }, RETRY_DELAY_MS);
                } else {
                    console.error(
                        `[bs-preview] bs_translate resolution failed after ${MAX_RETRIES + 1} attempts for:`,
                        value
                    );
                }
            });
    };

    this._translateTimers[selector] = setTimeout(() => {
        doRequest(0);
    }, 300);
};

/**
 * Scan all text nodes in the page for bs_translate() patterns and resolve them.
 * Uses TreeWalker for efficient DOM traversal. Resolves synchronously first
 * using local data, then falls back to async API for any remaining patterns.
 */
CustomizerPreview.prototype._scanPageTranslations = function () {
    assert(typeof document !== 'undefined', 'document must exist');

    if (!document.body) {
        return;
    }

    const MAX_SCAN_NODES = 200;
    const self = this;
    const matchingNodes = [];

    /* Walk all text nodes in the body */
    const walker = document.createTreeWalker(document.body, NodeFilter.SHOW_TEXT, null);

    let node;
    let scanned = 0;
    while ((node = walker.nextNode()) !== null && scanned < 5000) {
        scanned++;
        if (node.textContent.includes('bs_translate(')) {
            matchingNodes.push(node);
            if (matchingNodes.length >= MAX_SCAN_NODES) {
                break;
            }
        }
    }

    if (matchingNodes.length === 0) {
        return;
    }

    assert(matchingNodes.length <= MAX_SCAN_NODES, 'Scan nodes must be bounded');

    /* Sync pass: resolve using local translation data */
    const unresolvedNodes = [];
    for (const textNode of matchingNodes) {
        const original = textNode.textContent;
        const resolved = self._resolveTranslation(original);

        textNode.textContent = resolved;

        if (resolved.includes('bs_translate(')) {
            unresolvedNodes.push(textNode);
        }
    }

    /* Async pass: resolve remaining patterns via the resolve-translation API */
    if (unresolvedNodes.length === 0) {
        return;
    }

    if (typeof bsCustomizerData === 'undefined' || !bsCustomizerData.translationUrl) {
        return;
    }

    const url = bsCustomizerData.translationUrl;
    const nonce = bsCustomizerData.nonce;
    const iso2 = window.bsTranslationData?.iso2 ?? '';

    for (const textNode of unresolvedNodes) {
        const text = textNode.textContent;

        fetch(url, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'X-WP-Nonce': nonce,
            },
            body: JSON.stringify({ text, iso2 }),
        })
            .then((res) => {
                if (!res.ok) {
                    throw new Error(`HTTP ${res.status}`);
                }
                return res.json();
            })
            .then((response) => {
                if (response?.success && response?.data?.resolved) {
                    textNode.textContent = response.data.resolved;
                }
            })
            .catch((err) => {
                console.warn('[bs-preview] scan: async resolve failed:', err.message);
            });
    }
};

CustomizerPreview.prototype._bindTextSwaps = function () {
    assert(typeof this._api === 'function', 'API required');
    assert(typeof this._$ === 'function', 'jQuery required');

    const self = this;
    const $ = this._$;
    const api = this._api;

    const textBindings = [
        ['blogname', '.site-title a, .site-title-text'],
        ['blogdescription', '.site-description'],
        ['bs_topbar_text1_content', '.bs-tb-t1:not(.bs-tb-ph)'],
        ['bs_contact_heading', '.bs-ct-hd'],
        ['bs_contact_content', '.bs-ct-tx'],
        ['bs_hero_title', '.bs-hr-t'],
        ['bs_hero_description', '.bs-hr-d'],
        ['bs_section2_title', '.bs-cs-t'],
        ['bs_section2_description', '.bs-cs-d'],
        ['bs_reach_us_title', '.bs-ct-i .bs-sec-t'],
        ['bs_contact_us_title', '.bs-ct-f .bs-sec-t'],
    ];

    let count = 0;
    const maxBindings = 20;

    for (const [settingId, selector] of textBindings) {
        if (count >= maxBindings) {
            break;
        }
        count++;

        api(
            settingId,
            ((sel) => {
                return function (value) {
                    value.bind(function (to) {
                        const resolved = self._resolveTranslation(to);
                        if (resolved.includes('bs_translate(')) {
                            $(sel).text('\u2026');
                        } else {
                            $(sel).text(resolved);
                        }
                        self._resolveCtTranslateAsync(to, sel);
                    });
                };
            })(selector)
        );
    }

    api('bs_topbar_text2_content', function (value) {
        value.bind(function (to) {
            const $link = $('.bs-tb-ph');
            const resolved = self._resolveTranslation(to);
            const display = resolved.includes('bs_translate(') ? '\u2026' : resolved;

            if (to) {
                $link
                    .text(display)
                    .attr('href', `tel:${to.replaceAll(/[^0-9+.]/g, '')}`)
                    .show();
            } else {
                $link.text('').attr('href', '').hide();
            }

            self._resolveCtTranslateAsync(to, '.bs-tb-ph');
        });
    });

    api('bs_footer_copyright', function (value) {
        value.bind(function (to) {
            const year = new Date().getFullYear().toString();
            const rendered = to.replaceAll('{year}', year);
            $('.bs-ft-copy-t').html(rendered);
        });
    });
};

CustomizerPreview.prototype._bindCssRebuilds = function () {
    assert(Array.isArray(this._allSettings), 'All settings must be an array');
    assert(this._allSettings.length > 0, 'All settings must not be empty');

    const api = this._api;
    const self = this;
    let count = 0;

    for (const settingId of this._allSettings) {
        if (count >= MAX_SETTINGS) {
            break;
        }
        count++;

        api(settingId, function (value) {
            value.bind(() => {
                self._updatePreviewCSS();
            });
        });
    }
};

CustomizerPreview.prototype._getVal = function (id) {
    assert(typeof id === 'string', 'Setting ID must be a string');

    const setting = this._api(id);
    return setting ? setting.get() : '';
};

CustomizerPreview.prototype._checkboxStyleProps = function (bold, italic, uppercase) {
    assert(typeof bold !== 'undefined', 'Bold must be defined');

    let props = bold ? 'font-weight:700;' : 'font-weight:400;';
    props += italic ? 'font-style:italic;' : 'font-style:normal;';
    props += uppercase ? 'text-transform:uppercase;' : 'text-transform:none;';
    return props;
};

CustomizerPreview.prototype._buildVariableCSS = function () {
    let lightVars = '';
    let darkVars = '';
    let count = 0;

    for (const vn in this._colorVariableMap) {
        if (count >= MAX_COLOR_VARS) {
            break;
        }
        if (Object.prototype.hasOwnProperty.call(this._colorVariableMap, vn)) {
            lightVars += `${vn}:${this._getVal(this._colorVariableMap[vn][0])};`;
            darkVars += `${vn}:${this._getVal(this._colorVariableMap[vn][1])};`;
            count++;
        }
    }

    assert(lightVars.length > 0, 'Light vars must not be empty');

    let css = '';
    css += `:root, [data-theme="light"] { color-scheme:light;${lightVars}}`;
    css += `[data-theme="dark"] { color-scheme:dark;${darkVars}}`;
    css += 'body { background-color:var(--bs-body-bg-color); }';
    return css;
};

CustomizerPreview.prototype._buildDynamicCSS = function () {
    const v = {};

    for (const setting of this._cssSettings) {
        v[setting] = this._getVal(setting);
    }

    assert(Object.keys(v).length > 0, 'Values must not be empty');

    const t1P = this._checkboxStyleProps(v.bs_topbar_text1_bold, v.bs_topbar_text1_italic, v.bs_topbar_text1_uppercase);
    const t2P = this._checkboxStyleProps(v.bs_topbar_text2_bold, v.bs_topbar_text2_italic, v.bs_topbar_text2_uppercase);
    const lnP = this._checkboxStyleProps(v.bs_topbar_links_bold, v.bs_topbar_links_italic, v.bs_topbar_links_uppercase);
    const tmP = this._checkboxStyleProps(v.bs_menu_top_bold, v.bs_menu_top_italic, v.bs_menu_top_uppercase);
    const smP = this._checkboxStyleProps(v.bs_menu_sub_bold, v.bs_menu_sub_italic, v.bs_menu_sub_uppercase);

    const subBorder = `${v.bs_menu_sub_border_width}px ${v.bs_menu_sub_border_style} var(--bs-menu-sub-border-color)`;

    let css = this._buildVariableCSS();
    css += this._buildTopbarCSS(v, t1P, t2P, lnP);
    css += this._buildHeaderCSS(v);
    css += this._buildMenuCSS(v, tmP, smP, subBorder);
    css += this._buildMobileMenuCSS(v);
    css += this._buildBreadcrumbCSS(v);
    css += this._buildTypographyCSS(v);
    css += this._buildFormCSS(v);
    css += this._buildFooterCSS();
    css += this._buildBackToTopCSS(v);
    return css;
};

CustomizerPreview.prototype._buildTopbarCSS = function (v, t1P, t2P, lnP) {
    assert(typeof v === 'object', 'Values must be an object');

    let css = '.bs-tb { background-color:var(--bs-topbar-bg-color); }';
    css += `.bs-tb-t1 {font-size:${v.bs_topbar_text1_size}px;color:var(--bs-topbar-text1-color);${t1P}margin:${v.bs_topbar_text1_margin_top}px ${v.bs_topbar_text1_margin_right}px 0 ${v.bs_topbar_text1_margin_left}px;}`;
    css += '.bs-tb-ph { color:var(--bs-topbar-text2-color); }';
    css += `.bs-tb-t2 {font-size:${v.bs_topbar_text2_size}px;color:var(--bs-topbar-text2-color);${t2P}margin:${v.bs_topbar_text2_margin_top}px ${v.bs_topbar_text2_margin_right}px 0 ${v.bs_topbar_text2_margin_left}px;}`;
    css += `.bs-tb-r .menu li a {font-size:${v.bs_topbar_links_size}px;color:var(--bs-topbar-links-color);${lnP}margin:${v.bs_topbar_links_margin_top}px ${v.bs_topbar_links_margin_right}px 0 ${v.bs_topbar_links_margin_left}px;}`;
    css += '.bs-tb-r .menu li a:hover { color:var(--bs-topbar-links-hover-color); }';
    return css;
};

CustomizerPreview.prototype._buildHeaderCSS = function (v) {
    assert(typeof v === 'object', 'Values must be an object');

    let css =
        '.bs-hd { background-color:var(--bs-header-bg-color); border-bottom:1px solid var(--bs-header-border-color); }';
    css += `.bs-hd-lg {margin:${v.bs_header_logo_margin_top}px ${v.bs_header_logo_margin_right}px ${v.bs_header_logo_margin_bottom}px ${v.bs_header_logo_margin_left}px;}`;
    css += `.bs-hd-lg img { height:${v.bs_header_logo_height}px; width:auto; }`;
    css += '.bs-hd-lg .site-title-text { font-size:28px; font-weight:700; color:var(--bs-site-title-color); }';
    return css;
};

CustomizerPreview.prototype._buildMenuCSS = function (v, tmP, smP, subBorder) {
    assert(typeof v === 'object', 'Values must be an object');
    assert(typeof subBorder === 'string', 'Sub border must be a string');

    let css = `.bs-nav .menu > li > a {font-size:${v.bs_menu_top_font_size}px;color:var(--bs-menu-top-color);${tmP}margin:${v.bs_menu_top_margin_top}px ${v.bs_menu_top_margin_right}px 0 ${v.bs_menu_top_margin_left}px;}`;
    css +=
        '.bs-nav .menu > li > a:hover,' +
        '.bs-nav .menu > li.current-menu-item > a,' +
        '.bs-nav .menu > li.current-menu-ancestor > a {' +
        'border-bottom-color:var(--bs-menu-active-underline-color);}';
    css += `.bs-nav .sub-menu { background:var(--bs-menu-sub-bg-color); border:${subBorder}; box-shadow:0 2px 8px rgba(0,0,0,0.08); }`;
    css += `.bs-nav .sub-menu li a {font-size:${v.bs_menu_sub_font_size}px;color:var(--bs-menu-sub-color);${smP}margin:${v.bs_menu_sub_margin_top}px ${v.bs_menu_sub_margin_right}px 0 ${v.bs_menu_sub_margin_left}px;border-bottom:${subBorder};}`;
    css += '.bs-nav .sub-menu li a:hover { background:var(--bs-menu-sub-hover-bg-color); }';
    return css;
};

CustomizerPreview.prototype._buildMobileMenuCSS = function (v) {
    assert(typeof v === 'object', 'Values must be an object');
    assert(typeof v.bs_mobile_menu_border_width !== 'undefined', 'Mobile border width must exist');

    const bw = v.bs_mobile_menu_border_width;
    let css = '@media screen and (max-width:768px) {';
    css += `.bs-nav .menu { background:var(--bs-mobile-menu-bg-color);border:${bw}px solid var(--bs-mobile-menu-border-color);box-shadow:0 4px 12px rgba(0,0,0,0.1); }`;
    css += `.bs-nav-tg { border:${bw}px solid var(--bs-mobile-menu-border-color); }`;
    css += '}';
    return css;
};

CustomizerPreview.prototype._buildBreadcrumbCSS = function (v) {
    assert(typeof v === 'object', 'Values must be an object');

    const bcFw = v.bs_breadcrumb_active_bold ? 'font-weight:700;' : 'font-weight:400;';
    const bcTd = v.bs_breadcrumb_active_underline ? 'text-decoration:underline;' : 'text-decoration:none;';

    let css = `.bs-bc a, .bs-bc .bs-bc-s {font-size:${v.bs_breadcrumb_font_size}px;color:var(--bs-breadcrumb-color);text-transform:${v.bs_breadcrumb_transform};}`;
    css += '.bs-bc a:hover { color:var(--bs-breadcrumb-active-color); }';
    css += `.bs-bc .bs-bc-c {font-size:${v.bs_breadcrumb_font_size}px;color:var(--bs-breadcrumb-active-color);text-transform:${v.bs_breadcrumb_transform};${bcFw}${bcTd}}`;
    return css;
};

CustomizerPreview.prototype._buildTypographyCSS = function (v) {
    assert(typeof v === 'object', 'Values must be an object');

    const headings = [
        ['h1, .entry-title, .page-title', 'bs_h1', 16, 1.2],
        ['h2', 'bs_h2', 14, 1.25],
        ['h3, .bs-sec-t', 'bs_h3', 12, 1.3],
        ['h4', 'bs_h4', 10, 1.35],
        ['h5', 'bs_h5', 8, 1.4],
    ];

    let css = '';
    const maxHeadings = 5;

    for (let i = 0; i < headings.length && i < maxHeadings; i++) {
        const [sel, prefix, mb, lh] = headings[i];
        const fw = v[`${prefix}_bold`] ? 'font-weight:700;' : 'font-weight:400;';
        const fs = v[`${prefix}_italic`] ? 'font-style:italic;' : 'font-style:normal;';
        const varPrefix = prefix.replace('bs_', 'ct-');
        css += `${sel}{font-size:${v[`${prefix}_font_size`]}px;color:var(--${varPrefix}-color);${fw}${fs}text-transform:${v[`${prefix}_transform`]};margin-bottom:${mb}px;line-height:${lh};}`;
    }

    const pFw = v.bs_paragraph_bold ? 'font-weight:700;' : 'font-weight:400;';
    const pFs = v.bs_paragraph_italic ? 'font-style:italic;' : 'font-style:normal;';
    const pLh = v.bs_paragraph_line_height || 1.6;
    const pMt = v.bs_paragraph_margin_top || 0;
    const pMr = v.bs_paragraph_margin_right || 0;
    const pMb = v.bs_paragraph_margin_bottom || 16;
    const pMl = v.bs_paragraph_margin_left || 0;
    css += `.bs-p {font-size:${v.bs_paragraph_font_size}px;color:var(--bs-paragraph-color);${pFw}${pFs}text-transform:${v.bs_paragraph_transform};line-height:${pLh};margin-top:${pMt}px;margin-right:${pMr}px;margin-bottom:${pMb}px;margin-left:${pMl}px;}`;

    const sFw = v.bs_special_bold ? 'font-weight:700;' : 'font-weight:400;';
    const sFs = v.bs_special_italic ? 'font-style:italic;' : 'font-style:normal;';
    css += `.special-text, .bs-ru-co, .bs-ru-ad, .bs-ru-ph, .bs-ru-fx, .bs-ru-em {font-size:${v.bs_special_font_size}px;color:var(--bs-special-color);${sFw}${sFs}text-transform:${v.bs_special_transform};}`;

    return css;
};

CustomizerPreview.prototype._buildFormCSS = function (v) {
    assert(typeof this._api === 'function', 'API required');

    const iconW = v.bs_social_icon_width || 36;
    const iconH = v.bs_social_icon_height || 36;

    let css =
        '.bs-ct-sec .bs-sec-t::after {' +
        'background:linear-gradient(to right, var(--bs-topbar-bg-color) 30%, #ccc 30%);}';
    css +=
        '.bs-cf input[type="text"], .bs-cf input[type="email"], .bs-cf input[type="tel"], .bs-cf textarea {' +
        'border:1px solid var(--bs-form-input-border-color);background:var(--bs-form-input-bg-color);color:var(--bs-paragraph-color);}';
    css += '.bs-cf input:focus, .bs-cf textarea:focus { border-color:var(--bs-topbar-bg-color); }';
    css += '.bs-cf-sub { background:var(--bs-topbar-bg-color); }';
    css += '.bs-cf-sub:hover { background:var(--bs-form-submit-hover-color); }';
    css += `.bs-si a:not(.customize-unpreviewable), .bs-si .bs-si-sh { width:${iconW}px;height:${iconH}px; }`;
    css += '.bs-si .bs-si-sh { background:var(--bs-social-bg-color); }';
    css += `.bs-si a img, .bs-si a svg, .bs-si .bs-si-sh svg { width:${iconW}px;height:${iconH}px; }`;
    return css;
};

CustomizerPreview.prototype._buildFooterCSS = function () {
    assert(typeof this._api === 'function', 'API required');

    let css = '.site-footer { background:var(--bs-footer-bg-color); color:var(--bs-footer-text-color); }';
    css += '.site-footer a { color:var(--bs-footer-link-color); }';
    css += '.site-footer a:hover { color:var(--bs-footer-link-hover-color); }';
    css += '.bs-wcp-lb, .bs-wci-lb { color:var(--bs-footer-link-color); }';
    return css;
};

CustomizerPreview.prototype._buildBackToTopCSS = function (v) {
    assert(typeof v === 'object', 'Values must be an object');

    const bw = v.bs_back_to_top_border_width || 1;
    const br = v.bs_back_to_top_border_radius || 8;

    return `.bs-btt {--bs-btt-border-width:${bw}px;--bs-btt-border-radius:${br}px;}`;
};

CustomizerPreview.prototype._bindSiteIcon = function () {
    assert(typeof this._api === 'function', 'API required');

    const api = this._api;
    const $ = this._$;

    api('site_icon', function (value) {
        value.bind(function (to) {
            if (!to) {
                $('link[rel="icon"]').remove();
                $('link[rel="apple-touch-icon"]').remove();
                return;
            }

            if (typeof bsCustomizerData === 'undefined') {
                return;
            }

            const url = bsCustomizerData.restUrl + to;
            $.ajax({
                url,
                beforeSend: (xhr) => {
                    xhr.setRequestHeader('X-WP-Nonce', bsCustomizerData.nonce);
                },
                success: (data) => {
                    if (!data?.source_url) {
                        return;
                    }

                    const sizes = data.media_details?.sizes ?? {};

                    const icon32 = sizes['site_icon-32']?.source_url ?? data.source_url;
                    const icon180 = sizes['site_icon-180']?.source_url ?? data.source_url;
                    const icon192 = sizes['site_icon-192']?.source_url ?? data.source_url;
                    const icon270 = sizes['site_icon-270']?.source_url ?? data.source_url;

                    $('link[rel="icon"][sizes="32x32"]').attr('href', icon32);
                    $('link[rel="icon"][sizes="192x192"]').attr('href', icon192);
                    $('link[rel="apple-touch-icon"]').attr('href', icon180);

                    if ($('meta[name="msapplication-TileImage"]').length > 0) {
                        $('meta[name="msapplication-TileImage"]').attr('content', icon270);
                    }
                },
            });
        });
    });
};

CustomizerPreview.prototype._bindBackToTopPosition = function () {
    assert(typeof this._api === 'function', 'API required');

    const api = this._api;

    api('bs_back_to_top_position', function (value) {
        value.bind(function (to) {
            const btn = document.getElementById('bs-btt');
            if (!btn) {
                return;
            }
            btn.classList.remove('bs-btt-l', 'bs-btt-r');
            btn.classList.add(to === 'left' ? 'bs-btt-l' : 'bs-btt-r');
        });
    });
};

CustomizerPreview.prototype._bindBackToTopSettings = function () {
    assert(typeof this._api === 'function', 'API required');

    const api = this._api;
    const $ = this._$;

    /* Enable / Disable toggle */
    api('bs_back_to_top_enabled', function (value) {
        value.bind(function (to) {
            const btn = document.getElementById('bs-btt');
            if (!btn) {
                return;
            }
            if (to) {
                btn.classList.remove('bs-btt-d');
            } else {
                btn.classList.add('bs-btt-d');
            }
        });
    });

    /* Label text */
    api('bs_back_to_top_label', function (value) {
        value.bind(function (to) {
            const btn = document.getElementById('bs-btt');
            if (!btn) {
                return;
            }

            let labelEl = btn.querySelector('.bs-btt-lb');

            if (to) {
                if (!labelEl) {
                    labelEl = document.createElement('span');
                    labelEl.className = 'bs-btt-lb';
                    btn.appendChild(labelEl);
                }
                labelEl.textContent = to;
                btn.classList.add('bs-btt-hl');
                btn.setAttribute('aria-label', to);
            } else {
                if (labelEl) {
                    labelEl.remove();
                }
                btn.classList.remove('bs-btt-hl');
                btn.setAttribute('aria-label', 'Back to top');
            }
        });
    });

    /* Custom icon */
    api('bs_back_to_top_icon', function (value) {
        value.bind(function (to) {
            const btn = document.getElementById('bs-btt');
            if (!btn) {
                return;
            }

            const iconWrap = btn.querySelector('.bs-btt-ic');
            if (!iconWrap) {
                return;
            }

            const defaultSvg =
                '<svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="18 15 12 9 6 15"></polyline></svg>';

            if (!to) {
                iconWrap.innerHTML = defaultSvg;
                return;
            }

            if (typeof bsCustomizerData === 'undefined') {
                return;
            }

            const url = bsCustomizerData.restUrl + to;
            $.ajax({
                url,
                beforeSend: (xhr) => {
                    xhr.setRequestHeader('X-WP-Nonce', bsCustomizerData.nonce);
                },
                success: (data) => {
                    if (!data?.source_url) {
                        iconWrap.innerHTML = defaultSvg;
                        return;
                    }
                    const imgUrl = data.source_url;
                    iconWrap.innerHTML = `<img src="${imgUrl}" width="20" height="20" aria-hidden="true" alt="" style="object-fit:contain;">`;
                },
                error: () => {
                    iconWrap.innerHTML = defaultSvg;
                },
            });
        });
    });
};

CustomizerPreview.prototype._bindContactPoint = function () {
    assert(typeof this._api === 'function', 'API required');
    assert(typeof this._$ === 'function', 'jQuery required');

    const $ = this._$;
    const api = this._api;
    const MAX_BLOCKS = 10;

    api('bs_contact_point', function (value) {
        value.bind(function (raw) {
            let cp = {};
            if (raw && typeof raw === 'string') {
                try {
                    cp = JSON.parse(raw);
                } catch (_e) {
                    cp = {};
                }
            } else if (raw && typeof raw === 'object') {
                cp = raw;
            }

            const company = cp.company ?? '';
            const phone = cp.telephone ?? '';
            const fax = cp.fax_number ?? '';
            const email = cp.email ?? '';
            const addr = cp.address && typeof cp.address === 'object' ? cp.address : {};

            const streetNumber = addr.street_number ?? '';
            const streetAddress = addr.street_address ?? '';
            const postal = addr.postal_code ?? '';
            const city = addr.city ?? '';
            const state = addr.state ?? '';
            const country = addr.country ?? '';

            const line1 = `${streetNumber} ${streetAddress}`.trim();
            const line2Parts = [];
            if (postal) {
                line2Parts.push(postal);
            }
            if (city) {
                line2Parts.push(city);
            }
            if (state) {
                line2Parts.push(state);
            }
            if (country) {
                line2Parts.push(country);
            }
            const line2 = line2Parts.join(' ');

            const widgetStreet = `${streetNumber} ${streetAddress}`.trim();
            const widgetCityParts = [];
            if (postal) {
                widgetCityParts.push(postal);
            }
            if (city) {
                widgetCityParts.push(city);
            }
            const widgetCity = widgetCityParts.join(' ');

            const hasAddress = line1 || line2;
            const phoneTel = phone.replaceAll(/[^0-9+]/g, '');

            const $blocks = $('.bs-cp');
            let blockCount = $blocks.length;
            if (blockCount > MAX_BLOCKS) {
                blockCount = MAX_BLOCKS;
            }

            for (let i = 0; i < blockCount; i++) {
                const $block = $blocks.eq(i);

                $block.find('.bs-cp-co').toggleClass('bs-cp-h', !company);
                $block.find('.bs-cp-co-v').text(company);

                $block.find('.bs-cp-ad').toggleClass('bs-cp-h', !hasAddress);

                $block.find('.bs-cp-ad1').text(line1);
                $block.find('.bs-cp-ad2').text(line2);

                $block.find('.bs-cp-st').text(widgetStreet).toggleClass('bs-cp-h', !widgetStreet);
                $block.find('.bs-cp-ci').text(widgetCity).toggleClass('bs-cp-h', !widgetCity);
                $block.find('.bs-cp-sta').text(state).toggleClass('bs-cp-h', !state);
                $block.find('.bs-cp-ct').text(country).toggleClass('bs-cp-h', !country);

                $block.find('.bs-cp-ph').toggleClass('bs-cp-h', !phone);
                $block.find('.bs-cp-ph-v').text(phone);
                $block.find('.bs-cp-ph-l').attr('href', `tel:${phoneTel}`);

                $block.find('.bs-cp-fx').toggleClass('bs-cp-h', !fax);
                $block.find('.bs-cp-fx-v').text(fax);

                $block.find('.bs-cp-em').toggleClass('bs-cp-h', !email);
                $block.find('.bs-cp-em-v').text(email);
                $block.find('.bs-cp-em-l').attr('href', `mailto:${email}`);
            }
        });
    });
};

/**
 * Live font preview — listens for bs_font_face_css, bs_font_family,
 * and bs_font_enabled changes and injects a <style> block.
 */
CustomizerPreview.prototype._bindFontPreview = function () {
    assert(typeof this._api === 'function', 'API required');

    const api = this._api;
    const FONT_STYLE_ID = 'bs-font-face-preview';

    const SYSTEM_FONT_STACK =
        "-apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, Oxygen-Sans, Ubuntu, Cantarell, 'Helvetica Neue', sans-serif";

    const ensureStyleEl = () => {
        let el = document.getElementById(FONT_STYLE_ID);
        if (!el) {
            el = document.createElement('style');
            el.id = FONT_STYLE_ID;
            document.head.appendChild(el);
        }
        return el;
    };

    const updateFontStyle = () => {
        const enabled = api('bs_font_enabled') ? api('bs_font_enabled').get() : false;
        const faceCss = api('bs_font_face_css') ? api('bs_font_face_css').get() : '';
        const family = api('bs_font_family') ? api('bs_font_family').get() : '';

        const styleEl = ensureStyleEl();

        if (!enabled) {
            /* Override PHP-rendered font CSS with system stack */
            styleEl.textContent = `body, button, input, select, textarea { font-family: ${SYSTEM_FONT_STACK}; }`;
            return;
        }

        if (!faceCss) {
            styleEl.textContent = '';
            return;
        }

        let fullCss = faceCss;
        if (family) {
            fullCss += `\nbody, button, input, select, textarea { font-family: '${family}', -apple-system, BlinkMacSystemFont, 'Segoe UI', sans-serif; }`;
        }

        styleEl.textContent = fullCss;
    };

    api('bs_font_face_css', function (value) {
        value.bind(() => {
            updateFontStyle();
        });
    });

    api('bs_font_family', function (value) {
        value.bind(() => {
            updateFontStyle();
        });
    });

    api('bs_font_enabled', function (value) {
        value.bind(() => {
            updateFontStyle();
        });
    });

    /* Apply current font state on initial load */
    updateFontStyle();
};

CustomizerPreview.prototype._updatePreviewCSS = function () {
    assert(typeof document !== 'undefined', 'document must exist');

    let styleEl = document.getElementById(STYLE_ELEMENT_ID);
    if (!styleEl) {
        styleEl = document.createElement('style');
        styleEl.id = STYLE_ELEMENT_ID;
        document.head.appendChild(styleEl);
    }
    styleEl.textContent = this._buildDynamicCSS();

    assert(styleEl.textContent.length > 0, 'CSS must not be empty');
};

/* Bootstrap — only runs inside the customizer preview iframe */
export function init() {
    if (typeof wp !== 'undefined' && wp.customize && typeof jQuery !== 'undefined') {
        jQuery(($) => {
            new CustomizerPreview(wp.customize, $);
        });
    }
}
