/**
 * CustomizerExportImport - Export/Import control for the WordPress Customizer panel.
 *
 * Renders export button and import file picker inside the Customizer panel.
 * Uses the same AJAX endpoints as the admin page (bs_admin_export_settings,
 * bs_admin_import_settings).
 *
 * Depends on wp.customize, jQuery, and bsExportImportData (localized).
 *
 * @package BlazingSun
 */

import { assert } from './utils.js';

const $ = window.jQuery;
const MAX_FILE_SIZE_MB = 10;

/**
 * @param {string} settingId - The Customizer setting ID.
 */
function CustomizerExportImport(settingId) {
    assert(typeof settingId === 'string', 'settingId must be a string');
    assert(settingId.length > 0, 'settingId must not be empty');

    this.settingId = settingId;
    this.container = null;
    this._exporting = false;
    this._importing = false;
}

CustomizerExportImport.prototype.init = function (container) {
    assert(container instanceof HTMLElement, 'container must be an HTMLElement');

    this.container = container;
    this._render();
};

CustomizerExportImport.prototype._render = function () {
    assert(this.container instanceof HTMLElement, 'container must exist');

    const self = this;

    this.container.innerHTML =
        '<div class="bs-ei-control">' +
        /* Export */
        '<div class="bs-ei-section">' +
        '<h4>Export Settings</h4>' +
        '<p>Download all theme settings as a JSON file.</p>' +
        '<button type="button" class="bs-ei-btn bs-ei-export-btn">Export Settings</button>' +
        '<div class="bs-ei-export-status"></div>' +
        '</div>' +
        '<div class="bs-ei-divider"></div>' +
        /* Import */
        '<div class="bs-ei-section">' +
        '<h4>Import Settings</h4>' +
        '<p>Upload a JSON file to restore settings. This will overwrite current values.</p>' +
        '<input type="file" class="bs-ei-file-input" accept=".json">' +
        '<div class="bs-ei-file-info" style="display:none;"></div>' +
        '<button type="button" class="bs-ei-btn bs-ei-import-btn" disabled>Import Settings</button>' +
        '<div class="bs-ei-import-status"></div>' +
        '</div>' +
        '</div>';

    /* Bind export */
    const exportBtn = this.container.querySelector('.bs-ei-export-btn');
    exportBtn.addEventListener('click', (e) => {
        e.preventDefault();
        self._exportSettings();
    });

    /* Bind file input */
    const fileInput = this.container.querySelector('.bs-ei-file-input');
    const importBtn = this.container.querySelector('.bs-ei-import-btn');

    fileInput.addEventListener('change', () => {
        const file = fileInput.files[0];
        const infoEl = self.container.querySelector('.bs-ei-file-info');

        if (file?.name.includes('.json')) {
            importBtn.disabled = false;
            if (infoEl) {
                infoEl.textContent = file.name;
                infoEl.style.display = 'block';
            }
        } else {
            importBtn.disabled = true;
            if (infoEl) {
                infoEl.style.display = 'none';
            }
        }
    });

    /* Bind import */
    importBtn.addEventListener('click', (e) => {
        e.preventDefault();
        self._importSettings();
    });
};

/* --- Export --- */

CustomizerExportImport.prototype._exportSettings = function () {
    if (this._exporting) {
        return;
    }

    assert(typeof bsExportImportData !== 'undefined', 'bsExportImportData must be localized');

    const self = this;
    const statusEl = this.container.querySelector('.bs-ei-export-status');
    const exportBtn = this.container.querySelector('.bs-ei-export-btn');

    this._exporting = true;
    exportBtn.disabled = true;
    this._showStatus(statusEl, 'Exporting...', 'loading');

    $.ajax({
        url: bsExportImportData.ajaxUrl,
        method: 'POST',
        data: {
            nonce: bsExportImportData.exportNonce,
            action: 'bs_admin_export_settings',
            input: '1',
        },
        success: (result) => {
            if (result.success) {
                const json = JSON.stringify(result.data, null, 2);
                const blob = new Blob([json], { type: 'application/json' });
                const url = URL.createObjectURL(blob);

                const link = document.createElement('a');
                link.href = url;
                link.download = `blazing-sun-settings-${self._getDateStamp()}.json`;
                document.body.appendChild(link);
                link.click();
                document.body.removeChild(link);
                URL.revokeObjectURL(url);

                self._showStatus(statusEl, 'Export complete.', 'success');
            } else {
                self._showStatus(statusEl, 'Export failed.', 'error');
            }
        },
        error: () => {
            self._showStatus(statusEl, 'Network error.', 'error');
        },
        complete: () => {
            self._exporting = false;
            exportBtn.disabled = false;
            setTimeout(() => {
                self._clearStatus(statusEl);
            }, 4000);
        },
    });
};

