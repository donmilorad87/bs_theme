/**
 * CustomizerSocialNetworks - Repeater control for managing social
 * network entries (name, URL, icon) inside the WordPress Customizer panel.
 *
 * Syncs data to a hidden textarea bound to the Customizer setting
 * so "Publish" persists changes via the standard Customizer flow.
 *
 * @package BlazingSun
 */

import { assert, escapeHtml } from './utils.js';

const MAX_NETWORKS = 50;

/**
 * @param {string} settingId - The Customizer setting ID.
 */
function CustomizerSocialNetworks(settingId) {
    assert(typeof settingId === 'string', 'settingId must be a string');
    assert(settingId.length > 0, 'settingId must not be empty');

    this.settingId = settingId;
    this.container = null;
    this.textarea = null;
    this.editIndex = -1;
}

CustomizerSocialNetworks.prototype.init = function (container) {
    assert(container instanceof HTMLElement, 'container must be an HTMLElement');

    this.container = container;
    this.textarea = container.parentElement.querySelector('.bs-social-networks-textarea');

    assert(this.textarea instanceof HTMLTextAreaElement, 'textarea must exist');

    this._renderList();
    this._renderForm();
};

/* --- Data access --- */

CustomizerSocialNetworks.prototype._getNetworks = function () {
    const raw = this.textarea.value;
    let parsed = [];

    try {
        parsed = JSON.parse(raw);
    } catch (_e) {
        parsed = [];
    }

    if (!Array.isArray(parsed)) {
        parsed = [];
    }

    return parsed;
};

CustomizerSocialNetworks.prototype._setNetworks = function (networks) {
    assert(Array.isArray(networks), 'networks must be an array');

    const json = JSON.stringify(networks);
    this.textarea.value = json;

    /* Push to Customizer so it marks dirty + triggers selective refresh */
    const setting = wp.customize(this.settingId);
    if (setting) {
        setting.set(json);
    }
};

/* --- Rendering --- */

CustomizerSocialNetworks.prototype._renderList = function () {
    const networks = this._getNetworks();
    let listEl = this.container.querySelector('.bs-sn-list');

    if (!listEl) {
        listEl = document.createElement('div');
        listEl.className = 'bs-sn-list';
        this.container.insertBefore(listEl, this.container.firstChild);
    }

    if (networks.length === 0) {
        listEl.innerHTML = '<p class="bs-sn-empty">No social networks added yet.</p>';
        this._bindListButtons();
        return;
    }

    let html = '';
    let count = 0;

    for (let i = 0; i < networks.length; i++) {
        if (count >= MAX_NETWORKS) {
            break;
        }
        count++;

        const n = networks[i];
        const iconHtml = n.icon_url
            ? `<img src="${escapeHtml(n.icon_url)}" alt="" class="bs-sn-icon-preview">`
            : '<span class="bs-sn-icon-placeholder dashicons dashicons-share"></span>';

        html +=
            `<div class="bs-sn-item" data-index="${i}">` +
            `<span class="bs-sn-item-icon">${iconHtml}</span>` +
            `<span class="bs-sn-item-name">${escapeHtml(n.name ?? '')}</span>` +
            '<span class="bs-sn-item-actions">' +
            `<button type="button" class="button bs-sn-edit" data-index="${i}" title="Edit">` +
            '<span class="dashicons dashicons-edit"></span>' +
            '</button>' +
            `<button type="button" class="button bs-sn-remove" data-index="${i}" title="Remove">` +
            '<span class="dashicons dashicons-trash"></span>' +
            '</button>' +
            '</span>' +
            '</div>';
    }

    listEl.innerHTML = html;
    this._bindListButtons();
};

CustomizerSocialNetworks.prototype._renderForm = function () {
    const existing = this.container.querySelector('.bs-sn-form');
    if (existing) {
        return;
    }

    const form = document.createElement('div');
    form.className = 'bs-sn-form';

    form.innerHTML =
        '<div class="bs-sn-form-field">' +
        '<label>Name</label>' +
        '<input type="text" class="bs-sn-input-name" maxlength="100" placeholder="e.g. Facebook">' +
        '</div>' +
        '<div class="bs-sn-form-field">' +
        '<label>URL</label>' +
        '<input type="url" class="bs-sn-input-url" maxlength="500" placeholder="https://">' +
        '</div>' +
        '<div class="bs-sn-form-field">' +
        '<label>Icon</label>' +
        '<div class="bs-sn-icon-row">' +
        '<div class="bs-sn-icon-thumb"></div>' +
        '<button type="button" class="button bs-sn-select-icon">Select Icon</button>' +
        '<button type="button" class="button bs-sn-remove-icon" style="display:none;">Remove</button>' +
        '</div>' +
        '<input type="hidden" class="bs-sn-input-icon-id" value="0">' +
        '<input type="hidden" class="bs-sn-input-icon-url" value="">' +
        '</div>' +
        '<div class="bs-sn-form-field bs-sn-form-errors"></div>' +
        '<div class="bs-sn-form-actions">' +
        '<button type="button" class="button button-primary bs-sn-save">Add Network</button>' +
        '<button type="button" class="button bs-sn-cancel" style="display:none;">Cancel</button>' +
        '</div>';

    this.container.appendChild(form);
    this._bindFormButtons(form);
};

