/**
 * ProfilePrivacy — the profile page's Privacy tab (GDPR mode): shows the
 * data stored about the user, offers it as a JSON download, and deletes
 * the account after a password check.
 *
 * Self-contained next to ProfilePage: it only reacts to its own tab.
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

interface DataResponse {
    success?: boolean;
    message?: string;
    data?: { exported_at: string; groups: DataGroup[] };
}

const MAX_GROUPS = 100;
const MAX_ITEMS = 500;

export default class ProfilePrivacy {
    private readonly card: HTMLElement | null;
    private readonly panel: HTMLElement | null = null;
    private readonly api: AuthApi | null = null;
    private readonly store: AuthStore | null = null;
    private exported: DataResponse['data'] | null = null;

    constructor() {
        this.card = document.querySelector<HTMLElement>('.bs-pr-c');
        this.panel = this.card?.querySelector<HTMLElement>('[data-bs-profile-panel="privacy"]') ?? null;
        if (this.card === null || this.panel === null) {
            return;
        }
        this.store = new AuthStore(this.card.dataset.cacheVersion ?? '0');
        this.api = new AuthApi(this.card.dataset.restUrl ?? '', this.card.dataset.nonce ?? '', this.store);

        this.card.querySelector('[data-bs-profile-tab="privacy"]')?.addEventListener('click', () => {
            void this.load();
        });
        this.panel.querySelector('[data-bs-privacy-download]')?.addEventListener('click', () => {
            this.download();
        });
        this.panel.querySelector('[data-bs-privacy-delete]')?.addEventListener('click', () => {
            void this.deleteAccount();
        });
        this.panel.addEventListener('input', () => {
            this.syncDeleteButton();
        });
    }

    private async load(): Promise<void> {
        const target = this.panel?.querySelector<HTMLElement>('[data-bs-privacy-data]');
        if (!target || this.api === null || this.exported !== null) {
            return;
        }
        try {
            const response = (await this.api.getAuth('profile/data')) as DataResponse;
            if (response.success !== true || response.data === undefined) {
                throw new Error(response.message ?? 'profile/data failed');
            }
            this.exported = response.data;
            target.replaceChildren(
                ...response.data.groups.slice(0, MAX_GROUPS).map((group) => ProfilePrivacy.renderGroup(group))
            );
            const button = this.panel?.querySelector<HTMLButtonElement>('[data-bs-privacy-download]');
            if (button) {
                button.disabled = false;
            }
        } catch (error) {
            console.error('Could not load personal data.', error);
            target.textContent = this.failText();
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

    private download(): void {
        if (this.exported === null) {
            return;
        }
        const url = URL.createObjectURL(
            new Blob([JSON.stringify(this.exported, null, 2)], { type: 'application/json' })
        );
        const link = document.createElement('a');
        link.href = url;
        link.download = 'my-data.json';
        link.click();
        URL.revokeObjectURL(url);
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
        if (!button || !password || this.api === null) {
            return;
        }
        button.disabled = true;
        try {
            const response = (await this.api.postAuth('profile/delete', { password: password.value })) as DataResponse;
            if (response.success !== true) {
                this.showMessage(response.message ?? this.failText());
                button.disabled = false;
                return;
            }
            this.store?.clearToken();
            window.location.href = '/';
        } catch (error) {
            console.error('Account deletion failed.', error);
            this.showMessage(this.failText());
            button.disabled = false;
        }
    }

    private failText(): string {
        return (
            this.panel?.querySelector<HTMLElement>('[data-bs-privacy-delete]')?.dataset.bsFail ??
            'Something went wrong.'
        );
    }

    private showMessage(text: string): void {
        const target = this.panel?.querySelector<HTMLElement>('[data-bs-privacy-msg]');
        if (!target) {
            return;
        }
        const message = document.createElement('div');
        message.className = 'bs-af-msg bs-fs14 bs-af-msg-e';
        message.textContent = text;
        target.replaceChildren(message);
    }
}
