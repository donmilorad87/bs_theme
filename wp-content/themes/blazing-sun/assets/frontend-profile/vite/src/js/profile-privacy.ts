/**
 * ProfilePrivacy — the profile page's Privacy tab (GDPR mode): shows the
 * data stored about the user, edits the profile details, downloads the
 * data as a ZIP (JSON + HTML), lists consents, accepted policies and the
 * user's requests, sends new requests, and deletes the account after a
 * password check.
 *
 * Self-contained next to ProfilePage: it only reacts to its own tab.
 * Every value from the server is written with textContent, never as HTML.
 */

import AuthApi from './auth/auth-api.ts';
import AuthStore from './auth/auth-store.ts';

interface DataField {
    name: string;
    value: string;
}

interface DataGroup {
    label: string;
    items: DataField[][];
}

interface ApiResponse<T> {
    success?: boolean;
    message?: string;
    data?: T;
}

interface Overview {
    consents: { date: string; consent_id: string; action: string; allowed: string; version: number }[];
    acceptances: { document: string; version: number; date: string }[];
    requests: { reference: string; type: string; status: string; created: string; due: string; response: string }[];
}

const MAX_GROUPS = 100;
const MAX_ITEMS = 500;
const MAX_ROWS = 100;
const MAX_FIELDS = 10;

/** Base64 (from the export endpoint) to bytes. */
export function base64ToBytes(base64: string): Uint8Array {
    const binary = atob(base64);
    const bytes = new Uint8Array(binary.length);
    for (let i = 0; i < binary.length; i++) {
        bytes[i] = binary.charCodeAt(i);
    }
    return bytes;
}

/** A table of plain-text cells; `labels` turns stored codes (status, action) into words. */
export function renderTable(
    target: HTMLElement,
    rows: string[][],
    labelColumn: number,
    labels: Record<string, string>
): void {
    if (rows.length === 0) {
        const empty = document.createElement('p');
        empty.className = 'bs-fs14';
        empty.textContent = target.dataset.bsEmpty ?? '';
        target.replaceChildren(empty);
        return;
    }
    const columns = JSON.parse(target.dataset.bsCols ?? '[]') as string[];
    const table = document.createElement('table');
    table.className = 'bs-pv-t bs-fs14';
    const head = table.createTHead().insertRow();
    for (const column of columns) {
        const cell = document.createElement('th');
        cell.scope = 'col';
        cell.textContent = column;
        head.appendChild(cell);
    }
    const body = table.createTBody();
    for (const row of rows.slice(0, MAX_ROWS)) {
        const line = body.insertRow();
        row.forEach((value, index) => {
            const cell = line.insertCell();
            cell.dataset.label = columns[index] ?? '';
            cell.textContent = index === labelColumn ? (labels[value] ?? value) : value;
        });
    }
    target.replaceChildren(table);
}

export default class ProfilePrivacy {
    private readonly card: HTMLElement | null;
    private readonly panel: HTMLElement | null = null;
    private readonly api: AuthApi | null = null;
    private readonly store: AuthStore | null = null;
    private loaded = false;

    constructor() {
        this.card = document.querySelector<HTMLElement>('.bs-pr-c');
        this.panel = this.card?.querySelector<HTMLElement>('[data-bs-profile-panel="privacy"]') ?? null;
        if (this.card === null || this.panel === null) {
            return;
        }
        this.store = new AuthStore(this.card.dataset.cacheVersion ?? '0');
        this.api = new AuthApi(this.card.dataset.restUrl ?? '', this.card.dataset.nonce ?? '', this.store);

        this.card.querySelector('[data-bs-profile-tab="privacy"]')?.addEventListener('click', () => {
            if (!this.loaded) {
                this.loaded = true;
                void this.loadData();
                void this.loadOverview();
            }
        });
        this.panel.querySelector('[data-bs-privacy-download]')?.addEventListener('click', () => {
            void this.download();
        });
        this.panel.querySelector('[data-bs-privacy-delete]')?.addEventListener('click', () => {
            void this.deleteAccount();
        });
        this.panel.querySelector('[data-bs-privacy-details]')?.addEventListener('submit', (event) => {
            event.preventDefault();
            void this.saveDetails(event.currentTarget as HTMLFormElement);
        });
        this.panel.querySelector('[data-bs-privacy-request]')?.addEventListener('submit', (event) => {
            event.preventDefault();
            void this.sendRequest(event.currentTarget as HTMLFormElement);
        });
        this.panel.addEventListener('input', () => {
            this.syncDeleteButton();
        });
    }

