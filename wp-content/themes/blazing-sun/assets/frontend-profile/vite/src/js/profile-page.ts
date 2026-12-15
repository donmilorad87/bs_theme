/**
 * ProfilePage — handles the dedicated profile page (profile.php template).
 */

import AuthApi from './auth/auth-api.ts';
import AuthFormBinder from './auth/auth-form-binder.ts';
import AuthProfile from './auth/auth-profile.ts';
import AuthStore from './auth/auth-store.ts';

type ProfileAction = 'save-profile' | 'change-password' | 'upload-avatar' | 'logout';

export default class ProfilePage {
    private readonly card: HTMLElement | null;
    private readonly authUrl: string = '/login/';
    private readonly store: AuthStore | null = null;
    private readonly api: AuthApi | null = null;
    private readonly binder: AuthFormBinder | null = null;
    private readonly profile: AuthProfile | null = null;
    private profileMessagesLoaded = false;
    private overlay: HTMLElement | null = null;

    constructor() {
        this.card = document.querySelector<HTMLElement>('.bs-pr-c');
        if (this.card === null) {
            return;
        }

        const restUrl = this.card.getAttribute('data-rest-url') ?? '';
        const nonce = this.card.getAttribute('data-nonce') ?? '';
        const cacheVersion = this.card.getAttribute('data-cache-version') ?? '0';
        this.authUrl = this.card.getAttribute('data-auth-url') ?? '/login/';

        this.store = new AuthStore(cacheVersion);
        this.api = new AuthApi(restUrl, nonce, this.store);
        this.binder = new AuthFormBinder();
        this.profile = new AuthProfile(this.api, this.showMessage.bind(this), this.setLoading.bind(this));

        this.api.setUnauthorizedHandler(() => {
            window.location.href = this.authUrl;
        });

        this.bindForm();
        this.bindActions();
        this.bindProfileTabs();
        // A section page of the account hub: screen readers start at its heading, not at the top of the site.
        this.card.querySelector<HTMLElement>('[data-bs-profile-focus]')?.focus();
        // On phones the menu is a scrolling row: bring the current entry into view (no vertical scroll).
        const current = this.card.querySelector<HTMLElement>('.bs-pr-nav-a[aria-current="page"]');
        const row = current?.closest<HTMLElement>('.bs-pr-nav-l') ?? null;
        if (current !== null && row !== null) {
            row.scrollLeft = current.offsetLeft - row.offsetLeft;
        }
    }

    private bindForm(): void {
        this.binder?.bind(this.card);
    }

    private bindActions(): void {
        if (this.card === null) {
            return;
        }
        this.card.addEventListener('click', (e) => {
            if (!(e.target instanceof HTMLElement)) {
                return;
            }
            const trigger = e.target.closest('[data-blazing-sun-auth-action]');
            if (trigger === null) {
                return;
            }
            e.preventDefault();
            const action = trigger.getAttribute('data-blazing-sun-auth-action');
            if (action !== null) {
                this.handleAction(action as ProfileAction);
            }
        });
    }

    private handleAction(action: ProfileAction): void {
        switch (action) {
            case 'save-profile':
                this.submitSaveProfile();
                break;
            case 'change-password':
                this.submitChangePassword();
                break;
            case 'upload-avatar':
                this.handleAvatarUpload();
                break;
            case 'logout':
                void this.submitLogout();
                break;
        }
    }

    private bindProfileTabs(): void {
        if (this.card === null) {
            return;
        }
        const tabs = this.card.querySelectorAll<HTMLElement>('[data-bs-profile-tab]');
        const MAX_TABS = 5;
        const len = Math.min(tabs.length, MAX_TABS);

        for (let i = 0; i < len; i++) {
            const tab = tabs[i];
            if (tab === undefined) {
                continue;
            }
            tab.addEventListener('click', () => {
                this.switchProfileTab(tab.getAttribute('data-bs-profile-tab') ?? '', tabs);
            });
        }
    }