/* --- List event delegation --- */

CustomizerSocialNetworks.prototype._bindListButtons = function () {
    const self = this;
    const listEl = this.container.querySelector('.bs-sn-list');

    if (!listEl) {
        return;
    }

    /* Remove old listeners by cloning */
    const clone = listEl.cloneNode(true);
    listEl.parentNode.replaceChild(clone, listEl);

    clone.addEventListener('click', (e) => {
        const btn = e.target.closest('.bs-sn-edit');
        if (btn) {
            e.preventDefault();
            const idx = parseInt(btn.getAttribute('data-index'), 10);
            self._startEdit(idx);
            return;
        }

        const removeBtn = e.target.closest('.bs-sn-remove');
        if (removeBtn) {
            e.preventDefault();
            const removeIdx = parseInt(removeBtn.getAttribute('data-index'), 10);
            self._removeNetwork(removeIdx);
        }
    });
};

/* --- Form event bindings --- */

CustomizerSocialNetworks.prototype._bindFormButtons = function (form) {
    const self = this;

    form.querySelector('.bs-sn-select-icon').addEventListener('click', (e) => {
        e.preventDefault();
        self._openMediaLibrary((id, url) => {
            form.querySelector('.bs-sn-input-icon-id').value = id;
            form.querySelector('.bs-sn-input-icon-url').value = url;

            const thumb = form.querySelector('.bs-sn-icon-thumb');
            thumb.innerHTML = `<img src="${escapeHtml(url)}" alt="">`;

            form.querySelector('.bs-sn-remove-icon').style.display = '';
        });
    });

    form.querySelector('.bs-sn-remove-icon').addEventListener('click', function (e) {
        e.preventDefault();
        form.querySelector('.bs-sn-input-icon-id').value = '0';
        form.querySelector('.bs-sn-input-icon-url').value = '';
        form.querySelector('.bs-sn-icon-thumb').innerHTML = '';
        this.style.display = 'none';
    });

    form.querySelector('.bs-sn-save').addEventListener('click', (e) => {
        e.preventDefault();
        if (self.editIndex >= 0) {
            self._saveEdit();
        } else {
            self._addNetwork();
        }
    });

    form.querySelector('.bs-sn-cancel').addEventListener('click', (e) => {
        e.preventDefault();
        self._cancelEdit();
    });
};

/* --- CRUD operations --- */

CustomizerSocialNetworks.prototype._addNetwork = function () {
    const form = this.container.querySelector('.bs-sn-form');
    const data = this._readFormData(form);
    const errors = this._validateForm(data.name, data.url, data.iconId);

    if (errors.length > 0) {
        this._showErrors(form, errors);
        return;
    }

    const networks = this._getNetworks();

    if (networks.length >= MAX_NETWORKS) {
        this._showErrors(form, [`Maximum of ${MAX_NETWORKS} networks reached.`]);
        return;
    }

    networks.push({
        name: data.name,
        url: data.url,
        icon_id: data.iconId,
        icon_url: data.iconUrl,
    });

    this._setNetworks(networks);
    this._clearForm(form);
    this._renderList();
};

CustomizerSocialNetworks.prototype._startEdit = function (index) {
    assert(typeof index === 'number', 'index must be a number');

    const networks = this._getNetworks();

    if (index < 0 || index >= networks.length) {
        return;
    }

    this.editIndex = index;
    const n = networks[index];
    const form = this.container.querySelector('.bs-sn-form');

    form.querySelector('.bs-sn-input-name').value = n.name ?? '';
    form.querySelector('.bs-sn-input-url').value = n.url ?? '';
    form.querySelector('.bs-sn-input-icon-id').value = n.icon_id ?? 0;
    form.querySelector('.bs-sn-input-icon-url').value = n.icon_url ?? '';

    const thumb = form.querySelector('.bs-sn-icon-thumb');
    if (n.icon_url) {
        thumb.innerHTML = `<img src="${escapeHtml(n.icon_url)}" alt="">`;
        form.querySelector('.bs-sn-remove-icon').style.display = '';
    } else {
        thumb.innerHTML = '';
        form.querySelector('.bs-sn-remove-icon').style.display = 'none';
    }

    form.querySelector('.bs-sn-save').textContent = 'Save Changes';
    form.querySelector('.bs-sn-cancel').style.display = '';

    this._clearErrors(form);
};