    private async loadData(): Promise<void> {
        const target = this.panel?.querySelector<HTMLElement>('[data-bs-privacy-data]');
        if (!target || this.api === null) {
            return;
        }
        try {
            const response = (await this.api.getAuth('profile/data')) as ApiResponse<{ groups: DataGroup[] }>;
            if (response.success !== true || response.data === undefined) {
                throw new Error(response.message ?? 'profile/data failed');
            }
            target.replaceChildren(
                ...response.data.groups.slice(0, MAX_GROUPS).map((group) => ProfilePrivacy.renderGroup(group))
            );
        } catch (error) {
            console.error('Could not load personal data.', error);
            target.textContent = this.failText();
        }
    }

    /** Consents, accepted policies and requests. */
    private async loadOverview(): Promise<void> {
        if (this.api === null) {
            return;
        }
        try {
            const response = (await this.api.getAuth('profile/privacy')) as ApiResponse<Overview>;
            if (response.success !== true || response.data === undefined) {
                throw new Error(response.message ?? 'profile/privacy failed');
            }
            const data = response.data;
            this.table(
                '[data-bs-privacy-consents]',
                data.consents.map((row) => [row.date, row.action, row.allowed, row.consent_id]),
                1
            );
            this.table(
                '[data-bs-privacy-acceptances]',
                data.acceptances.map((row) => [row.document, String(row.version), row.date]),
                -1
            );
            this.table(
                '[data-bs-privacy-requests]',
                data.requests.map((row) => [row.reference, row.type, row.status, row.created, row.due, row.response]),
                2
            );
        } catch (error) {
            console.error('Could not load the privacy overview.', error);
            const target = this.panel?.querySelector<HTMLElement>('[data-bs-privacy-requests]');
            if (target) {
                target.textContent = this.failText();
            }
        }
    }

    private table(selector: string, rows: string[][], labelColumn: number): void {
        const target = this.panel?.querySelector<HTMLElement>(selector);
        if (target) {
            renderTable(
                target,
                rows,
                labelColumn,
                JSON.parse(target.dataset.bsLabels ?? '{}') as Record<string, string>
            );
        }
    }

    /** Built with textContent only: values are user data and are never parsed as HTML. */
    private static renderGroup(group: DataGroup): HTMLElement {
        const section = document.createElement('details');
        section.className = 'bs-pv-g';
        const summary = document.createElement('summary');
        summary.textContent = `${group.label} (${String(group.items.length)})`;
        section.appendChild(summary);

        for (const item of group.items.slice(0, MAX_ITEMS)) {
            const list = document.createElement('dl');
            list.className = 'bs-pv-i bs-fs14';
            for (const field of item) {
                const name = document.createElement('dt');
                name.textContent = field.name;
                const value = document.createElement('dd');
                value.textContent = field.value;
                list.append(name, value);
            }
            section.appendChild(list);
        }
        return section;
    }

    private async download(): Promise<void> {
        const button = this.panel?.querySelector<HTMLButtonElement>('[data-bs-privacy-download]');
        if (!button || this.api === null) {
            return;
        }
        button.disabled = true;
        try {
            const response = (await this.api.getAuth('profile/export')) as ApiResponse<{
                filename: string;
                zip: string;
            }>;
            if (response.success !== true || response.data === undefined) {
                throw new Error(response.message ?? 'profile/export failed');
            }
            const url = URL.createObjectURL(
                new Blob([base64ToBytes(response.data.zip) as BlobPart], { type: 'application/zip' })
            );
            const link = document.createElement('a');
            link.href = url;
            link.download = response.data.filename;
            link.click();
            URL.revokeObjectURL(url);
        } catch (error) {
            console.error('Could not export personal data.', error);
            this.showMessage('[data-bs-privacy-msg]', this.failText(), false);
        } finally {
            button.disabled = false;
        }
    }

