/**
 * CustomizerContactPoint - Fixed-shape form control for managing contact
 * point data (phone, fax, email, contact type, address) inside the
 * WordPress Customizer panel.
 *
 * Syncs data to a hidden textarea bound to the Customizer setting
 * so "Publish" persists changes via the standard Customizer flow.
 *
 * @package BlazingSun
 */

import { assert, escapeHtml } from './utils.js';

const _$ = window.jQuery;
const DEBOUNCE_MS = 300;

/**
 * @param {string} settingId - The Customizer setting ID.
 */
function CustomizerContactPoint(settingId) {
    assert(typeof settingId === 'string', 'settingId must be a string');
    assert(settingId.length > 0, 'settingId must not be empty');

    this.settingId = settingId;
    this.container = null;
    this.textarea = null;
    this._debounceTimer = null;
}

CustomizerContactPoint.prototype.init = function (container) {
    assert(container instanceof HTMLElement, 'container must be an HTMLElement');

    this.container = container;
    this.textarea = container.parentElement.querySelector('.bs-contact-point-textarea');

    assert(this.textarea instanceof HTMLTextAreaElement, 'textarea must exist');

    this._renderForm();
};

/* --- Data access --- */

CustomizerContactPoint.prototype._getData = function () {
    const raw = this.textarea.value;
    let parsed = {};

    try {
        parsed = JSON.parse(raw);
    } catch (_e) {
        parsed = {};
    }

    if (typeof parsed !== 'object' || parsed === null || Array.isArray(parsed)) {
        parsed = {};
    }

    return {
        company: parsed.company ?? '',
        telephone: parsed.telephone ?? '',
        fax_number: parsed.fax_number ?? '',
        email: parsed.email ?? '',
        contact_type: parsed.contact_type ?? 'customer service',
        address: {
            street_number: parsed.address?.street_number ?? '',
            street_address: parsed.address?.street_address ?? '',
            city: parsed.address?.city ?? '',
            state: parsed.address?.state ?? '',
            postal_code: parsed.address?.postal_code ?? '',
            country: parsed.address?.country ?? '',
        },
    };
};

CustomizerContactPoint.prototype._setData = function (data) {
    assert(typeof data === 'object' && data !== null, 'data must be an object');

    const json = JSON.stringify(data);
    this.textarea.value = json;

    const setting = wp.customize(this.settingId);
    if (setting) {
        setting.set(json);
    }
};

/* --- Rendering --- */