/* --- Import --- */

CustomizerExportImport.prototype._importSettings = function () {
    if (this._importing) {
        return;
    }

    assert(typeof bsExportImportData !== 'undefined', 'bsExportImportData must be localized');

    const self = this;
    const fileInput = this.container.querySelector('.bs-ei-file-input');
    const importBtn = this.container.querySelector('.bs-ei-import-btn');
    const statusEl = this.container.querySelector('.bs-ei-import-status');

    if (!fileInput?.files[0]) {
        return;
    }

    const file = fileInput.files[0];

    if (file.size > MAX_FILE_SIZE_MB * 1024 * 1024) {
        this._showStatus(statusEl, `File too large (max ${MAX_FILE_SIZE_MB}MB).`, 'error');
        return;
    }

    const reader = new FileReader();

    reader.onload = (e) => {
        const content = e.target.result;
        let parsed;

        try {
            parsed = JSON.parse(content);
        } catch (_err) {
            self._showStatus(statusEl, 'Invalid JSON file.', 'error');
            return;
        }

        if (!parsed.theme || parsed.theme !== 'blazing-sun') {
            self._showStatus(statusEl, 'Not a valid Blazing Sun export file.', 'error');
            return;
        }

        self._importing = true;
        importBtn.disabled = true;
        self._showStatus(statusEl, 'Importing...', 'loading');

        $.ajax({
            url: bsExportImportData.ajaxUrl,
            method: 'POST',
            data: {
                nonce: bsExportImportData.importNonce,
                action: 'bs_admin_import_settings',
                input: content,
            },
            success: (result) => {
                if (result.success) {
                    self._showStatus(statusEl, 'Imported. Reloading...', 'success');
                    setTimeout(() => {
                        window.location.reload();
                    }, 1500);
                } else {
                    const msg = result.data?.message ?? 'Import failed.';
                    self._showStatus(statusEl, msg, 'error');
                }
            },
            error: () => {
                self._showStatus(statusEl, 'Network error.', 'error');
            },
            complete: () => {
                self._importing = false;
                importBtn.disabled = false;
            },
        });
    };

    reader.readAsText(file);
};

/* --- Helpers --- */

CustomizerExportImport.prototype._showStatus = function (el, message, type) {
    if (!el) {
        return;
    }
    el.textContent = message;
    el.className = `bs-ei-status bs-ei-status--${type}`;
    el.style.display = 'block';
};

CustomizerExportImport.prototype._clearStatus = function (el) {
    if (!el) {
        return;
    }
    el.textContent = '';
    el.className = '';
    el.style.display = 'none';
};

CustomizerExportImport.prototype._getDateStamp = function () {
    const d = new Date();
    const pad = (n) => (n < 10 ? '0' : '') + n;
    return `${d.getFullYear()}-${pad(d.getMonth() + 1)}-${pad(d.getDate())}`;
};

/* --- Bootstrap --- */

export function init() {
    wp.customize.control('bs_export_import', function (control) {
        control.deferred.embedded.done(function () {
            const container = control.container.find('.bs-export-import-control')[0];

            if (container) {
                const instance = new CustomizerExportImport('bs_export_import');
                instance.init(container);
            }
        });
    });
}
