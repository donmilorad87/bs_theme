(function () {
    'use strict';

    const statusTimers = new WeakMap();

    function escapeHtml(text) {
        const div = document.createElement('div');
        div.textContent = text || '';
        return div.innerHTML;
    }

    function escapeAttr(text) {
        return String(text || '')
            .replace(/&/g, '&amp;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#39;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;');
    }

    function showStatus(el, message, isError) {
        if (!el) {
            return;
        }
        el.textContent = message || '';
        el.style.color = isError ? '#dc2626' : '#059669';

        const prevTimer = statusTimers.get(el);
        if (prevTimer) {
            clearTimeout(prevTimer);
        }

        const timer = setTimeout(() => {
            el.textContent = '';
        }, 3000);
        statusTimers.set(el, timer);
    }

    function postForm(ajaxUrl, formData) {
        return fetch(ajaxUrl, {
            method: 'POST',
            credentials: 'same-origin',
            body: formData,
        }).then(response => {
            return response.json();
        });
    }

    function initGeneralSettings() {
        const section = document.querySelector('.bs-general-section');
        if (!section) {
            return;
        }

        const toggle = section.querySelector('#bs_back_to_top_enabled');
        const topbarToggle = section.querySelector('#bs_topbar_enabled');
        const themeToggle = section.querySelector('#bs_theme_toggle_enabled');
        const languagesToggle = section.querySelector('#bs_languages_enabled');
        const blogToggle = section.querySelector('#bs_blog_enabled');
        const userManagementToggle = section.querySelector('#bs_user_management_enabled');
        const emailToggle = section.querySelector('#bs_email_enabled');
        const searchToggle = section.querySelector('#bs_search_enabled');
        const gdprToggle = section.querySelector('#bs_gdpr_enabled');
        const contactThrottleLimit = section.querySelector('#bs_contact_throttle_limit');
        const contactThrottleWindow = section.querySelector('#bs_contact_throttle_window');
        const jwtSecretInput = document.querySelector('#bs_jwt_secret');
        const jwtExpirationInput = document.querySelector('#bs_jwt_expiration_hours');
        const jwtGenerateBtn = document.querySelector('#bs_generate_jwt_secret_btn');
        const jwtForm = document.querySelector('#bs_jwt_auth_form');
        const languagesNavItem = document.querySelector('label[for="bs_rd_languages"]');
        const languagesNavRadio = document.querySelector('#bs_rd_languages');
        const languagesPanel = document.querySelector('.bs-admin-panel--languages');
        const emailNavItem = document.querySelector('label[for="bs_rd_email"]');
        const emailNavRadio = document.querySelector('#bs_rd_email');
        const emailPanel = document.querySelector('.bs-admin-panel--email');
        const statusEl = section.querySelector('#bs_general_status');
        const nonce = section.getAttribute('data-nonce') || '';
        const ajaxUrl = section.getAttribute('data-ajax-url') || window.ajaxurl || '';

        if (!toggle || !topbarToggle || !themeToggle || !nonce || !ajaxUrl) {
            return;
        }

        let saving = false;
        let pending = false;
        let reloadAfterSave = false;

        function saveGeneral() {
            if (saving) {
                pending = true;
                return;
            }

            saving = true;

            const payload = {
                back_to_top_enabled: !!toggle.checked,
                topbar_enabled: !!topbarToggle.checked,
                theme_toggle_enabled: !!themeToggle.checked,
            };
            if (languagesToggle) {
                payload.languages_enabled = !!languagesToggle.checked;
            }
            if (blogToggle) {
                payload.blog_enabled = !!blogToggle.checked;
            }
            if (userManagementToggle) {
                payload.user_management_enabled = !!userManagementToggle.checked;
            }
            if (emailToggle) {
                payload.email_enabled = !!emailToggle.checked;
            }
            if (searchToggle) {
                payload.search_enabled = !!searchToggle.checked;
            }
            if (gdprToggle) {
                payload.gdpr_enabled = !!gdprToggle.checked;
            }
            if (contactThrottleLimit) {
                payload.contact_throttle_limit = parseInt(contactThrottleLimit.value, 10) || 1;
            }
            if (contactThrottleWindow) {
                payload.contact_throttle_window = parseInt(contactThrottleWindow.value, 10) || 1;
            }

            const fd = new FormData();
            fd.append('action', 'bs_admin_save_general_settings');
            fd.append('nonce', nonce);
            fd.append('input', JSON.stringify(payload));

            postForm(ajaxUrl, fd)
                .then(result => {
                    if (result?.success) {
                        if (reloadAfterSave && !pending) {
                            window.location.reload();
                            return;
                        }
                        showStatus(statusEl, result?.data?.message ? result.data.message : 'Settings saved.', false);
                        if (window.bsToast && typeof window.bsToast.show === 'function') {
                            window.bsToast.show('General settings saved.', 'success');
                        }
                    } else {
                        showStatus(statusEl, 'Error saving settings.', true);
                        if (window.bsToast && typeof window.bsToast.show === 'function') {
                            window.bsToast.show('Error saving general settings.', 'error');
                        }
                    }
                })
                .catch(() => {
                    showStatus(statusEl, 'Network error.', true);
                    if (window.bsToast && typeof window.bsToast.show === 'function') {
                        window.bsToast.show('Network error saving general settings.', 'error');
                    }
                })
                .finally(() => {
                    saving = false;
                    if (pending) {
                        pending = false;
                        saveGeneral();
                    }
                });
        }

        function syncJwtState() {
            if (!userManagementToggle) {
                return;
            }
            const enabled = !!userManagementToggle.checked;
            if (jwtSecretInput) {
                jwtSecretInput.disabled = !enabled;
            }
            if (jwtExpirationInput) {
                jwtExpirationInput.disabled = !enabled;
            }
            if (jwtGenerateBtn) {
                jwtGenerateBtn.disabled = !enabled;
            }
            if (jwtForm) {
                jwtForm.setAttribute('data-user-management-enabled', enabled ? '1' : '0');
            }
        }

        function syncEmailNavState() {
            if (!emailToggle) {
                return;
            }
            const enabled = !!emailToggle.checked;
            if (emailNavItem) {
                emailNavItem.style.display = enabled ? '' : 'none';
            }
            if (emailNavRadio) {
                emailNavRadio.disabled = !enabled;
                if (!enabled && emailNavRadio.checked) {
                    const generalRadio = document.querySelector('#bs_rd_general');
                    if (generalRadio) {
                        generalRadio.checked = true;
                    }
                }
            }
            if (emailPanel) {
                emailPanel.style.display = enabled ? '' : 'none';
            }
        }

        function syncLanguagesNavState() {
            if (!languagesToggle) {
                return;
            }
            const enabled = !!languagesToggle.checked;
            if (languagesNavItem) {
                languagesNavItem.style.display = enabled ? '' : 'none';
            }
            if (languagesNavRadio) {
                languagesNavRadio.disabled = !enabled;
                if (!enabled && languagesNavRadio.checked) {
                    const generalRadio = document.querySelector('#bs_rd_general');
                    if (generalRadio) {
                        generalRadio.checked = true;
                    }
                }
            }
            if (languagesPanel) {
                languagesPanel.style.display = enabled ? '' : 'none';
            }
        }

        function notifyContactSettings() {
            const contactSection = document.querySelector('.bs-contact-admin');
            if (!contactSection) {
                return;
            }
            if (userManagementToggle) {
                contactSection.setAttribute('data-user-management-enabled', userManagementToggle.checked ? '1' : '0');
            }
            if (emailToggle) {
                contactSection.setAttribute('data-email-enabled', emailToggle.checked ? '1' : '0');
            }
            if (typeof CustomEvent === 'function') {
                contactSection.dispatchEvent(new CustomEvent('bs-contact-settings-updated'));
            }
        }

        syncJwtState();
        syncEmailNavState();
        syncLanguagesNavState();

        toggle.addEventListener('change', saveGeneral);
        topbarToggle.addEventListener('change', saveGeneral);
        themeToggle.addEventListener('change', saveGeneral);
        if (languagesToggle) {
            languagesToggle.addEventListener('change', () => {
                syncLanguagesNavState();
                saveGeneral();
            });
        }
        if (blogToggle) {
            blogToggle.addEventListener('change', saveGeneral);
        }
        if (userManagementToggle) {
            userManagementToggle.addEventListener('change', () => {
                syncJwtState();
                notifyContactSettings();
                saveGeneral();
            });
        }
        if (emailToggle) {
            emailToggle.addEventListener('change', () => {
                syncEmailNavState();
                notifyContactSettings();
                saveGeneral();
            });
        }
        if (searchToggle) {
            searchToggle.addEventListener('change', saveGeneral);
        }
        if (gdprToggle) {
            gdprToggle.addEventListener('change', () => {
                // The GDPR page is added to / removed from the admin menu on the server.
                reloadAfterSave = true;
                saveGeneral();
            });
        }
        if (contactThrottleLimit) {
            contactThrottleLimit.addEventListener('change', saveGeneral);
        }
        if (contactThrottleWindow) {
            contactThrottleWindow.addEventListener('change', saveGeneral);
        }
    }

    function initSocialIcons() {
        const section = document.querySelector('.bs-seo-section');
        const form = document.getElementById('bs_seo_social_icons_form');
        if (!section || !form) {
            return;
        }

        const nonce = section.getAttribute('data-nonce') || '';
        const ajaxUrl = section.getAttribute('data-ajax-url') || window.ajaxurl || '';

        if (!nonce || !ajaxUrl) {
            return;
        }

        const listEl = document.getElementById('bs_social_icons_list');
        const emptyEl = document.getElementById('bs_social_icons_empty');
        const saveBtn = document.getElementById('bs_social_icons_save');
        const statusEl = document.getElementById('bs_social_icons_status');

        const toggleIcons = document.getElementById('bs_social_icons_enabled');
        const toggleShare = document.getElementById('bs_social_share_enabled');

        const nameInput = document.getElementById('bs_social_icon_name');
        const linkInput = document.getElementById('bs_social_icon_link');
        const mediaIdInput = document.getElementById('bs_social_icon_media_id');
        const mediaUrlInput = document.getElementById('bs_social_icon_media_url');
        const previewEl = document.getElementById('bs_social_icon_preview');
        const selectBtn = document.getElementById('bs_social_icon_select');
        const removeBtn = document.getElementById('bs_social_icon_remove');
        const addBtn = document.getElementById('bs_social_icon_add');
        const cancelBtn = document.getElementById('bs_social_icon_cancel');

        let networks = [];
        try {
            networks = JSON.parse(form.getAttribute('data-networks') || '[]');
        } catch (e) {
            networks = [];
        }
        if (!Array.isArray(networks)) {
            networks = [];
        }

        let editIndex = -1;
        let saving = false;
        let pending = false;

        function setPreview(url) {
            if (!previewEl) {
                return;
            }
            if (!url) {
                previewEl.innerHTML = '<span class="bs-admin-no-image">No icon selected.</span>';
                if (removeBtn) {
                    removeBtn.style.display = 'none';
                }
                return;
            }
            previewEl.innerHTML = `<img src="${escapeHtml(url)}" alt="">`;
            if (removeBtn) {
                removeBtn.style.display = '';
            }
        }

        function resetForm() {
            if (nameInput) {
                nameInput.value = '';
            }
            if (linkInput) {
                linkInput.value = '';
            }
            if (mediaIdInput) {
                mediaIdInput.value = '0';
            }
            if (mediaUrlInput) {
                mediaUrlInput.value = '';
            }
            setPreview('');
            editIndex = -1;
            if (addBtn) {
                addBtn.textContent = 'Add Network';
            }
            if (cancelBtn) {
                cancelBtn.style.display = 'none';
            }
        }

        function fillForm(network) {
            if (!network) {
                return;
            }
            if (nameInput) {
                nameInput.value = network.name || '';
            }
            if (linkInput) {
                linkInput.value = network.url || '';
            }
            if (mediaIdInput) {
                mediaIdInput.value = network.icon_id ? String(network.icon_id) : '0';
            }
            if (mediaUrlInput) {
                mediaUrlInput.value = network.icon_url || '';
            }
            setPreview(network.icon_url || '');
            if (addBtn) {
                addBtn.textContent = 'Save Changes';
            }
            if (cancelBtn) {
                cancelBtn.style.display = '';
            }
        }

        function validateNetwork(name, url) {
            const errors = [];
            if (!name || name.trim() === '') {
                errors.push('Name is required.');
            }
            if (!url || url.trim() === '') {
                errors.push('URL is required.');
            } else if (!/^https?:\/\//i.test(url.trim())) {
                errors.push('URL must start with http:// or https://.');
            }
            return errors;
        }

        function renderList() {
            if (!listEl) {
                return;
            }

            listEl.innerHTML = '';

            if (!Array.isArray(networks) || networks.length === 0) {
                if (emptyEl) {
                    emptyEl.style.display = '';
                }
                return;
            }

            if (emptyEl) {
                emptyEl.style.display = 'none';
            }

            networks.forEach((network, index) => {
                const li = document.createElement('li');
                li.className = 'bs-admin-social-item';

                let iconHtml = '';
                if (network.icon_url) {
                    iconHtml = `<img class="bs-admin-social-icon" src="${escapeHtml(network.icon_url)}" alt="">`;
                } else {
                    iconHtml = '<span class="bs-admin-social-icon"></span>';
                }

                li.innerHTML =
                    `<span class="bs-admin-social-num">${index + 1}</span>` +
                    iconHtml +
                    `<span class="bs-admin-social-name">${escapeHtml(network.name || '')}</span>` +
                    `<a class="bs-admin-social-url" href="${escapeHtml(network.url || '')}" target="_blank" rel="noopener">${escapeHtml(network.url || '')}</a>` +
                    '<span class="bs-admin-social-actions">' +
                    `<button type="button" class="button bs-admin-edit-social" data-index="${index}">Edit</button>` +
                    `<button type="button" class="button bs-admin-remove-social" data-index="${index}">Remove</button>` +
                    '</span>';

                listEl.appendChild(li);
            });
        }

        function saveSettings() {
            if (saving) {
                pending = true;
                return;
            }

            saving = true;

            const payload = {
                social_icons_enabled: toggleIcons && toggleIcons.checked ? 'on' : 'off',
                share_enabled: !!(toggleShare && toggleShare.checked),
                networks: networks,
            };

            const fd = new FormData();
            fd.append('action', 'bs_admin_save_seo_social_icons');
            fd.append('nonce', nonce);
            fd.append('input', JSON.stringify(payload));

            postForm(ajaxUrl, fd)
                .then(result => {
                    if (result?.success) {
                        showStatus(statusEl, result?.data?.message ? result.data.message : 'Social icons saved.', false);
                        if (window.bsToast && typeof window.bsToast.show === 'function') {
                            window.bsToast.show('Social icons saved.', 'success');
                        }
                    } else {
                        showStatus(statusEl, 'Error saving social icons.', true);
                        if (window.bsToast && typeof window.bsToast.show === 'function') {
                            window.bsToast.show('Error saving social icons.', 'error');
                        }
                    }
                })
                .catch(() => {
                    showStatus(statusEl, 'Network error.', true);
                    if (window.bsToast && typeof window.bsToast.show === 'function') {
                        window.bsToast.show('Network error saving social icons.', 'error');
                    }
                })
                .finally(() => {
                    saving = false;
                    if (pending) {
                        pending = false;
                        saveSettings();
                    }
                });
        }

        function handleAddOrUpdate() {
            if (!nameInput || !linkInput) {
                return;
            }

            const nameVal = nameInput.value || '';
            const urlVal = linkInput.value || '';
            const errors = validateNetwork(nameVal, urlVal);

            if (errors.length > 0) {
                if (window.bsToast && typeof window.bsToast.show === 'function') {
                    window.bsToast.show(errors[0], 'error');
                }
                return;
            }

            if (editIndex < 0 && networks.length >= 50) {
                if (window.bsToast && typeof window.bsToast.show === 'function') {
                    window.bsToast.show('Maximum of 50 networks reached.', 'error');
                }
                return;
            }

            const iconIdVal = mediaIdInput ? parseInt(mediaIdInput.value, 10) || 0 : 0;
            const iconUrlVal = mediaUrlInput ? mediaUrlInput.value || '' : '';

            const entry = {
                name: nameVal.trim(),
                url: urlVal.trim(),
                icon_id: iconIdVal,
                icon_url: iconUrlVal,
            };

            if (editIndex >= 0 && editIndex < networks.length) {
                networks[editIndex] = entry;
            } else {
                networks.push(entry);
            }

            renderList();
            resetForm();
            saveSettings();
        }

        if (listEl) {
            listEl.addEventListener('click', (event) => {
                const editBtn = event.target.closest('.bs-admin-edit-social');
                const removeBtnEl = event.target.closest('.bs-admin-remove-social');

                if (editBtn) {
                    event.preventDefault();
                    const idx = parseInt(editBtn.getAttribute('data-index'), 10);
                    if (!isNaN(idx) && networks[idx]) {
                        editIndex = idx;
                        fillForm(networks[idx]);
                    }
                    return;
                }

                if (removeBtnEl) {
                    event.preventDefault();
                    const rIdx = parseInt(removeBtnEl.getAttribute('data-index'), 10);
                    if (!isNaN(rIdx) && networks[rIdx]) {
                        networks.splice(rIdx, 1);
                        renderList();
                        if (editIndex === rIdx) {
                            resetForm();
                        } else if (editIndex > rIdx) {
                            editIndex -= 1;
                        }
                        saveSettings();
                    }
                }
            });
        }

        if (addBtn) {
            addBtn.addEventListener('click', (event) => {
                event.preventDefault();
                handleAddOrUpdate();
            });
        }

        if (cancelBtn) {
            cancelBtn.addEventListener('click', (event) => {
                event.preventDefault();
                resetForm();
            });
        }

        if (saveBtn) {
            saveBtn.addEventListener('click', (event) => {
                event.preventDefault();
                saveSettings();
            });
        }

        if (toggleIcons) {
            toggleIcons.addEventListener('change', saveSettings);
        }
        if (toggleShare) {
            toggleShare.addEventListener('change', saveSettings);
        }

        if (selectBtn && typeof wp !== 'undefined' && wp.media) {
            selectBtn.addEventListener('click', (event) => {
                event.preventDefault();
                const frame = wp.media({
                    title: 'Select Social Icon',
                    button: { text: 'Use This Icon' },
                    multiple: false,
                });

                frame.on('select', function () {
                    const selection = frame.state().get('selection').first();
                    if (!selection) {
                        return;
                    }
                    const data = selection.toJSON();
                    if (!data?.id) {
                        return;
                    }
                    if (mediaIdInput) {
                        mediaIdInput.value = String(data.id);
                    }
                    if (mediaUrlInput) {
                        mediaUrlInput.value = data.url || '';
                    }
                    setPreview(data.url || '');
                });

                frame.open();
            });
        }

        if (removeBtn) {
            removeBtn.addEventListener('click', (event) => {
                event.preventDefault();
                if (mediaIdInput) {
                    mediaIdInput.value = '0';
                }
                if (mediaUrlInput) {
                    mediaUrlInput.value = '';
                }
                setPreview('');
            });
        }

        renderList();
        resetForm();
    }

    function initContactPoint() {
        const section = document.querySelector('.bs-seo-section');
        const form = document.getElementById('bs_seo_contact_point_form');
        if (!section || !form) {
            return;
        }

        const nonce = section.getAttribute('data-nonce') || '';
        const ajaxUrl = section.getAttribute('data-ajax-url') || window.ajaxurl || '';
        const saveBtn = document.getElementById('bs_seo_contact_point_save');
        const statusEl = document.getElementById('bs_seo_contact_point_status');

        if (!nonce || !ajaxUrl || !saveBtn) {
            return;
        }

        function getVal(id) {
            const el = document.getElementById(id);
            return el ? el.value : '';
        }

        saveBtn.addEventListener('click', (event) => {
            event.preventDefault();

            /* Build contact_option from checkboxes */
            const contactOptions = [];
            const tollFreeEl = document.getElementById('bs_cp_option_toll_free');
            const hearingEl = document.getElementById('bs_cp_option_hearing');
            if (tollFreeEl && tollFreeEl.checked) { contactOptions.push('TollFree'); }
            if (hearingEl && hearingEl.checked) { contactOptions.push('HearingImpairedSupported'); }

            const payload = {
                company: getVal('bs_cp_company'),
                telephone: getVal('bs_cp_telephone'),
                fax_number: getVal('bs_cp_fax'),
                email: getVal('bs_cp_email'),
                contact_type: getVal('bs_cp_contact_type'),
                area_served: getVal('bs_cp_area_served'),
                available_language: getVal('bs_cp_available_language'),
                contact_option: contactOptions.join(','),
                address: {
                    street_number: getVal('bs_cp_street_number'),
                    street_address: getVal('bs_cp_street_address'),
                    city: getVal('bs_cp_city'),
                    state: getVal('bs_cp_state'),
                    postal_code: getVal('bs_cp_postal_code'),
                    country: getVal('bs_cp_country'),
                },
            };

            const fd = new FormData();
            fd.append('action', 'bs_admin_save_seo_contact_point');
            fd.append('nonce', nonce);
            fd.append('input', JSON.stringify(payload));

            postForm(ajaxUrl, fd)
                .then(result => {
                    if (result?.success) {
                        showStatus(statusEl, result?.data?.message ? result.data.message : 'Contact point saved.', false);
                        if (window.bsToast && typeof window.bsToast.show === 'function') {
                            window.bsToast.show('Contact point saved.', 'success');
                        }
                    } else {
                        showStatus(statusEl, 'Error saving contact point.', true);
                        if (window.bsToast && typeof window.bsToast.show === 'function') {
                            window.bsToast.show('Error saving contact point.', 'error');
                        }
                    }
                })
                .catch(() => {
                    showStatus(statusEl, 'Network error.', true);
                    if (window.bsToast && typeof window.bsToast.show === 'function') {
                        window.bsToast.show('Network error saving contact point.', 'error');
                    }
                });
        });
    }

    function initOptimizationSettings() {
        const section = document.querySelector('.bs-optimization-section');
        if (!section) {
            return;
        }

        const nonce = section.getAttribute('data-nonce') || '';
        const prewarmNonce = section.getAttribute('data-prewarm-nonce') || '';
        const staticCacheNonce = section.getAttribute('data-static-cache-nonce') || '';
        const ajaxUrl = section.getAttribute('data-ajax-url') || window.ajaxurl || '';

        if (!nonce || !ajaxUrl) {
            return;
        }

        const combineJs = section.querySelector('#bs_optimize_combine_js');
        const combineCss = section.querySelector('#bs_optimize_combine_css');
        const inlineJs = section.querySelector('#bs_optimize_inline_js');
        const inlineCss = section.querySelector('#bs_optimize_inline_css');
        const apcuObjectCache = section.querySelector('#bs_optimize_apcu_object_cache');
        const apcuEnabled = section.querySelector('#bs_optimize_apcu_enabled');
        const debugMonitor = section.querySelector('#bs_optimize_debug_monitor');
        const apcuDetailsPanel = section.querySelector('#bs_apcu_cache_details');
        const apcuDisabledNotice = section.querySelector('#bs_apcu_disabled_notice');

        if (apcuObjectCache) {
            apcuObjectCache.addEventListener('change', () => {
                if (apcuDetailsPanel) {
                    apcuDetailsPanel.style.display = apcuObjectCache.checked ? '' : 'none';
                }
                if (apcuDisabledNotice) {
                    apcuDisabledNotice.style.display = apcuObjectCache.checked ? 'none' : '';
                }
            });
        }
        const excludeScripts = section.querySelector('#bs_optimize_exclude_scripts');
        const excludeStyles = section.querySelector('#bs_optimize_exclude_styles');
        const sequentialScripts = section.querySelector('#bs_optimize_sequential_scripts');
        const imageAutoconvert = section.querySelector('#bs_image_autoconvert_enabled');
        const webpQuality = section.querySelector('#bs_image_webp_quality');
        const avifQuality = section.querySelector('#bs_image_avif_quality');
        const staticCacheEnabled = section.querySelector('#bs_static_cache_enabled');
        const staticCacheGenerateBtn = section.querySelector('#bs_static_cache_generate');
        const staticCachePurgeBtn = section.querySelector('#bs_static_cache_purge');
        const staticCacheStatusEl = section.querySelector('#bs_static_cache_status');
        const saveBtn = section.querySelector('#bs_optimization_save');
        const statusEl = section.querySelector('#bs_optimization_status');
        const prewarmBtn = section.querySelector('#bs_optimization_prewarm');
        const prewarmStatusEl = section.querySelector('#bs_optimization_prewarm_status');

        if (!saveBtn) {
            return;
        }

        function parseSequentialTextarea() {
            if (!sequentialScripts) {
                return [];
            }
            const lines = sequentialScripts.value.split('\n');
            const result = [];
            const max = 50;
            for (let i = 0; i < lines.length && i < max; i++) {
                const line = lines[i].trim();
                if (!line) {
                    continue;
                }
                const parts = line.split(':');
                if (parts.length < 2) {
                    continue;
                }
                const handle = parts[0].trim();
                let delay = parseInt(parts[1].trim(), 10);
                if (!handle || isNaN(delay) || delay < 0) {
                    continue;
                }
                if (delay > 300) {
                    delay = 300;
                }
                result.push({ handle: handle, delay_seconds: delay });
            }
            return result;
        }

        function saveOptimization() {
            const payload = {
                combine_js: !!(combineJs && combineJs.checked),
                combine_css: !!(combineCss && combineCss.checked),
                inline_js: !!(inlineJs && inlineJs.checked),
                inline_css: !!(inlineCss && inlineCss.checked),
                apcu_object_cache: !!(apcuObjectCache && apcuObjectCache.checked),
                apcu_enabled: !!(apcuEnabled && apcuEnabled.checked),
                debug_monitor: !!(debugMonitor && debugMonitor.checked),
                exclude_scripts: excludeScripts ? excludeScripts.value : '',
                exclude_styles: excludeStyles ? excludeStyles.value : '',
                sequential_scripts: parseSequentialTextarea(),
                static_cache_enabled: !!(staticCacheEnabled && staticCacheEnabled.checked),
                image_autoconvert: !!(imageAutoconvert && imageAutoconvert.checked),
                webp_quality: webpQuality ? parseInt(webpQuality.value, 10) || 82 : 82,
                avif_quality: avifQuality ? parseInt(avifQuality.value, 10) || 60 : 60
            };

            const fd = new FormData();
            fd.append('action', 'bs_admin_save_optimization_settings');
            fd.append('nonce', nonce);
            fd.append('input', JSON.stringify(payload));

            postForm(ajaxUrl, fd)
                .then(result => {
                    if (result?.success) {
                        if (reloadAfterSave && !pending) {
                            window.location.reload();
                            return;
                        }
                        showStatus(statusEl, result?.data?.message ? result.data.message : 'Settings saved.', false);
                        if (window.bsToast && typeof window.bsToast.show === 'function') {
                            window.bsToast.show('Optimization settings saved.', 'success');
                        }
                    } else {
                        showStatus(statusEl, 'Error saving settings.', true);
                        if (window.bsToast && typeof window.bsToast.show === 'function') {
                            window.bsToast.show('Error saving optimization settings.', 'error');
                        }
                    }
                })
                .catch(() => {
                    showStatus(statusEl, 'Network error.', true);
                    if (window.bsToast && typeof window.bsToast.show === 'function') {
                        window.bsToast.show('Network error saving optimization settings.', 'error');
                    }
                });
        }

        saveBtn.addEventListener('click', (event) => {
            event.preventDefault();
            saveOptimization();
        });

        if (prewarmBtn && prewarmNonce) {
            prewarmBtn.addEventListener('click', (event) => {
                event.preventDefault();
                prewarmBtn.disabled = true;
                showStatus(prewarmStatusEl, 'Prewarming cache...', false);

                const fd = new FormData();
                fd.append('action', 'bs_admin_prewarm_cache');
                fd.append('nonce', prewarmNonce);

                postForm(ajaxUrl, fd)
                    .then(result => {
                        if (result?.success) {
                            const msg = result?.data?.message ? result.data.message : 'Cache prewarmed.';
                            showStatus(prewarmStatusEl, msg, false);
                            if (window.bsToast && typeof window.bsToast.show === 'function') {
                                window.bsToast.show(msg, 'success');
                            }
                        } else {
                            showStatus(prewarmStatusEl, 'Error prewarming cache.', true);
                            if (window.bsToast && typeof window.bsToast.show === 'function') {
                                window.bsToast.show('Error prewarming cache.', 'error');
                            }
                        }
                    })
                    .catch(() => {
                        showStatus(prewarmStatusEl, 'Network error.', true);
                        if (window.bsToast && typeof window.bsToast.show === 'function') {
                            window.bsToast.show('Network error during cache prewarm.', 'error');
                        }
                    })
                    .finally(() => {
                        prewarmBtn.disabled = false;
                    });
                });
        }

        if (staticCacheGenerateBtn && staticCacheNonce) {
            staticCacheGenerateBtn.addEventListener('click', (event) => {
                event.preventDefault();
                staticCacheGenerateBtn.disabled = true;
                if (staticCachePurgeBtn) {
                    staticCachePurgeBtn.disabled = true;
                }
                showStatus(staticCacheStatusEl, 'Generating static cache...', false);

                const fd = new FormData();
                fd.append('action', 'bs_admin_generate_static_cache');
                fd.append('nonce', staticCacheNonce);

                postForm(ajaxUrl, fd)
                    .then(result => {
                        if (result?.success) {
                            const msg = result?.data?.message ? result.data.message : 'Static cache generated.';
                            showStatus(staticCacheStatusEl, msg, false);
                            if (window.bsToast && typeof window.bsToast.show === 'function') {
                                window.bsToast.show(msg, 'success');
                            }
                        } else {
                            showStatus(staticCacheStatusEl, 'Error generating static cache.', true);
                            if (window.bsToast && typeof window.bsToast.show === 'function') {
                                window.bsToast.show('Error generating static cache.', 'error');
                            }
                        }
                    })
                    .catch(() => {
                        showStatus(staticCacheStatusEl, 'Network error.', true);
                        if (window.bsToast && typeof window.bsToast.show === 'function') {
                            window.bsToast.show('Network error generating static cache.', 'error');
                        }
                    })
                    .finally(() => {
                        staticCacheGenerateBtn.disabled = false;
                        if (staticCachePurgeBtn) {
                            staticCachePurgeBtn.disabled = false;
                        }
                    });
            });
        }

        if (staticCachePurgeBtn && staticCacheNonce) {
            staticCachePurgeBtn.addEventListener('click', (event) => {
                event.preventDefault();
                staticCachePurgeBtn.disabled = true;
                if (staticCacheGenerateBtn) {
                    staticCacheGenerateBtn.disabled = true;
                }
                showStatus(staticCacheStatusEl, 'Purging static cache...', false);

                const fd = new FormData();
                fd.append('action', 'bs_admin_purge_static_cache');
                fd.append('nonce', staticCacheNonce);

                postForm(ajaxUrl, fd)
                    .then(result => {
                        if (result?.success) {
                            const msg = result?.data?.message ? result.data.message : 'Static cache purged.';
                            showStatus(staticCacheStatusEl, msg, false);
                            if (window.bsToast && typeof window.bsToast.show === 'function') {
                                window.bsToast.show(msg, 'success');
                            }
                        } else {
                            showStatus(staticCacheStatusEl, 'Error purging static cache.', true);
                            if (window.bsToast && typeof window.bsToast.show === 'function') {
                                window.bsToast.show('Error purging static cache.', 'error');
                            }
                        }
                    })
                    .catch(() => {
                        showStatus(staticCacheStatusEl, 'Network error.', true);
                        if (window.bsToast && typeof window.bsToast.show === 'function') {
                            window.bsToast.show('Network error purging static cache.', 'error');
                        }
                    })
                    .finally(() => {
                        staticCachePurgeBtn.disabled = false;
                        if (staticCacheGenerateBtn) {
                            staticCacheGenerateBtn.disabled = false;
                        }
                    });
            });
        }
    }

    function initBlogSettings() {
        const section = document.querySelector('.bs-blog-section');
        if (!section) {
            return;
        }

        const nonce = section.getAttribute('data-nonce') || '';
        const ajaxUrl = section.getAttribute('data-ajax-url') || window.ajaxurl || '';

        if (!nonce || !ajaxUrl) {
            return;
        }

        const commentsToggle = section.querySelector('#bs_blog_comments_disabled');
        const saveBtn = section.querySelector('#bs_blog_save');
        const statusEl = section.querySelector('#bs_blog_status');

        if (!commentsToggle || !saveBtn) {
            return;
        }

        function saveBlogSettings() {
            const payload = {
                comments_disabled: !!commentsToggle.checked,
            };

            const fd = new FormData();
            fd.append('action', 'bs_admin_save_blog_settings');
            fd.append('nonce', nonce);
            fd.append('input', JSON.stringify(payload));

            postForm(ajaxUrl, fd)
                .then(result => {
                    if (result?.success) {
                        showStatus(statusEl, result?.data?.message ? result.data.message : 'Blog settings saved.', false);
                        if (window.bsToast && typeof window.bsToast.show === 'function') {
                            window.bsToast.show('Blog settings saved.', 'success');
                        }
                    } else {
                        showStatus(statusEl, 'Error saving blog settings.', true);
                        if (window.bsToast && typeof window.bsToast.show === 'function') {
                            window.bsToast.show('Error saving blog settings.', 'error');
                        }
                    }
                })
                .catch(() => {
                    showStatus(statusEl, 'Network error.', true);
                    if (window.bsToast && typeof window.bsToast.show === 'function') {
                        window.bsToast.show('Network error saving blog settings.', 'error');
                    }
                });
        }

        saveBtn.addEventListener('click', (event) => {
            event.preventDefault();
            saveBlogSettings();
        });
    }

    function initHreflangTable() {
        const section = document.querySelector('.bs-seo-section');
        const tableWrap = document.getElementById('bs_seo_hreflang_table');
        if (!section || !tableWrap) {
            return;
        }

        const nonce = section.getAttribute('data-nonce') || '';
        const ajaxUrl = section.getAttribute('data-ajax-url') || window.ajaxurl || '';
        if (!nonce || !ajaxUrl) {
            return;
        }

        const saveBtn = document.getElementById('bs_seo_hreflang_save');
        const statusEl = document.getElementById('bs_seo_hreflang_status');
        const modal = document.getElementById('bs_seo_hreflang_modal');
        const modalTitle = document.getElementById('bs_seo_hreflang_modal_title');
        const modalMeta = document.getElementById('bs_seo_hreflang_modal_meta');
        const modalLang = document.getElementById('bs_seo_hreflang_modal_lang');
        const modalUrl = document.getElementById('bs_seo_hreflang_modal_url');
        const modalSave = document.getElementById('bs_seo_hreflang_modal_save');
        const modalCancel = document.getElementById('bs_seo_hreflang_modal_cancel');
        const modalClear = document.getElementById('bs_seo_hreflang_modal_clear');
        const pickerSearch = document.getElementById('bs_seo_hreflang_picker_search');
        const pickerSelect = document.getElementById('bs_seo_hreflang_picker_select');
        const pickerApply = document.getElementById('bs_seo_hreflang_picker_apply');
        const pickerUnlink = document.getElementById('bs_seo_hreflang_picker_unlink');
        const pickerInfo = document.getElementById('bs_seo_hreflang_picker_info');

        const state = {
            languages: [],
            rows: [],
            homeUrls: {},
            candidates: [],
            candidatesLoaded: false
        };
        let saveTimer = null;
        let editing = null;

        function normalizeUrl(url) {
            const value = (url || '').trim();
            if (!value) {
                return '';
            }
            return value;
        }

        function clampIndex(value, min, max) {
            const num = parseInt(value, 10);
            if (isNaN(num)) {
                return min;
            }
            if (num < min) {
                return min;
            }
            if (num > max) {
                return max;
            }
            return num;
        }

        function findCandidateById(id) {
            const target = parseInt(id, 10);
            if (!state.candidates?.length || isNaN(target)) {
                return null;
            }
            for (const candidate of state.candidates) {
                if (parseInt(candidate.id, 10) === target) {
                    return candidate;
                }
            }
            return null;
        }

        function renderCandidateOptions(filterValue, selectedId) {
            if (!pickerSelect) {
                return;
            }

            const term = (filterValue || '').trim().toLowerCase();
            pickerSelect.innerHTML = '';

            const maxItems = 1200;
            let count = 0;

            for (const item of state.candidates) {
                if (count >= maxItems) {
                    break;
                }
                const text = `#${item.id} — ${item.title || '(no title)'} (${(item.lang || '').toUpperCase()}, ${item.type || ''})`;
                const haystack = (`${text} ${item.url || ''}`).toLowerCase();
                if (term && haystack.indexOf(term) === -1 && String(item.id).indexOf(term) === -1) {
                    continue;
                }
                count++;
                const opt = document.createElement('option');
                opt.value = String(item.id);
                opt.textContent = text;
                opt.dataset.url = item.url || '';
                opt.dataset.title = item.title || '';
                opt.dataset.type = item.type || '';
                opt.dataset.lang = item.lang || '';
                pickerSelect.appendChild(opt);
            }

            if (selectedId) {
                pickerSelect.value = String(selectedId);
            }
        }

        function updatePickerInfo(text) {
            if (!pickerInfo) {
                return;
            }
            pickerInfo.textContent = text || '';
        }

        function loadCandidates(selectedId) {
            if (!pickerSelect || !pickerSearch) {
                return;
            }
            if (state.candidatesLoaded) {
                renderCandidateOptions(pickerSearch.value, selectedId);
                return;
            }

            const fd = new FormData();
            fd.append('action', 'bs_admin_get_seo_hreflang_candidates');
            fd.append('nonce', nonce);

            postForm(ajaxUrl, fd)
                .then(result => {
                    if (!result?.success) {
                        return;
                    }
                    const data = result.data || {};
                    state.candidates = Array.isArray(data.items) ? data.items : [];
                    state.candidatesLoaded = true;
                    renderCandidateOptions(pickerSearch.value, selectedId);
                })
                .catch(() => {});
        }

        function loadTable() {
            tableWrap.innerHTML = '<p class="bs-seo-hreflang__loading">Loading hreflang table\u2026</p>';
            const fd = new FormData();
            fd.append('action', 'bs_admin_get_seo_hreflang_table');
            fd.append('nonce', nonce);

            postForm(ajaxUrl, fd)
                .then(result => {
                    if (!result?.success) {
                        tableWrap.innerHTML = '<p class="bs-seo-hreflang__empty">Failed to load hreflang data.</p>';
                        return;
                    }

                    const data = result.data || {};
                    state.languages = Array.isArray(data.languages) ? data.languages : [];
                    state.rows = Array.isArray(data.rows) ? data.rows : [];
                    state.homeUrls = data.home_urls || {};

                    renderTable();
                })
                .catch(() => {
                    tableWrap.innerHTML = '<p class="bs-seo-hreflang__empty">Network error loading hreflang.</p>';
                });
        }

        function renderTable() {
            if (!state.languages.length) {
                tableWrap.innerHTML = '<p class="bs-seo-hreflang__empty">No languages configured.</p>';
                return;
            }

            const rowCount = state.rows.length;
            if (rowCount === 0) {
                tableWrap.innerHTML = '<p class="bs-seo-hreflang__empty">No pages found.</p>';
                return;
            }

            let html = '<table class="bs-seo-hreflang-table"><thead><tr><th>#</th>';
            for (const lang of state.languages) {
                const label = (lang.iso2 || '').toUpperCase();
                const name = lang.name || label;
                html += `<th>${escapeHtml(`${label} — ${name}`)}</th>`;
            }
            html += '</tr></thead><tbody>';

            for (let i = 0; i < rowCount; i++) {
                html += `<tr><td>${i + 1}</td>`;
                for (const langObj of state.languages) {
                    const iso2 = langObj.iso2;
                    const cell = state.rows[i]?.cells ? state.rows[i].cells[iso2] : null;
                    html += `<td data-row="${i}" data-lang="${escapeAttr(iso2)}">`;
                    if (cell) {
                        const title = cell.title || '(no title)';
                        const meta = [];
                        if (cell.post_id && cell.post_id > 0) {
                            meta.push(`ID: ${cell.post_id}`);
                        }
                        if (cell.url) {
                            meta.push(cell.url);
                        }
                        if (cell.post_type) {
                            meta.push(cell.post_type);
                        }
                        html += '<div class="bs-hreflang-cell">';
                        html += `<button type="button" class="bs-hreflang-item" data-hreflang-action="edit" data-row="${i}" data-lang="${escapeAttr(iso2)}">`;
                        html += `<span class="bs-hreflang-title">${escapeHtml(title)}</span>`;
                        if (meta.length) {
                            html += `<span class="bs-hreflang-meta">${escapeHtml(meta.join(' \u2022 '))}</span>`;
                        }
                        html += '</button>';
                        html += '<div class="bs-hreflang-controls">';
                        html += `<button type="button" class="bs-hreflang-move" data-hreflang-action="move" data-dir="up" data-row="${i}" data-lang="${escapeAttr(iso2)}">\u2191</button>`;
                        html += `<button type="button" class="bs-hreflang-move" data-hreflang-action="move" data-dir="down" data-row="${i}" data-lang="${escapeAttr(iso2)}">\u2193</button>`;
                        html += `<input type="number" class="bs-hreflang-index" data-hreflang-action="index" data-row="${i}" data-lang="${escapeAttr(iso2)}" min="1" max="${rowCount}" value="${i + 1}">`;
                        html += '</div></div>';
                    } else {
                        html += `<button type="button" class="bs-hreflang-add" data-hreflang-action="add" data-row="${i}" data-lang="${escapeAttr(iso2)}">Add URL</button>`;
                    }
                    html += '</td>';
                }
                html += '</tr>';
            }
            html += '</tbody></table>';

            tableWrap.innerHTML = html;
        }

        function moveCell(lang, fromIndex, toIndex) {
            if (fromIndex === toIndex) {
                return;
            }

            const rowCount = state.rows.length;
            if (fromIndex < 0 || fromIndex >= rowCount || toIndex < 0 || toIndex >= rowCount) {
                return;
            }

            const fromRow = state.rows[fromIndex];
            if (!fromRow?.cells?.[lang]) {
                return;
            }

            const cell = fromRow.cells[lang];
            if (toIndex < fromIndex) {
                for (let i = fromIndex; i > toIndex; i--) {
                    let prevRow = state.rows[i - 1];
                    const currentRow = state.rows[i];
                    currentRow.cells = currentRow.cells || {};
                    prevRow = prevRow || { cells: {} };
                    currentRow.cells[lang] = prevRow.cells?.[lang] ?? null;
                }
            } else {
                for (let j = fromIndex; j < toIndex; j++) {
                    let nextRow = state.rows[j + 1];
                    const row = state.rows[j];
                    row.cells = row.cells || {};
                    nextRow = nextRow || { cells: {} };
                    row.cells[lang] = nextRow.cells?.[lang] ?? null;
                }
            }

            const targetRow = state.rows[toIndex];
            targetRow.cells = targetRow.cells || {};
            targetRow.cells[lang] = cell;
        }

        function openModal(rowIndex, lang, cell) {
            if (!modal || !modalLang || !modalUrl) {
                return;
            }

            editing = { row: rowIndex, lang: lang };

            const title = cell?.title ? cell.title : 'Add URL';
            const metaParts = [];
            if (cell?.post_type) {
                metaParts.push(cell.post_type);
            }
            if (cell?.post_id && cell.post_id > 0) {
                metaParts.push(`ID: ${cell.post_id}`);
            }

            if (modalTitle) {
                modalTitle.textContent = title;
            }
            if (modalMeta) {
                modalMeta.textContent = metaParts.join(' \u2022 ');
            }

            const linked = !!(cell?.post_id && cell.post_id > 0);
            const hreflang = cell?.custom_lang ? cell.custom_lang : lang;
            let urlValue = '';
            if (cell?.custom_url) {
                urlValue = cell.custom_url;
            } else if (cell?.url) {
                urlValue = cell.url;
            }

            modalLang.value = hreflang || '';
            modalUrl.value = urlValue || '';
            modalUrl.disabled = linked;

            if (pickerUnlink) {
                pickerUnlink.style.display = linked ? '' : 'none';
            }

            if (pickerSearch) {
                pickerSearch.value = '';
            }

            loadCandidates(linked ? cell.post_id : null);
            if (state.candidatesLoaded) {
                renderCandidateOptions('', linked ? cell.post_id : null);
            }

            if (linked) {
                updatePickerInfo(`Linked to ID ${cell.post_id}. Remove ID link to use a custom URL.`);
            } else {
                updatePickerInfo('');
            }

            modal.style.display = 'flex';
            modal.setAttribute('aria-hidden', 'false');
            if (!linked) {
                modalUrl.focus();
            } else {
                modalLang.focus();
            }
        }

        function closeModal() {
            if (!modal) {
                return;
            }
            modal.style.display = 'none';
            modal.setAttribute('aria-hidden', 'true');
            editing = null;
        }

        function updateCell(rowIndex, lang, updates) {
            const row = state.rows[rowIndex];
            if (!row) {
                return;
            }
            row.cells = row.cells || {};
            row.cells[lang] = row.cells[lang] || {};

            for (const key in updates) {
                if (!Object.prototype.hasOwnProperty.call(updates, key)) {
                    continue;
                }
                row.cells[lang][key] = updates[key];
            }
        }

        function saveModalChanges() {
            if (!editing) {
                return;
            }
            const rowIndex = editing.row;
            const lang = editing.lang;
            const row = state.rows[rowIndex];
            const cell = row?.cells ? row.cells[lang] : null;

            const hreflang = modalLang.value.trim().toLowerCase();
            const urlValue = normalizeUrl(modalUrl.value);
            const linked = !!(cell?.post_id && cell.post_id > 0);

            if (linked) {
                updateCell(rowIndex, lang, {
                    custom_lang: hreflang && hreflang !== lang ? hreflang : ''
                });
                closeModal();
                renderTable();
                scheduleSave();
                return;
            }

            if (!cell && !urlValue) {
                closeModal();
                return;
            }

            if (!urlValue) {
                if (row?.cells) {
                    row.cells[lang] = null;
                }
                closeModal();
                renderTable();
                scheduleSave();
                return;
            }

            if (!cell) {
                updateCell(rowIndex, lang, {
                    post_id: 0,
                    title: urlValue || 'Custom URL',
                    url: urlValue,
                    default_url: '',
                    post_type: 'custom',
                    custom_url: urlValue,
                    custom_lang: hreflang && hreflang !== lang ? hreflang : ''
                });
            } else {
                updateCell(rowIndex, lang, {
                    post_id: 0,
                    custom_url: urlValue,
                    custom_lang: hreflang && hreflang !== lang ? hreflang : '',
                    url: urlValue
                });
            }

            closeModal();
            renderTable();
            scheduleSave();
        }

        function clearModalOverride() {
            if (!editing) {
                closeModal();
                return;
            }

            const rowIndex = editing.row;
            const lang = editing.lang;
            const row = state.rows[rowIndex];
            const cell = row?.cells ? row.cells[lang] : null;

            if (!cell) {
                closeModal();
                return;
            }

            if (cell.post_id && cell.post_id > 0) {
                updateCell(rowIndex, lang, {
                    custom_url: '',
                    custom_lang: '',
                    url: cell.default_url || cell.url || ''
                });
            } else {
                if (row?.cells) {
                    row.cells[lang] = null;
                }
            }

            closeModal();
            renderTable();
            scheduleSave();
        }

        function applyPickedId() {
            if (!editing || !pickerSelect) {
                return;
            }

            const selectedId = pickerSelect.value;
            const candidate = findCandidateById(selectedId);

            if (!candidate) {
                updatePickerInfo('Select a page or post to link.');
                return;
            }

            updateCell(editing.row, editing.lang, {
                post_id: parseInt(candidate.id, 10),
                title: candidate.title || '(no title)',
                url: candidate.url || '',
                default_url: candidate.url || '',
                post_type: candidate.type || '',
                custom_url: '',
                custom_lang: ''
            });

            closeModal();
            renderTable();
            scheduleSave();
        }

        function unlinkPickedId() {
            if (!editing) {
                return;
            }

            const row = state.rows[editing.row];
            if (row?.cells) {
                row.cells[editing.lang] = null;
            }

            closeModal();
            renderTable();
            scheduleSave();
        }

        function serializeRows() {
            const rows = [];
            const rowCount = state.rows.length;
            const langCount = state.languages.length;

            for (let i = 0; i < rowCount; i++) {
                const row = state.rows[i];
                if (!row?.cells) {
                    continue;
                }
                const cells = {};
                for (let j = 0; j < langCount; j++) {
                    const iso2 = state.languages[j].iso2;
                    const cell = row.cells[iso2];
                    if (!cell) {
                        continue;
                    }
                    const postId = parseInt(cell.post_id || 0, 10);
                    let customUrl = normalizeUrl(cell.custom_url || '');
                    const customLang = (cell.custom_lang || '').trim().toLowerCase();
                    if (postId > 0) {
                        customUrl = '';
                    }
                    if (!postId && !customUrl && !customLang) {
                        continue;
                    }
                    cells[iso2] = {
                        post_id: postId,
                        custom_url: customUrl,
                        custom_lang: customLang
                    };
                }
                if (Object.keys(cells).length) {
                    rows.push({ cells: cells });
                }
            }

            return rows;
        }

        function saveTable() {
            if (!state.languages.length) {
                return;
            }
            const payload = {
                rows: serializeRows()
            };

            const fd = new FormData();
            fd.append('action', 'bs_admin_save_seo_hreflang_table');
            fd.append('nonce', nonce);
            fd.append('input', JSON.stringify(payload));

            showStatus(statusEl, 'Saving\u2026', false);
            postForm(ajaxUrl, fd)
                .then(result => {
                    if (result?.success) {
                        showStatus(statusEl, result?.data?.message ? result.data.message : 'Saved.', false);
                        if (window.bsToast && typeof window.bsToast.show === 'function') {
                            window.bsToast.show('Hreflang table saved.', 'success');
                        }
                    } else {
                        showStatus(statusEl, 'Error saving hreflang.', true);
                        if (window.bsToast && typeof window.bsToast.show === 'function') {
                            window.bsToast.show('Error saving hreflang table.', 'error');
                        }
                    }
                })
                .catch(() => {
                    showStatus(statusEl, 'Network error.', true);
                });
        }

        function scheduleSave() {
            if (saveTimer) {
                clearTimeout(saveTimer);
            }
            saveTimer = setTimeout(saveTable, 600);
        }

        tableWrap.addEventListener('click', (event) => {
            const actionBtn = event.target.closest('[data-hreflang-action]');
            if (!actionBtn) {
                return;
            }

            const action = actionBtn.getAttribute('data-hreflang-action');
            const rowIndex = parseInt(actionBtn.getAttribute('data-row') || '0', 10);
            const lang = actionBtn.getAttribute('data-lang') || '';
            if (!lang) {
                return;
            }

            if (action === 'move') {
                const dir = actionBtn.getAttribute('data-dir');
                const target = dir === 'up' ? rowIndex - 1 : rowIndex + 1;
                moveCell(lang, rowIndex, target);
                renderTable();
                scheduleSave();
                return;
            }

            if (action === 'edit' || action === 'add') {
                const cell = state.rows[rowIndex]?.cells ? state.rows[rowIndex].cells[lang] : null;
                openModal(rowIndex, lang, cell);
            }
        });

        tableWrap.addEventListener('change', (event) => {
            const input = event.target;
            if (!input?.classList.contains('bs-hreflang-index')) {
                return;
            }
            const rowIndex = parseInt(input.getAttribute('data-row') || '0', 10);
            const lang = input.getAttribute('data-lang') || '';
            const rowCount = state.rows.length;
            if (!lang || rowCount === 0) {
                return;
            }
            const targetIndex = clampIndex(input.value, 1, rowCount) - 1;
            moveCell(lang, rowIndex, targetIndex);
            renderTable();
            scheduleSave();
        });

        if (saveBtn) {
            saveBtn.addEventListener('click', () => {
                saveTable();
            });
        }

        if (modal) {
            modal.addEventListener('click', (event) => {
                if (event.target?.hasAttribute('data-hreflang-modal-close')) {
                    closeModal();
                }
            });
        }

        if (modalCancel) {
            modalCancel.addEventListener('click', () => {
                closeModal();
            });
        }

        if (modalSave) {
            modalSave.addEventListener('click', () => {
                saveModalChanges();
            });
        }

        if (modalClear) {
            modalClear.addEventListener('click', () => {
                clearModalOverride();
            });
        }

        if (pickerSearch) {
            pickerSearch.addEventListener('input', () => {
                if (!state.candidatesLoaded) {
                    loadCandidates();
                    return;
                }
                renderCandidateOptions(pickerSearch.value, pickerSelect ? pickerSelect.value : null);
            });
        }

        if (pickerSelect) {
            pickerSelect.addEventListener('change', () => {
                const candidate = findCandidateById(pickerSelect.value);
                if (candidate) {
                    updatePickerInfo(candidate.url || '');
                }
            });
        }

        if (pickerApply) {
            pickerApply.addEventListener('click', () => {
                applyPickedId();
            });
        }

        if (pickerUnlink) {
            pickerUnlink.addEventListener('click', () => {
                unlinkPickedId();
            });
        }

        loadTable();
    }

    function initRobotsTxt() {
        const section = document.querySelector('.bs-seo-section');
        const form = document.getElementById('bs_seo_robots_txt_form');
        if (!section || !form) {
            return;
        }

        const nonce = section.getAttribute('data-nonce') || '';
        const ajaxUrl = section.getAttribute('data-ajax-url') || window.ajaxurl || '';
        const contentArea = document.getElementById('bs_seo_robots_txt_content');
        const saveBtn = document.getElementById('bs_seo_robots_txt_save');
        const defaultBtn = document.getElementById('bs_seo_robots_txt_default');
        const statusEl = document.getElementById('bs_seo_robots_txt_status');

        if (!nonce || !ajaxUrl || !saveBtn || !contentArea) {
            return;
        }

        /* Load current content */
        const loadFd = new FormData();
        loadFd.append('action', 'bs_admin_load_seo_robots_txt');
        loadFd.append('nonce', nonce);

        postForm(ajaxUrl, loadFd).then(result => {
            if (result.success && result.data) {
                contentArea.value = result.data.content || '';
            }
        });

        /* Save */
        saveBtn.addEventListener('click', () => {
            const fd = new FormData();
            fd.append('action', 'bs_admin_save_seo_robots_txt');
            fd.append('nonce', nonce);
            fd.append('input', JSON.stringify({ content: contentArea.value }));

            postForm(ajaxUrl, fd).then(result => {
                if (result.success) {
                    showStatus(statusEl, result.data.message || 'Saved.', false);
                } else {
                    showStatus(statusEl, result.data?.message || 'Error saving.', true);
                }
            });
        });

        /* Load Default */
        if (defaultBtn) {
            defaultBtn.addEventListener('click', () => {
                const fd = new FormData();
                fd.append('action', 'bs_admin_load_seo_robots_txt');
                fd.append('nonce', nonce);
                fd.append('default', '1');

                postForm(ajaxUrl, fd).then(result => {
                    if (result.success && result.data) {
                        contentArea.value = result.data.content || '';
                        showStatus(statusEl, 'Default loaded.', false);
                    }
                });
            });
        }
    }

    document.addEventListener('DOMContentLoaded', () => {
        initGeneralSettings();
        initSocialIcons();
        initContactPoint();
        initRobotsTxt();
        initOptimizationSettings();
        initBlogSettings();
        initHreflangTable();
    });
})();