CustomizerContactPoint.prototype._renderForm = function () {
    const data = this._getData();
    const self = this;
    const control = wp.customize.control(this.settingId);
    const choices = control?.params?.contact_type_choices ?? { 'customer service': 'Customer Service' };

    let optionsHtml = '';
    const choiceKeys = Object.keys(choices);
    const maxChoices = 20;
    let choiceCount = 0;

    for (const key of choiceKeys) {
        if (choiceCount >= maxChoices) {
            break;
        }
        choiceCount++;

        const label = choices[key];
        const sel = data.contact_type === key ? ' selected' : '';
        optionsHtml += `<option value="${escapeHtml(key)}"${sel}>${escapeHtml(label)}</option>`;
    }

    this.container.innerHTML =
        '<div class="bs-cp-form">' +
        /* Company */
        '<div class="bs-cp-field">' +
        '<label>Company</label>' +
        `<input type="text" class="bs-cp-co" maxlength="200" value="${escapeHtml(data.company)}" placeholder="e.g. Blazing Sun">` +
        '</div>' +
        /* Telephone */
        '<div class="bs-cp-field">' +
        '<label>Telephone</label>' +
        `<input type="text" class="bs-cp-telephone" maxlength="50" value="${escapeHtml(data.telephone)}" placeholder="e.g. +1 (555) 123-4567">` +
        '</div>' +
        /* Fax */
        '<div class="bs-cp-field">' +
        '<label>Fax</label>' +
        `<input type="text" class="bs-cp-fx" maxlength="50" value="${escapeHtml(data.fax_number)}" placeholder="e.g. +1 (555) 123-4568">` +
        '</div>' +
        /* Email */
        '<div class="bs-cp-field">' +
        '<label>Email</label>' +
        `<input type="email" class="bs-cp-em" maxlength="254" value="${escapeHtml(data.email)}" placeholder="e.g. info@example.com">` +
        '</div>' +
        /* Contact Type */
        '<div class="bs-cp-field">' +
        '<label>Contact Type</label>' +
        `<select class="bs-cp-contact-type">${optionsHtml}</select>` +
        '</div>' +
        /* Address divider */
        '<div class="bs-cp-divider"><span>Postal Address</span></div>' +
        /* Street Number */
        '<div class="bs-cp-field">' +
        '<label>Street Number</label>' +
        `<input type="text" class="bs-cp-st-number" maxlength="20" value="${escapeHtml(data.address.street_number)}">` +
        '</div>' +
        /* Street Address */
        '<div class="bs-cp-field">' +
        '<label>Street Address</label>' +
        `<input type="text" class="bs-cp-st-address" maxlength="200" value="${escapeHtml(data.address.street_address)}">` +
        '</div>' +
        /* City */
        '<div class="bs-cp-field">' +
        '<label>City</label>' +
        `<input type="text" class="bs-cp-ci" maxlength="100" value="${escapeHtml(data.address.city)}">` +
        '</div>' +
        /* State */
        '<div class="bs-cp-field">' +
        '<label>State</label>' +
        `<input type="text" class="bs-cp-sta" maxlength="100" value="${escapeHtml(data.address.state)}">` +
        '</div>' +
        /* Postal Code */
        '<div class="bs-cp-field">' +
        '<label>Postal Code</label>' +
        `<input type="text" class="bs-cp-postal-code" maxlength="20" value="${escapeHtml(data.address.postal_code)}">` +
        '</div>' +
        /* Country */
        '<div class="bs-cp-field">' +
        '<label>Country</label>' +
        `<input type="text" class="bs-cp-ct" maxlength="100" value="${escapeHtml(data.address.country)}">` +
        '</div>' +
        '</div>';

    /* Bind change events */
    const form = this.container.querySelector('.bs-cp-form');
    const inputs = form.querySelectorAll('input, select');
    const handler = () => {
        self._onFieldChange();
    };
    const max = 20;
    let count = 0;

    for (const input of inputs) {
        if (count >= max) {
            break;
        }
        count++;
        input.addEventListener('input', handler);
        input.addEventListener('change', handler);
    }
};

/* --- Form reading --- */

CustomizerContactPoint.prototype._readForm = function () {
    const form = this.container.querySelector('.bs-cp-form');

    assert(form instanceof HTMLElement, 'form must exist');

    return {
        company: form.querySelector('.bs-cp-co').value,
        telephone: form.querySelector('.bs-cp-telephone').value,
        fax_number: form.querySelector('.bs-cp-fx').value,
        email: form.querySelector('.bs-cp-em').value,
        contact_type: form.querySelector('.bs-cp-contact-type').value,
        address: {
            street_number: form.querySelector('.bs-cp-st-number').value,
            street_address: form.querySelector('.bs-cp-st-address').value,
            city: form.querySelector('.bs-cp-ci').value,
            state: form.querySelector('.bs-cp-sta').value,
            postal_code: form.querySelector('.bs-cp-postal-code').value,
            country: form.querySelector('.bs-cp-ct').value,
        },
    };
};

/* --- Debounced change handler --- */

CustomizerContactPoint.prototype._onFieldChange = function () {
    const self = this;

    if (this._debounceTimer) {
        clearTimeout(this._debounceTimer);
    }

    this._debounceTimer = setTimeout(() => {
        const data = self._readForm();
        self._setData(data);
    }, DEBOUNCE_MS);
};

/* --- Bootstrap --- */

export function init() {
    wp.customize.control('bs_contact_point', function (control) {
        control.deferred.embedded.done(function () {
            const container = control.container.find('.bs-contact-point-control')[0];

            if (container) {
                const instance = new CustomizerContactPoint('bs_contact_point');
                instance.init(container);
            }
        });
    });
}
