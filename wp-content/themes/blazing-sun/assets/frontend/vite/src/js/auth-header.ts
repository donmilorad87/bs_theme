/**
 * AuthHeader — handles logout from the header on any page.
 */

import AuthApi from './auth/auth-api.ts';
import AuthStore from './auth/auth-store.ts';

export default class AuthHeader {
    public readonly _authLinks: HTMLElement | null;
    private readonly _store: AuthStore | null = null;
    private readonly _api: AuthApi | null = null;

    constructor() {
        this._authLinks = document.querySelector<HTMLElement>('.bs-al');
        if (this._authLinks === null) {
            return;
        }

        const restUrl = this._authLinks.getAttribute('data-rest-url') ?? '';
        const nonce = this._authLinks.getAttribute('data-nonce') ?? '';
        const cacheVersion = this._authLinks.getAttribute('data-cache-version') ?? '0';

        this._store = new AuthStore(cacheVersion);
        this._api = new AuthApi(restUrl, nonce, this._store);
        this.bindLogout();
    }

    private bindLogout(): void {
        if (this._authLinks === null) {
            return;
        }
        this._authLinks.addEventListener('click', (e) => {
            if (!(e.target instanceof HTMLElement)) {
                return;
            }
            const trigger = e.target.closest('[data-blazing-sun-auth-action="logout"]');
            if (trigger === null) {
                return;
            }

            e.preventDefault();
            this._store?.clearToken();

            this._api
                ?.post('logout', {})
                .then(() => {
                    window.location.reload();
                })
                .catch(() => {
                    window.location.reload();
                });
        });
    }
}
