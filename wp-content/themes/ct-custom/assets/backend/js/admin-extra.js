(function () {
    'use strict';

    var statusTimers = new WeakMap();

    function escapeHtml(text) {
        var div = document.createElement('div');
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

        var prevTimer = statusTimers.get(el);
        if (prevTimer) {
            clearTimeout(prevTimer);
        }

        var timer = setTimeout(function () {
            el.textContent = '';
        }, 3000);
        statusTimers.set(el, timer);
    }

    function postForm(ajaxUrl, formData) {
        return fetch(ajaxUrl, {
            method: 'POST',
            credentials: 'same-origin',
            body: formData,
        }).then(function (response) {
            return response.json();
        });
    }

    function initGeneralSettings() {
        var section = document.querySelector('.ct-general-section');
        if (!section) {
            return;
        }

        var toggle = section.querySelector('#bs_back_to_top_enabled');
        var topbarToggle = section.querySelector('#bs_topbar_enabled');
        var themeToggle = section.querySelector('#bs_theme_toggle_enabled');
        var languagesToggle = section.querySelector('#bs_languages_enabled');
        var blogToggle = section.querySelector('#bs_blog_enabled');
        var userManagementToggle = section.querySelector('#bs_user_management_enabled');
        var emailToggle = section.querySelector('#bs_email_enabled');
        var contactThrottleLimit = section.querySelector('#bs_contact_throttle_limit');
        var contactThrottleWindow = section.querySelector('#bs_contact_throttle_window');
        var jwtSecretInput = document.querySelector('#jwt_secret');
        var jwtExpirationInput = document.querySelector('#jwt_expiration_hours');
        var jwtGenerateBtn = document.querySelector('#generate_jwt_secret_btn');
        var jwtForm = document.querySelector('#jwt_auth_form');
        var languagesNavItem = document.querySelector('label[for="rd_languages"]');
        var languagesNavRadio = document.querySelector('#rd_languages');
        var languagesPanel = document.querySelector('.ct-admin-panel--languages');
        var emailNavItem = document.querySelector('label[for="rd_email"]');
        var emailNavRadio = document.querySelector('#rd_email');
        var emailPanel = document.querySelector('.ct-admin-panel--email');
        var statusEl = section.querySelector('#bs_general_status');
        var nonce = section.getAttribute('data-nonce') || '';
        var ajaxUrl = section.getAttribute('data-ajax-url') || window.ajaxurl || '';

        if (!toggle || !topbarToggle || !themeToggle || !nonce || !ajaxUrl) {
            return;
        }

        var saving = false;
        var pending = false;

        function saveGeneral() {
            if (saving) {
                pending = true;
                return;
            }

            saving = true;

            var payload = {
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
            if (contactThrottleLimit) {
                payload.contact_throttle_limit = parseInt(contactThrottleLimit.value, 10) || 1;
            }
            if (contactThrottleWindow) {
                payload.contact_throttle_window = parseInt(contactThrottleWindow.value, 10) || 1;
            }

            var fd = new FormData();
            fd.append('action', 'admin_save_general_settings');
            fd.append('nonce', nonce);
            fd.append('input', JSON.stringify(payload));

            postForm(ajaxUrl, fd)
                .then(function (result) {
                    if (result && result.success) {
                        showStatus(statusEl, result.data && result.data.message ? result.data.message : 'Settings saved.', false);
                        if (window.ctToast && typeof window.ctToast.show === 'function') {
                            window.ctToast.show('General settings saved.', 'success');
                        }
                    } else {
                        showStatus(statusEl, 'Error saving settings.', true);
                        if (window.ctToast && typeof window.ctToast.show === 'function') {
                            window.ctToast.show('Error saving general settings.', 'error');
                        }
                    }
                })
                .catch(function () {
                    showStatus(statusEl, 'Network error.', true);
                    if (window.ctToast && typeof window.ctToast.show === 'function') {
                        window.ctToast.show('Network error saving general settings.', 'error');
                    }
                })
                .finally(function () {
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
            var enabled = !!userManagementToggle.checked;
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
            var enabled = !!emailToggle.checked;
            if (emailNavItem) {
                emailNavItem.style.display = enabled ? '' : 'none';
            }
            if (emailNavRadio) {
                emailNavRadio.disabled = !enabled;
                if (!enabled && emailNavRadio.checked) {
                    var generalRadio = document.querySelector('#rd_general');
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
            var enabled = !!languagesToggle.checked;
            if (languagesNavItem) {
                languagesNavItem.style.display = enabled ? '' : 'none';
            }
            if (languagesNavRadio) {
                languagesNavRadio.disabled = !enabled;
                if (!enabled && languagesNavRadio.checked) {
                    var generalRadio = document.querySelector('#rd_general');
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
            var contactSection = document.querySelector('.ct-contact-admin');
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
                contactSection.dispatchEvent(new CustomEvent('ct-contact-settings-updated'));
            }
        }

        syncJwtState();
        syncEmailNavState();
        syncLanguagesNavState();

        toggle.addEventListener('change', saveGeneral);
        topbarToggle.addEventListener('change', saveGeneral);
        themeToggle.addEventListener('change', saveGeneral);
        if (languagesToggle) {
            languagesToggle.addEventListener('change', function () {
                syncLanguagesNavState();
                saveGeneral();
            });
        }
        if (blogToggle) {
            blogToggle.addEventListener('change', saveGeneral);
        }
        if (userManagementToggle) {
            userManagementToggle.addEventListener('change', function () {
                syncJwtState();
                notifyContactSettings();
                saveGeneral();
            });
        }
        if (emailToggle) {
            emailToggle.addEventListener('change', function () {
                syncEmailNavState();
                notifyContactSettings();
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
        var section = document.querySelector('.ct-seo-section');
        var form = document.getElementById('bs_seo_social_icons_form');
        if (!section || !form) {
            return;
        }

        var nonce = section.getAttribute('data-nonce') || '';
        var ajaxUrl = section.getAttribute('data-ajax-url') || window.ajaxurl || '';

        if (!nonce || !ajaxUrl) {
            return;
        }

        var listEl = document.getElementById('bs_social_icons_list');
        var emptyEl = document.getElementById('bs_social_icons_empty');
        var saveBtn = document.getElementById('bs_social_icons_save');
        var statusEl = document.getElementById('bs_social_icons_status');

        var toggleIcons = document.getElementById('bs_social_icons_enabled');
        var toggleShare = document.getElementById('bs_social_share_enabled');

        var nameInput = document.getElementById('bs_social_icon_name');
        var linkInput = document.getElementById('bs_social_icon_link');
        var mediaIdInput = document.getElementById('bs_social_icon_media_id');
        var mediaUrlInput = document.getElementById('bs_social_icon_media_url');
        var previewEl = document.getElementById('social_icon_preview');
        var selectBtn = document.getElementById('bs_social_icon_select');
        var removeBtn = document.getElementById('bs_social_icon_remove');
        var addBtn = document.getElementById('bs_social_icon_add');
        var cancelBtn = document.getElementById('bs_social_icon_cancel');

        var networks = [];
        try {
            networks = JSON.parse(form.getAttribute('data-networks') || '[]');
        } catch (e) {
            networks = [];
        }
        if (!Array.isArray(networks)) {
            networks = [];
        }

        var editIndex = -1;
        var saving = false;
        var pending = false;

        function setPreview(url) {
            if (!previewEl) {
                return;
            }
            if (!url) {
                previewEl.innerHTML = '<span class="ct-admin-no-image">No icon selected.</span>';
                if (removeBtn) {
                    removeBtn.style.display = 'none';
                }
                return;
            }
            previewEl.innerHTML = '<img src="' + escapeHtml(url) + '" alt="">';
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
            var errors = [];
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

            networks.forEach(function (network, index) {
                var li = document.createElement('li');
                li.className = 'ct-admin-social-item';

                var iconHtml = '';
                if (network.icon_url) {
                    iconHtml = '<img class="ct-admin-social-icon" src="' + escapeHtml(network.icon_url) + '" alt="">';
                } else {
                    iconHtml = '<span class="ct-admin-social-icon"></span>';
                }

                li.innerHTML =
                    '<span class="ct-admin-social-num">' + (index + 1) + '</span>' +
                    iconHtml +
                    '<span class="ct-admin-social-name">' + escapeHtml(network.name || '') + '</span>' +
                    '<a class="ct-admin-social-url" href="' + escapeHtml(network.url || '') + '" target="_blank" rel="noopener">' + escapeHtml(network.url || '') + '</a>' +
                    '<span class="ct-admin-social-actions">' +
                    '<button type="button" class="button ct-admin-edit-social" data-index="' + index + '">Edit</button>' +
                    '<button type="button" class="button ct-admin-remove-social" data-index="' + index + '">Remove</button>' +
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

            var payload = {
                social_icons_enabled: toggleIcons && toggleIcons.checked ? 'on' : 'off',
                share_enabled: !!(toggleShare && toggleShare.checked),
                networks: networks,
            };

            var fd = new FormData();
            fd.append('action', 'admin_save_seo_social_icons');
            fd.append('nonce', nonce);
            fd.append('input', JSON.stringify(payload));

            postForm(ajaxUrl, fd)
                .then(function (result) {
                    if (result && result.success) {
                        showStatus(statusEl, result.data && result.data.message ? result.data.message : 'Social icons saved.', false);
                        if (window.ctToast && typeof window.ctToast.show === 'function') {
                            window.ctToast.show('Social icons saved.', 'success');
                        }
                    } else {
                        showStatus(statusEl, 'Error saving social icons.', true);
                        if (window.ctToast && typeof window.ctToast.show === 'function') {
                            window.ctToast.show('Error saving social icons.', 'error');
                        }
                    }
                })
                .catch(function () {
                    showStatus(statusEl, 'Network error.', true);
                    if (window.ctToast && typeof window.ctToast.show === 'function') {
                        window.ctToast.show('Network error saving social icons.', 'error');
                    }
                })
                .finally(function () {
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

            var nameVal = nameInput.value || '';
            var urlVal = linkInput.value || '';
            var errors = validateNetwork(nameVal, urlVal);

            if (errors.length > 0) {
                if (window.ctToast && typeof window.ctToast.show === 'function') {
                    window.ctToast.show(errors[0], 'error');
                }
                return;
            }

            if (editIndex < 0 && networks.length >= 50) {
                if (window.ctToast && typeof window.ctToast.show === 'function') {
                    window.ctToast.show('Maximum of 50 networks reached.', 'error');
                }
                return;
            }

            var iconIdVal = mediaIdInput ? parseInt(mediaIdInput.value, 10) || 0 : 0;
            var iconUrlVal = mediaUrlInput ? mediaUrlInput.value || '' : '';

            var entry = {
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
            listEl.addEventListener('click', function (event) {
                var editBtn = event.target.closest('.ct-admin-edit-social');
                var removeBtnEl = event.target.closest('.ct-admin-remove-social');

                if (editBtn) {
                    event.preventDefault();
                    var idx = parseInt(editBtn.getAttribute('data-index'), 10);
                    if (!isNaN(idx) && networks[idx]) {
                        editIndex = idx;
                        fillForm(networks[idx]);
                    }
                    return;
                }

                if (removeBtnEl) {
                    event.preventDefault();
                    var rIdx = parseInt(removeBtnEl.getAttribute('data-index'), 10);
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
            addBtn.addEventListener('click', function (event) {
                event.preventDefault();
                handleAddOrUpdate();
            });
        }

        if (cancelBtn) {
            cancelBtn.addEventListener('click', function (event) {
                event.preventDefault();
                resetForm();
            });
        }

        if (saveBtn) {
            saveBtn.addEventListener('click', function (event) {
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
            selectBtn.addEventListener('click', function (event) {
                event.preventDefault();
                var frame = wp.media({
                    title: 'Select Social Icon',
                    button: { text: 'Use This Icon' },
                    multiple: false,
                });

                frame.on('select', function () {
                    var selection = frame.state().get('selection').first();
                    if (!selection) {
                        return;
                    }
                    var data = selection.toJSON();
                    if (!data || !data.id) {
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
            removeBtn.addEventListener('click', function (event) {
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
        var section = document.querySelector('.ct-seo-section');
        var form = document.getElementById('bs_seo_contact_point_form');
        if (!section || !form) {
            return;
        }

        var nonce = section.getAttribute('data-nonce') || '';
        var ajaxUrl = section.getAttribute('data-ajax-url') || window.ajaxurl || '';
        var saveBtn = document.getElementById('bs_seo_contact_point_save');
        var statusEl = document.getElementById('bs_seo_contact_point_status');

        if (!nonce || !ajaxUrl || !saveBtn) {
            return;
        }

        function getVal(id) {
            var el = document.getElementById(id);
            return el ? el.value : '';
        }

        saveBtn.addEventListener('click', function (event) {
            event.preventDefault();

            var payload = {
                company: getVal('bs_cp_company'),
                telephone: getVal('bs_cp_telephone'),
                fax_number: getVal('bs_cp_fax'),
                email: getVal('bs_cp_email'),
                contact_type: getVal('bs_cp_contact_type'),
                address: {
                    street_number: getVal('bs_cp_street_number'),
                    street_address: getVal('bs_cp_street_address'),
                    city: getVal('bs_cp_city'),
                    state: getVal('bs_cp_state'),
                    postal_code: getVal('bs_cp_postal_code'),
                    country: getVal('bs_cp_country'),
                },
            };

            var fd = new FormData();
            fd.append('action', 'admin_save_seo_contact_point');
            fd.append('nonce', nonce);
            fd.append('input', JSON.stringify(payload));

            postForm(ajaxUrl, fd)
                .then(function (result) {
                    if (result && result.success) {
                        showStatus(statusEl, result.data && result.data.message ? result.data.message : 'Contact point saved.', false);
                        if (window.ctToast && typeof window.ctToast.show === 'function') {
                            window.ctToast.show('Contact point saved.', 'success');
                        }
                    } else {
                        showStatus(statusEl, 'Error saving contact point.', true);
                        if (window.ctToast && typeof window.ctToast.show === 'function') {
                            window.ctToast.show('Error saving contact point.', 'error');
                        }
                    }
                })
                .catch(function () {
                    showStatus(statusEl, 'Network error.', true);
                    if (window.ctToast && typeof window.ctToast.show === 'function') {
                        window.ctToast.show('Network error saving contact point.', 'error');
                    }
                });
        });
    }

    function initOptimizationSettings() {
        var section = document.querySelector('.ct-optimization-section');
        if (!section) {
            return;
        }

        var nonce = section.getAttribute('data-nonce') || '';
        var prewarmNonce = section.getAttribute('data-prewarm-nonce') || '';
        var staticCacheNonce = section.getAttribute('data-static-cache-nonce') || '';
        var ajaxUrl = section.getAttribute('data-ajax-url') || window.ajaxurl || '';

        if (!nonce || !ajaxUrl) {
            return;
        }

        var combineJs = section.querySelector('#bs_optimize_combine_js');
        var combineCss = section.querySelector('#bs_optimize_combine_css');
        var inlineJs = section.querySelector('#bs_optimize_inline_js');
        var inlineCss = section.querySelector('#bs_optimize_inline_css');
        var apcuObjectCache = section.querySelector('#bs_optimize_apcu_object_cache');
        var apcuEnabled = section.querySelector('#bs_optimize_apcu_enabled');
        var debugMonitor = section.querySelector('#bs_optimize_debug_monitor');
        var apcuDetailsPanel = section.querySelector('#bs_apcu_cache_details');
        var apcuDisabledNotice = section.querySelector('#bs_apcu_disabled_notice');

        if (apcuObjectCache) {
            apcuObjectCache.addEventListener('change', function () {
                if (apcuDetailsPanel) {
                    apcuDetailsPanel.style.display = apcuObjectCache.checked ? '' : 'none';
                }
                if (apcuDisabledNotice) {
                    apcuDisabledNotice.style.display = apcuObjectCache.checked ? 'none' : '';
                }
            });
        }
        var excludeScripts = section.querySelector('#bs_optimize_exclude_scripts');
        var excludeStyles = section.querySelector('#bs_optimize_exclude_styles');
        var sequentialScripts = section.querySelector('#bs_optimize_sequential_scripts');
        var imageAutoconvert = section.querySelector('#bs_image_autoconvert_enabled');
        var webpQuality = section.querySelector('#bs_image_webp_quality');
        var avifQuality = section.querySelector('#bs_image_avif_quality');
        var staticCacheEnabled = section.querySelector('#bs_static_cache_enabled');
        var staticCacheGenerateBtn = section.querySelector('#bs_static_cache_generate');
        var staticCachePurgeBtn = section.querySelector('#bs_static_cache_purge');
        var staticCacheStatusEl = section.querySelector('#bs_static_cache_status');
        var saveBtn = section.querySelector('#bs_optimization_save');
        var statusEl = section.querySelector('#bs_optimization_status');
        var prewarmBtn = section.querySelector('#bs_optimization_prewarm');
        var prewarmStatusEl = section.querySelector('#bs_optimization_prewarm_status');

        if (!saveBtn) {
            return;
        }

        function parseSequentialTextarea() {
            if (!sequentialScripts) {
                return [];
            }
            var lines = sequentialScripts.value.split('\n');
            var result = [];
            var max = 50;
            for (var i = 0; i < lines.length && i < max; i++) {
                var line = lines[i].trim();
                if (!line) {
                    continue;
                }
                var parts = line.split(':');
                if (parts.length < 2) {
                    continue;
                }
                var handle = parts[0].trim();
                var delay = parseInt(parts[1].trim(), 10);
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
            var payload = {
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

            var fd = new FormData();
            fd.append('action', 'admin_save_optimization_settings');
            fd.append('nonce', nonce);
            fd.append('input', JSON.stringify(payload));

            postForm(ajaxUrl, fd)
                .then(function (result) {
                    if (result && result.success) {
                        showStatus(statusEl, result.data && result.data.message ? result.data.message : 'Settings saved.', false);
                        if (window.ctToast && typeof window.ctToast.show === 'function') {
                            window.ctToast.show('Optimization settings saved.', 'success');
                        }
                    } else {
                        showStatus(statusEl, 'Error saving settings.', true);
                        if (window.ctToast && typeof window.ctToast.show === 'function') {
                            window.ctToast.show('Error saving optimization settings.', 'error');
                        }
                    }
                })
                .catch(function () {
                    showStatus(statusEl, 'Network error.', true);
                    if (window.ctToast && typeof window.ctToast.show === 'function') {
                        window.ctToast.show('Network error saving optimization settings.', 'error');
                    }
                });
        }

        saveBtn.addEventListener('click', function (event) {
            event.preventDefault();
            saveOptimization();
        });

        if (prewarmBtn && prewarmNonce) {
            prewarmBtn.addEventListener('click', function (event) {
                event.preventDefault();
                prewarmBtn.disabled = true;
                showStatus(prewarmStatusEl, 'Prewarming cache...', false);

                var fd = new FormData();
                fd.append('action', 'admin_prewarm_cache');
                fd.append('nonce', prewarmNonce);

                postForm(ajaxUrl, fd)
                    .then(function (result) {
                        if (result && result.success) {
                            var msg = result.data && result.data.message ? result.data.message : 'Cache prewarmed.';
                            showStatus(prewarmStatusEl, msg, false);
                            if (window.ctToast && typeof window.ctToast.show === 'function') {
                                window.ctToast.show(msg, 'success');
                            }
                        } else {
                            showStatus(prewarmStatusEl, 'Error prewarming cache.', true);
                            if (window.ctToast && typeof window.ctToast.show === 'function') {
                                window.ctToast.show('Error prewarming cache.', 'error');
                            }
                        }
                    })
                    .catch(function () {
                        showStatus(prewarmStatusEl, 'Network error.', true);
                        if (window.ctToast && typeof window.ctToast.show === 'function') {
                            window.ctToast.show('Network error during cache prewarm.', 'error');
                        }
                    })
                    .finally(function () {
                        prewarmBtn.disabled = false;
                    });
                });
        }

        if (staticCacheGenerateBtn && staticCacheNonce) {
            staticCacheGenerateBtn.addEventListener('click', function (event) {
                event.preventDefault();
                staticCacheGenerateBtn.disabled = true;
                if (staticCachePurgeBtn) {
                    staticCachePurgeBtn.disabled = true;
                }
                showStatus(staticCacheStatusEl, 'Generating static cache...', false);

                var fd = new FormData();
                fd.append('action', 'admin_generate_static_cache');
                fd.append('nonce', staticCacheNonce);

                postForm(ajaxUrl, fd)
                    .then(function (result) {
                        if (result && result.success) {
                            var msg = result.data && result.data.message ? result.data.message : 'Static cache generated.';
                            showStatus(staticCacheStatusEl, msg, false);
                            if (window.ctToast && typeof window.ctToast.show === 'function') {
                                window.ctToast.show(msg, 'success');
                            }
                        } else {
                            showStatus(staticCacheStatusEl, 'Error generating static cache.', true);
                            if (window.ctToast && typeof window.ctToast.show === 'function') {
                                window.ctToast.show('Error generating static cache.', 'error');
                            }
                        }
                    })
                    .catch(function () {
                        showStatus(staticCacheStatusEl, 'Network error.', true);
                        if (window.ctToast && typeof window.ctToast.show === 'function') {
                            window.ctToast.show('Network error generating static cache.', 'error');
                        }
                    })
                    .finally(function () {
                        staticCacheGenerateBtn.disabled = false;
                        if (staticCachePurgeBtn) {
                            staticCachePurgeBtn.disabled = false;
                        }
                    });
            });
        }

        if (staticCachePurgeBtn && staticCacheNonce) {
            staticCachePurgeBtn.addEventListener('click', function (event) {
                event.preventDefault();
                staticCachePurgeBtn.disabled = true;
                if (staticCacheGenerateBtn) {
                    staticCacheGenerateBtn.disabled = true;
                }
                showStatus(staticCacheStatusEl, 'Purging static cache...', false);

                var fd = new FormData();
                fd.append('action', 'admin_purge_static_cache');
                fd.append('nonce', staticCacheNonce);

                postForm(ajaxUrl, fd)
                    .then(function (result) {
                        if (result && result.success) {
                            var msg = result.data && result.data.message ? result.data.message : 'Static cache purged.';
                            showStatus(staticCacheStatusEl, msg, false);
                            if (window.ctToast && typeof window.ctToast.show === 'function') {
                                window.ctToast.show(msg, 'success');
                            }
                        } else {
                            showStatus(staticCacheStatusEl, 'Error purging static cache.', true);
                            if (window.ctToast && typeof window.ctToast.show === 'function') {
                                window.ctToast.show('Error purging static cache.', 'error');
                            }
                        }
                    })
                    .catch(function () {
                        showStatus(staticCacheStatusEl, 'Network error.', true);
                        if (window.ctToast && typeof window.ctToast.show === 'function') {
                            window.ctToast.show('Network error purging static cache.', 'error');
                        }
                    })
                    .finally(function () {
                        staticCachePurgeBtn.disabled = false;
                        if (staticCacheGenerateBtn) {
                            staticCacheGenerateBtn.disabled = false;
                        }
                    });
            });
        }
    }

    function initBlogSettings() {
        var section = document.querySelector('.ct-blog-section');
        if (!section) {
            return;
        }

        var nonce = section.getAttribute('data-nonce') || '';
        var ajaxUrl = section.getAttribute('data-ajax-url') || window.ajaxurl || '';

        if (!nonce || !ajaxUrl) {
            return;
        }

        var commentsToggle = section.querySelector('#bs_blog_comments_disabled');
        var saveBtn = section.querySelector('#bs_blog_save');
        var statusEl = section.querySelector('#bs_blog_status');

        if (!commentsToggle || !saveBtn) {
            return;
        }

        function saveBlogSettings() {
            var payload = {
                comments_disabled: !!commentsToggle.checked,
            };

            var fd = new FormData();
            fd.append('action', 'admin_save_blog_settings');
            fd.append('nonce', nonce);
            fd.append('input', JSON.stringify(payload));

            postForm(ajaxUrl, fd)
                .then(function (result) {
                    if (result && result.success) {
                        showStatus(statusEl, result.data && result.data.message ? result.data.message : 'Blog settings saved.', false);
                        if (window.ctToast && typeof window.ctToast.show === 'function') {
                            window.ctToast.show('Blog settings saved.', 'success');
                        }
                    } else {
                        showStatus(statusEl, 'Error saving blog settings.', true);
                        if (window.ctToast && typeof window.ctToast.show === 'function') {
                            window.ctToast.show('Error saving blog settings.', 'error');
                        }
                    }
                })
                .catch(function () {
                    showStatus(statusEl, 'Network error.', true);
                    if (window.ctToast && typeof window.ctToast.show === 'function') {
                        window.ctToast.show('Network error saving blog settings.', 'error');
                    }
                });
        }

        saveBtn.addEventListener('click', function (event) {
            event.preventDefault();
            saveBlogSettings();
        });
    }

    function initHreflangTable() {
        var section = document.querySelector('.ct-seo-section');
        var tableWrap = document.getElementById('bs_seo_hreflang_table');
        if (!section || !tableWrap) {
            return;
        }

        var nonce = section.getAttribute('data-nonce') || '';
        var ajaxUrl = section.getAttribute('data-ajax-url') || window.ajaxurl || '';
        if (!nonce || !ajaxUrl) {
            return;
        }

        var saveBtn = document.getElementById('bs_seo_hreflang_save');
        var statusEl = document.getElementById('bs_seo_hreflang_status');
        var modal = document.getElementById('bs_seo_hreflang_modal');
        var modalTitle = document.getElementById('bs_seo_hreflang_modal_title');
        var modalMeta = document.getElementById('bs_seo_hreflang_modal_meta');
        var modalLang = document.getElementById('bs_seo_hreflang_modal_lang');
        var modalUrl = document.getElementById('bs_seo_hreflang_modal_url');
        var modalSave = document.getElementById('bs_seo_hreflang_modal_save');
        var modalCancel = document.getElementById('bs_seo_hreflang_modal_cancel');
        var modalClear = document.getElementById('bs_seo_hreflang_modal_clear');
        var pickerSearch = document.getElementById('bs_seo_hreflang_picker_search');
        var pickerSelect = document.getElementById('bs_seo_hreflang_picker_select');
        var pickerApply = document.getElementById('bs_seo_hreflang_picker_apply');
        var pickerUnlink = document.getElementById('bs_seo_hreflang_picker_unlink');
        var pickerInfo = document.getElementById('bs_seo_hreflang_picker_info');

        var state = {
            languages: [],
            rows: [],
            homeUrls: {},
            candidates: [],
            candidatesLoaded: false
        };
        var saveTimer = null;
        var editing = null;

        function normalizeUrl(url) {
            var value = (url || '').trim();
            if (!value) {
                return '';
            }
            return value;
        }

        function clampIndex(value, min, max) {
            var num = parseInt(value, 10);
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
            var target = parseInt(id, 10);
            if (!state.candidates || !state.candidates.length || isNaN(target)) {
                return null;
            }
            for (var i = 0; i < state.candidates.length; i++) {
                if (parseInt(state.candidates[i].id, 10) === target) {
                    return state.candidates[i];
                }
            }
            return null;
        }

        function renderCandidateOptions(filterValue, selectedId) {
            if (!pickerSelect) {
                return;
            }

            var term = (filterValue || '').trim().toLowerCase();
            pickerSelect.innerHTML = '';

            var maxItems = 1200;
            var count = 0;

            for (var i = 0; i < state.candidates.length; i++) {
                if (count >= maxItems) {
                    break;
                }
                var item = state.candidates[i];
                var text = '#' + item.id + ' — ' + (item.title || '(no title)') + ' (' + (item.lang || '').toUpperCase() + ', ' + (item.type || '') + ')';
                var haystack = (text + ' ' + (item.url || '')).toLowerCase();
                if (term && haystack.indexOf(term) === -1 && String(item.id).indexOf(term) === -1) {
                    continue;
                }
                count++;
                var opt = document.createElement('option');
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

            var fd = new FormData();
            fd.append('action', 'admin_get_seo_hreflang_candidates');
            fd.append('nonce', nonce);

            postForm(ajaxUrl, fd)
                .then(function (result) {
                    if (!result || !result.success) {
                        return;
                    }
                    var data = result.data || {};
                    state.candidates = Array.isArray(data.items) ? data.items : [];
                    state.candidatesLoaded = true;
                    renderCandidateOptions(pickerSearch.value, selectedId);
                })
                .catch(function () {});
        }

        function loadTable() {
            tableWrap.innerHTML = '<p class="ct-seo-hreflang__loading">Loading hreflang table…</p>';
            var fd = new FormData();
            fd.append('action', 'admin_get_seo_hreflang_table');
            fd.append('nonce', nonce);

            postForm(ajaxUrl, fd)
                .then(function (result) {
                    if (!result || !result.success) {
                        tableWrap.innerHTML = '<p class="ct-seo-hreflang__empty">Failed to load hreflang data.</p>';
                        return;
                    }

                    var data = result.data || {};
                    state.languages = Array.isArray(data.languages) ? data.languages : [];
                    state.rows = Array.isArray(data.rows) ? data.rows : [];
                    state.homeUrls = data.home_urls || {};

                    renderTable();
                })
                .catch(function () {
                    tableWrap.innerHTML = '<p class="ct-seo-hreflang__empty">Network error loading hreflang.</p>';
                });
        }

        function renderTable() {
            if (!state.languages.length) {
                tableWrap.innerHTML = '<p class="ct-seo-hreflang__empty">No languages configured.</p>';
                return;
            }

            var rowCount = state.rows.length;
            if (rowCount === 0) {
                tableWrap.innerHTML = '<p class="ct-seo-hreflang__empty">No pages found.</p>';
                return;
            }

            var html = '<table class="ct-seo-hreflang-table"><thead><tr><th>#</th>';
            for (var l = 0; l < state.languages.length; l++) {
                var lang = state.languages[l];
                var label = (lang.iso2 || '').toUpperCase();
                var name = lang.name || label;
                html += '<th>' + escapeHtml(label + ' — ' + name) + '</th>';
            }
            html += '</tr></thead><tbody>';

            for (var i = 0; i < rowCount; i++) {
                html += '<tr><td>' + (i + 1) + '</td>';
                for (var j = 0; j < state.languages.length; j++) {
                    var iso2 = state.languages[j].iso2;
                    var cell = state.rows[i] && state.rows[i].cells ? state.rows[i].cells[iso2] : null;
                    html += '<td data-row="' + i + '" data-lang="' + escapeAttr(iso2) + '">';
                    if (cell) {
                        var title = cell.title || '(no title)';
                        var meta = [];
                        if (cell.post_id && cell.post_id > 0) {
                            meta.push('ID: ' + cell.post_id);
                        }
                        if (cell.url) {
                            meta.push(cell.url);
                        }
                        if (cell.post_type) {
                            meta.push(cell.post_type);
                        }
                        html += '<div class="ct-hreflang-cell">';
                        html += '<button type="button" class="ct-hreflang-item" data-hreflang-action="edit" data-row="' + i + '" data-lang="' + escapeAttr(iso2) + '">';
                        html += '<span class="ct-hreflang-title">' + escapeHtml(title) + '</span>';
                        if (meta.length) {
                            html += '<span class="ct-hreflang-meta">' + escapeHtml(meta.join(' • ')) + '</span>';
                        }
                        html += '</button>';
                        html += '<div class="ct-hreflang-controls">';
                        html += '<button type="button" class="ct-hreflang-move" data-hreflang-action="move" data-dir="up" data-row="' + i + '" data-lang="' + escapeAttr(iso2) + '">↑</button>';
                        html += '<button type="button" class="ct-hreflang-move" data-hreflang-action="move" data-dir="down" data-row="' + i + '" data-lang="' + escapeAttr(iso2) + '">↓</button>';
                        html += '<input type="number" class="ct-hreflang-index" data-hreflang-action="index" data-row="' + i + '" data-lang="' + escapeAttr(iso2) + '" min="1" max="' + rowCount + '" value="' + (i + 1) + '">';
                        html += '</div></div>';
                    } else {
                        html += '<button type="button" class="ct-hreflang-add" data-hreflang-action="add" data-row="' + i + '" data-lang="' + escapeAttr(iso2) + '">Add URL</button>';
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

            var rowCount = state.rows.length;
            if (fromIndex < 0 || fromIndex >= rowCount || toIndex < 0 || toIndex >= rowCount) {
                return;
            }

            var fromRow = state.rows[fromIndex];
            if (!fromRow || !fromRow.cells || !fromRow.cells[lang]) {
                return;
            }

            var cell = fromRow.cells[lang];
            if (toIndex < fromIndex) {
                for (var i = fromIndex; i > toIndex; i--) {
                    var prevRow = state.rows[i - 1];
                    var currentRow = state.rows[i];
                    currentRow.cells = currentRow.cells || {};
                    prevRow = prevRow || { cells: {} };
                    currentRow.cells[lang] = prevRow.cells && prevRow.cells[lang] ? prevRow.cells[lang] : null;
                }
            } else {
                for (var j = fromIndex; j < toIndex; j++) {
                    var nextRow = state.rows[j + 1];
                    var row = state.rows[j];
                    row.cells = row.cells || {};
                    nextRow = nextRow || { cells: {} };
                    row.cells[lang] = nextRow.cells && nextRow.cells[lang] ? nextRow.cells[lang] : null;
                }
            }

            var targetRow = state.rows[toIndex];
            targetRow.cells = targetRow.cells || {};
            targetRow.cells[lang] = cell;
        }

        function openModal(rowIndex, lang, cell) {
            if (!modal || !modalLang || !modalUrl) {
                return;
            }

            editing = { row: rowIndex, lang: lang };

            var title = cell && cell.title ? cell.title : 'Add URL';
            var metaParts = [];
            if (cell && cell.post_type) {
                metaParts.push(cell.post_type);
            }
            if (cell && cell.post_id && cell.post_id > 0) {
                metaParts.push('ID: ' + cell.post_id);
            }

            if (modalTitle) {
                modalTitle.textContent = title;
            }
            if (modalMeta) {
                modalMeta.textContent = metaParts.join(' • ');
            }

            var linked = !!(cell && cell.post_id && cell.post_id > 0);
            var hreflang = cell && cell.custom_lang ? cell.custom_lang : lang;
            var urlValue = '';
            if (cell && cell.custom_url) {
                urlValue = cell.custom_url;
            } else if (cell && cell.url) {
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
                updatePickerInfo('Linked to ID ' + cell.post_id + '. Remove ID link to use a custom URL.');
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
            var row = state.rows[rowIndex];
            if (!row) {
                return;
            }
            row.cells = row.cells || {};
            row.cells[lang] = row.cells[lang] || {};

            for (var key in updates) {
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
            var rowIndex = editing.row;
            var lang = editing.lang;
            var row = state.rows[rowIndex];
            var cell = row && row.cells ? row.cells[lang] : null;

            var hreflang = modalLang.value.trim().toLowerCase();
            var urlValue = normalizeUrl(modalUrl.value);
            var linked = !!(cell && cell.post_id && cell.post_id > 0);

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
                if (row && row.cells) {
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

            var rowIndex = editing.row;
            var lang = editing.lang;
            var row = state.rows[rowIndex];
            var cell = row && row.cells ? row.cells[lang] : null;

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
                if (row && row.cells) {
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

            var selectedId = pickerSelect.value;
            var candidate = findCandidateById(selectedId);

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

            var row = state.rows[editing.row];
            if (row && row.cells) {
                row.cells[editing.lang] = null;
            }

            closeModal();
            renderTable();
            scheduleSave();
        }

        function serializeRows() {
            var rows = [];
            var rowCount = state.rows.length;
            var langCount = state.languages.length;

            for (var i = 0; i < rowCount; i++) {
                var row = state.rows[i];
                if (!row || !row.cells) {
                    continue;
                }
                var cells = {};
                for (var j = 0; j < langCount; j++) {
                    var iso2 = state.languages[j].iso2;
                    var cell = row.cells[iso2];
                    if (!cell) {
                        continue;
                    }
                    var postId = parseInt(cell.post_id || 0, 10);
                    var customUrl = normalizeUrl(cell.custom_url || '');
                    var customLang = (cell.custom_lang || '').trim().toLowerCase();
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
            var payload = {
                rows: serializeRows()
            };

            var fd = new FormData();
            fd.append('action', 'admin_save_seo_hreflang_table');
            fd.append('nonce', nonce);
            fd.append('input', JSON.stringify(payload));

            showStatus(statusEl, 'Saving…', false);
            postForm(ajaxUrl, fd)
                .then(function (result) {
                    if (result && result.success) {
                        showStatus(statusEl, result.data && result.data.message ? result.data.message : 'Saved.', false);
                        if (window.ctToast && typeof window.ctToast.show === 'function') {
                            window.ctToast.show('Hreflang table saved.', 'success');
                        }
                    } else {
                        showStatus(statusEl, 'Error saving hreflang.', true);
                        if (window.ctToast && typeof window.ctToast.show === 'function') {
                            window.ctToast.show('Error saving hreflang table.', 'error');
                        }
                    }
                })
                .catch(function () {
                    showStatus(statusEl, 'Network error.', true);
                });
        }

        function scheduleSave() {
            if (saveTimer) {
                clearTimeout(saveTimer);
            }
            saveTimer = setTimeout(saveTable, 600);
        }

        tableWrap.addEventListener('click', function (event) {
            var actionBtn = event.target.closest('[data-hreflang-action]');
            if (!actionBtn) {
                return;
            }

            var action = actionBtn.getAttribute('data-hreflang-action');
            var rowIndex = parseInt(actionBtn.getAttribute('data-row') || '0', 10);
            var lang = actionBtn.getAttribute('data-lang') || '';
            if (!lang) {
                return;
            }

            if (action === 'move') {
                var dir = actionBtn.getAttribute('data-dir');
                var target = dir === 'up' ? rowIndex - 1 : rowIndex + 1;
                moveCell(lang, rowIndex, target);
                renderTable();
                scheduleSave();
                return;
            }

            if (action === 'edit' || action === 'add') {
                var cell = state.rows[rowIndex] && state.rows[rowIndex].cells ? state.rows[rowIndex].cells[lang] : null;
                openModal(rowIndex, lang, cell);
            }
        });

        tableWrap.addEventListener('change', function (event) {
            var input = event.target;
            if (!input || !input.classList.contains('ct-hreflang-index')) {
                return;
            }
            var rowIndex = parseInt(input.getAttribute('data-row') || '0', 10);
            var lang = input.getAttribute('data-lang') || '';
            var rowCount = state.rows.length;
            if (!lang || rowCount === 0) {
                return;
            }
            var targetIndex = clampIndex(input.value, 1, rowCount) - 1;
            moveCell(lang, rowIndex, targetIndex);
            renderTable();
            scheduleSave();
        });

        if (saveBtn) {
            saveBtn.addEventListener('click', function () {
                saveTable();
            });
        }

        if (modal) {
            modal.addEventListener('click', function (event) {
                if (event.target && event.target.hasAttribute('data-hreflang-modal-close')) {
                    closeModal();
                }
            });
        }

        if (modalCancel) {
            modalCancel.addEventListener('click', function () {
                closeModal();
            });
        }

        if (modalSave) {
            modalSave.addEventListener('click', function () {
                saveModalChanges();
            });
        }

        if (modalClear) {
            modalClear.addEventListener('click', function () {
                clearModalOverride();
            });
        }

        if (pickerSearch) {
            pickerSearch.addEventListener('input', function () {
                if (!state.candidatesLoaded) {
                    loadCandidates();
                    return;
                }
                renderCandidateOptions(pickerSearch.value, pickerSelect ? pickerSelect.value : null);
            });
        }

        if (pickerSelect) {
            pickerSelect.addEventListener('change', function () {
                var candidate = findCandidateById(pickerSelect.value);
                if (candidate) {
                    updatePickerInfo(candidate.url || '');
                }
            });
        }

        if (pickerApply) {
            pickerApply.addEventListener('click', function () {
                applyPickedId();
            });
        }

        if (pickerUnlink) {
            pickerUnlink.addEventListener('click', function () {
                unlinkPickedId();
            });
        }

        loadTable();
    }

    document.addEventListener('DOMContentLoaded', function () {
        initGeneralSettings();
        initSocialIcons();
        initContactPoint();
        initOptimizationSettings();
        initBlogSettings();
        initHreflangTable();
    });
})();
