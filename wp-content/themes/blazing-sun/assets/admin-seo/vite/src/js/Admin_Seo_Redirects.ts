/**
 * Admin SEO Redirects sub-tab.
 *
 * Manages redirect rules: add, delete, load, export, import.
 */

import { ajaxMessage, type AjaxPayload, type AjaxResult } from '@shared-types/admin-ajax.ts';

/** Maximum redirects displayed. */
const MAX_REDIRECTS = 500;

interface Redirect {
    readonly from: string;
    readonly to: string;
    readonly type?: number | string;
    readonly hits?: number;
}

interface RedirectsData extends AjaxPayload {
    readonly redirects?: readonly Redirect[];
}

export default class Admin_Seo_Redirects {
    private readonly nonce: string;
    private readonly ajaxUrl: string;

    constructor(nonce: string, ajaxUrl: string) {
        this.nonce = nonce;
        this.ajaxUrl = ajaxUrl;

        this.bindEvents();
        void this.load();
    }

    private bindEvents(): void {
        document.getElementById('bs_seo_redirect_add')?.addEventListener('click', () => {
            void this.handleAdd();
        });

        document.getElementById('bs_seo_redirects_export')?.addEventListener('click', () => {
            void this.exportRedirects();
        });

        document.getElementById('bs_seo_redirects_import')?.addEventListener('click', () => {
            document.getElementById('bs_seo_redirects_import_file')?.click();
        });

        const importFile = document.getElementById('bs_seo_redirects_import_file');
        if (importFile instanceof HTMLInputElement) {
            importFile.addEventListener('change', (event) => {
                void this.importRedirects(event);
            });
        }
    }

    private async load(): Promise<void> {
        const formData = new FormData();
        formData.append('action', 'bs_admin_load_seo_redirects');
        formData.append('nonce', this.nonce);

        const result = await this.ajaxPostForm<RedirectsData>(formData);

        if (result.success && result.data.redirects !== undefined) {
            this.renderTable(result.data.redirects);
        } else {
            this.renderTable([]);
        }
    }

    private renderTable(redirects: readonly Redirect[]): void {
        const tbody = document.querySelector<HTMLTableSectionElement>('#bs_seo_redirects_table tbody');
        if (tbody === null) {
            return;
        }

        tbody.innerHTML = '';

        if (redirects.length === 0) {
            const tr = document.createElement('tr');
            const td = document.createElement('td');
            td.colSpan = 5;
            td.textContent = 'No redirects configured.';
            td.className = 'bs-seo-redirects__empty';
            tr.appendChild(td);
            tbody.appendChild(tr);
            return;
        }

        const len = Math.min(redirects.length, MAX_REDIRECTS);

        for (let i = 0; i < len; i++) {
            const redirect = redirects[i];
            if (redirect === undefined) {
                continue;
            }

            const tr = document.createElement('tr');

            const tdFrom = document.createElement('td');
            tdFrom.textContent = redirect.from;
            tdFrom.className = 'bs-seo-redirects__cell-url';
            tr.appendChild(tdFrom);

            const tdTo = document.createElement('td');
            tdTo.textContent = redirect.to;
            tdTo.className = 'bs-seo-redirects__cell-url';
            tr.appendChild(tdTo);

            const tdType = document.createElement('td');
            const typeBadge = document.createElement('span');
            typeBadge.className = 'bs-seo-redirects__type-badge';
            typeBadge.textContent = String(redirect.type ?? 301);
            tdType.appendChild(typeBadge);
            tr.appendChild(tdType);

            const tdHits = document.createElement('td');
            tdHits.textContent = String(redirect.hits ?? 0);
            tr.appendChild(tdHits);

            const tdActions = document.createElement('td');
            const deleteBtn = document.createElement('button');
            deleteBtn.type = 'button';
            deleteBtn.className = 'button button-small bs-seo-redirects__delete-btn';
            deleteBtn.textContent = 'Delete';
            deleteBtn.addEventListener('click', () => {
                void this.deleteRedirect(redirect.from);
            });
            tdActions.appendChild(deleteBtn);
            tr.appendChild(tdActions);

            tbody.appendChild(tr);
        }
    }