    private switchProfileTab(tabName: string, tabs: NodeListOf<HTMLElement>): void {
        if (tabName === '' || this.card === null) {
            return;
        }

        const MAX_TABS = 5;
        const tabLen = Math.min(tabs.length, MAX_TABS);
        for (let i = 0; i < tabLen; i++) {
            const tab = tabs[i];
            if (tab === undefined) {
                continue;
            }
            const isActive = tab.getAttribute('data-bs-profile-tab') === tabName;
            tab.classList.toggle('bs-af-tab-a', isActive);
            tab.setAttribute('aria-selected', isActive ? 'true' : 'false');
        }

        const panels = this.card.querySelectorAll<HTMLElement>('[data-bs-profile-panel]');
        const MAX_PANELS = 5;
        const panelLen = Math.min(panels.length, MAX_PANELS);

        for (let i = 0; i < panelLen; i++) {
            const panel = panels[i];
            if (panel === undefined) {
                continue;
            }
            const isActive = panel.getAttribute('data-bs-profile-panel') === tabName;
            panel.classList.toggle('bs-af-pan-a', isActive);
            panel.style.display = isActive ? '' : 'none';
        }

        if (tabName === 'messages' && !this.profileMessagesLoaded) {
            this.profileMessagesLoaded = true;
            this.profile?.loadUserMessages(this.card);
        }
    }

    /* Profile actions */

    private submitSaveProfile(): void {
        if (this.profile === null || this.card === null) {
            return;
        }
        this.profile.saveProfile(this.card, (displayName: string) => {
            this.updateDisplayName(displayName);
        });
    }

    private submitChangePassword(): void {
        if (this.profile === null || this.card === null) {
            return;
        }
        this.profile.changePassword(this.card, () => {
            this.store?.clearToken();
            this.blockPage();
            setTimeout(() => {
                window.location.href = this.authUrl;
            }, 1500);
        });
    }

    private handleAvatarUpload(): void {
        if (this.profile === null || this.card === null) {
            return;
        }
        this.profile.handleAvatarUpload(this.card);
    }

    private async submitLogout(): Promise<void> {
        this.store?.clearToken();
        try {
            await this.api?.post('logout', {});
        } catch {
            /* fall through to reload */
        }
        window.location.reload();
    }

    /* UI helpers */

    private updateDisplayName(displayName: string): void {
        const authLinks = document.querySelector<HTMLElement>('.bs-al');
        if (authLinks === null) {
            return;
        }

        const greeting = authLinks.querySelector<HTMLElement>('.bs-al-gr');
        if (greeting !== null) {
            greeting.textContent = displayName;
        }
    }

    private showMessage(container: HTMLElement, type: 'error' | 'success', text: string): void {
        const msgContainer = container.querySelector<HTMLElement>('.bs-af-msgs');
        if (msgContainer === null) {
            return;
        }

        msgContainer.innerHTML = '';

        const msg = document.createElement('div');
        const typeClass = type === 'error' ? 'bs-af-msg-e' : 'bs-af-msg-s';
        msg.className = `bs-af-msg bs-fs14 ${typeClass}`;
        msg.textContent = text;
        msgContainer.appendChild(msg);

        msgContainer.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
    }

    private setLoading(container: HTMLElement, loading: boolean): void {
        const btn = container.querySelector<HTMLButtonElement>('.bs-af-sub');
        if (btn === null) {
            return;
        }

        btn.disabled = loading;

        if (loading) {
            btn.classList.add('bs-af-sub-l');
            this.blockPage();
        } else {
            btn.classList.remove('bs-af-sub-l');
            this.unblockPage();
        }
    }

    private blockPage(): void {
        if (this.overlay !== null) {
            return;
        }
        const overlay = document.createElement('div');
        overlay.style.cssText = 'position:fixed;inset:0;z-index:99999;cursor:not-allowed;';
        document.body.appendChild(overlay);
        this.overlay = overlay;
    }

    private unblockPage(): void {
        if (this.overlay === null) {
            return;
        }
        this.overlay.remove();
        this.overlay = null;
    }
}