    private async saveDetails(form: HTMLFormElement): Promise<void> {
        if (this.api === null) {
            return;
        }
        const body: Record<string, string | boolean> = {};
        for (const field of Array.from(form.elements).slice(0, MAX_FIELDS)) {
            if (field instanceof HTMLInputElement && field.type === 'checkbox') {
                body[field.name] = field.checked;
            } else if (field instanceof HTMLInputElement || field instanceof HTMLTextAreaElement) {
                body[field.name] = field.value.trim();
            }
        }
        await this.submit(form, 'profile/details', body, '[data-bs-privacy-details-msg]');
    }

    private async sendRequest(form: HTMLFormElement): Promise<void> {
        const type = form.querySelector<HTMLSelectElement>('[name="type"]')?.value ?? '';
        const details = form.querySelector<HTMLTextAreaElement>('[name="details"]');
        if (details === null || details.value.trim() === '') {
            details?.focus();
            return;
        }
        if (
            await this.submit(
                form,
                'profile/requests',
                { type, details: details.value.trim() },
                '[data-bs-privacy-request-msg]'
            )
        ) {
            details.value = '';
            void this.loadOverview();
        }
    }

    /** Posts a form, shows the server's message; true on success. */
    private async submit(form: HTMLFormElement, endpoint: string, body: object, messages: string): Promise<boolean> {
        const button = form.querySelector<HTMLButtonElement>('button[type="submit"]');
        if (this.api === null) {
            return false;
        }
        if (button) {
            button.disabled = true;
        }
        try {
            const response = (await this.api.postAuth(endpoint, body)) as ApiResponse<unknown>;
            this.showMessage(messages, response.message ?? this.failText(), response.success === true);
            return response.success === true;
        } catch (error) {
            console.error(`${endpoint} failed.`, error);
            this.showMessage(messages, this.failText(), false);
            return false;
        } finally {
            if (button) {
                button.disabled = false;
            }
        }
    }

    private syncDeleteButton(): void {
        const button = this.panel?.querySelector<HTMLButtonElement>('[data-bs-privacy-delete]');
        const password = this.panel?.querySelector<HTMLInputElement>('#bs-privacy-pass');
        const confirmed = this.panel?.querySelector<HTMLInputElement>('[data-bs-privacy-confirm]');
        if (button) {
            button.disabled = !(confirmed?.checked === true && (password?.value ?? '') !== '');
        }
    }

    private async deleteAccount(): Promise<void> {
        const button = this.panel?.querySelector<HTMLButtonElement>('[data-bs-privacy-delete]');
        const password = this.panel?.querySelector<HTMLInputElement>('#bs-privacy-pass');
        const confirmed = this.panel?.querySelector<HTMLInputElement>('[data-bs-privacy-confirm]');
        if (!button || !password || confirmed?.checked !== true || this.api === null) {
            return;
        }
        button.disabled = true;
        try {
            const response = (await this.api.postAuth('profile/delete', {
                password: password.value,
                confirm: true,
            })) as ApiResponse<unknown>;
            if (response.success !== true) {
                this.showMessage('[data-bs-privacy-msg]', response.message ?? this.failText(), false);
                button.disabled = false;
                return;
            }
            this.store?.clearToken();
            window.location.href = '/';
        } catch (error) {
            console.error('Account deletion failed.', error);
            this.showMessage('[data-bs-privacy-msg]', this.failText(), false);
            button.disabled = false;
        }
    }

    private failText(): string {
        return (
            this.panel?.querySelector<HTMLElement>('[data-bs-privacy-delete]')?.dataset.bsFail ??
            'Something went wrong.'
        );
    }

    private showMessage(selector: string, text: string, ok: boolean): void {
        const target = this.panel?.querySelector<HTMLElement>(selector);
        if (!target) {
            return;
        }
        const message = document.createElement('div');
        message.className = `bs-af-msg bs-fs14 ${ok ? 'bs-af-msg-s' : 'bs-af-msg-e'}`;
        message.textContent = text;
        target.replaceChildren(message);
    }
}