    private async handleAdd(): Promise<void> {
        const fromInput = document.getElementById('bs_seo_redirect_from');
        const toInput = document.getElementById('bs_seo_redirect_to');
        const typeSelect = document.getElementById('bs_seo_redirect_type');

        const from = fromInput instanceof HTMLInputElement ? fromInput.value.trim() : '';
        const to = toInput instanceof HTMLInputElement ? toInput.value.trim() : '';
        const type = typeSelect instanceof HTMLSelectElement ? typeSelect.value : '301';

        if (from === '' || to === '') {
            window.bsToast?.show('Both From and To fields are required.', 'error');
            return;
        }

        await this.addRedirect(from, to, type);

        if (fromInput instanceof HTMLInputElement) {
            fromInput.value = '';
        }
        if (toInput instanceof HTMLInputElement) {
            toInput.value = '';
        }
    }

    private async addRedirect(from: string, to: string, type: string): Promise<void> {
        const formData = new FormData();
        formData.append('action', 'bs_admin_save_seo_redirect');
        formData.append('nonce', this.nonce);
        formData.append('input', JSON.stringify({ action_type: 'add', from, to, type }));

        const result = await this.ajaxPostForm(formData);

        if (result.success) {
            window.bsToast?.show(ajaxMessage(result, 'Redirect added.'), 'success');
            void this.load();
        } else {
            window.bsToast?.show(ajaxMessage(result, 'Failed to add redirect.'), 'error');
        }
    }

    private async deleteRedirect(from: string): Promise<void> {
        const formData = new FormData();
        formData.append('action', 'bs_admin_save_seo_redirect');
        formData.append('nonce', this.nonce);
        formData.append('input', JSON.stringify({ action_type: 'delete', from }));

        const result = await this.ajaxPostForm(formData);

        if (result.success) {
            window.bsToast?.show(ajaxMessage(result, 'Redirect removed.'), 'success');
            void this.load();
        } else {
            window.bsToast?.show(ajaxMessage(result, 'Failed to remove redirect.'), 'error');
        }
    }

    private async exportRedirects(): Promise<void> {
        const formData = new FormData();
        formData.append('action', 'bs_admin_load_seo_redirects');
        formData.append('nonce', this.nonce);

        const result = await this.ajaxPostForm<RedirectsData>(formData);

        if (result.success && result.data.redirects !== undefined) {
            const blob = new Blob([JSON.stringify(result.data.redirects, null, 2)], {
                type: 'application/json',
            });
            const url = URL.createObjectURL(blob);
            const a = document.createElement('a');
            a.href = url;
            a.download = 'seo-redirects-export.json';
            a.click();
            URL.revokeObjectURL(url);
        }
    }

    private async importRedirects(event: Event): Promise<void> {
        const target = event.target;
        if (!(target instanceof HTMLInputElement)) {
            return;
        }
        const file = target.files?.[0];
        if (file === undefined) {
            return;
        }

        const text = await file.text();

        const formData = new FormData();
        formData.append('action', 'bs_admin_save_seo_redirect');
        formData.append('nonce', this.nonce);
        formData.append('input', JSON.stringify({ action_type: 'import', data: text }));

        const result = await this.ajaxPostForm(formData);

        if (result.success) {
            window.bsToast?.show(ajaxMessage(result, 'Redirects imported.'), 'success');
            void this.load();
        } else {
            window.bsToast?.show(ajaxMessage(result, 'Import failed.'), 'error');
        }

        target.value = '';
    }

    private async ajaxPostForm<TData extends AjaxPayload = AjaxPayload>(
        formData: FormData
    ): Promise<AjaxResult<TData>> {
        try {
            const response = await fetch(this.ajaxUrl, {
                method: 'POST',
                body: formData,
            });
            return (await response.json()) as AjaxResult<TData>;
        } catch (err) {
            const message = err instanceof Error ? err.message : 'Network error';
            return { success: false, data: { message } };
        }
    }
}