CustomizerSocialNetworks.prototype._saveEdit = function () {
    const form = this.container.querySelector('.bs-sn-form');
    const data = this._readFormData(form);
    const errors = this._validateForm(data.name, data.url, data.iconId);

    if (errors.length > 0) {
        this._showErrors(form, errors);
        return;
    }

    const networks = this._getNetworks();

    if (this.editIndex < 0 || this.editIndex >= networks.length) {
        this._cancelEdit();
        return;
    }

    networks[this.editIndex] = {
        name: data.name,
        url: data.url,
        icon_id: data.iconId,
        icon_url: data.iconUrl,
    };

    this._setNetworks(networks);
    this._cancelEdit();
    this._renderList();
};

CustomizerSocialNetworks.prototype._cancelEdit = function () {
    this.editIndex = -1;

    const form = this.container.querySelector('.bs-sn-form');

    this._clearForm(form);
    form.querySelector('.bs-sn-save').textContent = 'Add Network';
    form.querySelector('.bs-sn-cancel').style.display = 'none';
};

CustomizerSocialNetworks.prototype._removeNetwork = function (index) {
    assert(typeof index === 'number', 'index must be a number');

    const networks = this._getNetworks();

    if (index < 0 || index >= networks.length) {
        return;
    }

    networks.splice(index, 1);
    this._setNetworks(networks);

    /* Reset edit state if we were editing the removed item */
    if (this.editIndex === index) {
        this._cancelEdit();
    } else if (this.editIndex > index) {
        this.editIndex--;
    }

    this._renderList();
};

/* --- Media library --- */

CustomizerSocialNetworks.prototype._openMediaLibrary = function (callback) {
    assert(typeof callback === 'function', 'callback must be a function');

    const frame = wp.media({
        title: 'Select Social Icon',
        button: { text: 'Use This Icon' },
        multiple: false,
    });

    frame.on('select', () => {
        const attachment = frame.state().get('selection').first().toJSON();

        assert(attachment?.id, 'Attachment must have an id');

        callback(attachment.id, attachment.url);
    });

    frame.open();
};

/* --- Validation --- */

CustomizerSocialNetworks.prototype._validateForm = function (name, url, _iconId) {
    assert(typeof name === 'string', 'name must be a string');
    assert(typeof url === 'string', 'url must be a string');

    const errors = [];

    if (name.trim() === '') {
        errors.push('Name is required.');
    }

    if (url.trim() === '') {
        errors.push('URL is required.');
    } else if (!/^https?:\/\/.+/i.test(url.trim())) {
        errors.push('URL must start with http:// or https://.');
    }

    return errors;
};

/* --- Form helpers --- */

CustomizerSocialNetworks.prototype._readFormData = function (form) {
    return {
        name: form.querySelector('.bs-sn-input-name').value,
        url: form.querySelector('.bs-sn-input-url').value,
        iconId: parseInt(form.querySelector('.bs-sn-input-icon-id').value, 10) || 0,
        iconUrl: form.querySelector('.bs-sn-input-icon-url').value,
    };
};

CustomizerSocialNetworks.prototype._clearForm = function (form) {
    form.querySelector('.bs-sn-input-name').value = '';
    form.querySelector('.bs-sn-input-url').value = '';
    form.querySelector('.bs-sn-input-icon-id').value = '0';
    form.querySelector('.bs-sn-input-icon-url').value = '';
    form.querySelector('.bs-sn-icon-thumb').innerHTML = '';
    form.querySelector('.bs-sn-remove-icon').style.display = 'none';

    this._clearErrors(form);
};

CustomizerSocialNetworks.prototype._showErrors = function (form, errors) {
    assert(Array.isArray(errors), 'errors must be an array');

    const el = form.querySelector('.bs-sn-form-errors');
    let html = '';
    let count = 0;

    for (const error of errors) {
        if (count >= 5) {
            break;
        }
        count++;
        html += `<p class="bs-sn-error">${escapeHtml(error)}</p>`;
    }

    el.innerHTML = html;
};

CustomizerSocialNetworks.prototype._clearErrors = function (form) {
    const el = form.querySelector('.bs-sn-form-errors');
    if (el) {
        el.innerHTML = '';
    }
};

/* --- Bootstrap --- */

export function init() {
    wp.customize.control('bs_social_networks', function (control) {
        control.deferred.embedded.done(function () {
            const container = control.container.find('.bs-social-networks-control')[0];

            if (container) {
                const instance = new CustomizerSocialNetworks('bs_social_networks');
                instance.init(container);
            }
        });
    });
}
