/**
 * AuthApi — REST client with nonce-auth (public) and JWT-auth (protected).
 *
 * Standalone copy for the frontend-auth bundle; mirrors the shape in
 * frontend/vite/src/js/auth/auth-api.ts.
 */

import type AuthStore from './auth-store.ts';

export type UnauthorizedHandler = () => void;

export default class AuthApi {
    private readonly restUrl: string;
    private nonce: string;
    private readonly store: AuthStore;
    private onUnauthorized: UnauthorizedHandler | null = null;

    constructor(restUrl: string, nonce: string, store: AuthStore) {
        this.restUrl = restUrl;
        this.nonce = nonce;
        this.store = store;
    }

    public setUnauthorizedHandler(callback: UnauthorizedHandler): void {
        this.onUnauthorized = callback;
    }

    public setNonce(nonce: string): void {
        this.nonce = nonce;
    }

    public post(endpoint: string, body: unknown): Promise<unknown> {
        return this.request('POST', endpoint, body, false);
    }

    public postAuth(endpoint: string, body: unknown): Promise<unknown> {
        return this.request('POST', endpoint, body, true);
    }

    public async getAuth(endpoint: string): Promise<unknown> {
        const headers = this.buildHeaders(true, false);
        const response = await fetch(this.restUrl + endpoint, {
            method: 'GET',
            headers,
            credentials: 'same-origin',
        });
        if (response.status === 401 && this.onUnauthorized !== null) {
            this.onUnauthorized();
        }
        return response.json();
    }

    public async uploadAuth(endpoint: string, formData: FormData): Promise<unknown> {
        const headers = this.buildHeaders(true, false);
        const response = await fetch(this.restUrl + endpoint, {
            method: 'POST',
            headers,
            credentials: 'same-origin',
            body: formData,
        });
        return response.json();
    }

    private async request(method: string, endpoint: string, body: unknown, useJwt: boolean): Promise<unknown> {
        const headers = this.buildHeaders(useJwt, true);
        const response = await fetch(this.restUrl + endpoint, {
            method,
            headers,
            credentials: 'same-origin',
            body: JSON.stringify(body),
        });
        return response.json();
    }

    private buildHeaders(useJwt: boolean, includeContentType: boolean): Record<string, string> {
        const headers: Record<string, string> = {
            'X-WP-Nonce': this.nonce,
        };
        if (includeContentType) {
            headers['Content-Type'] = 'application/json';
        }
        if (useJwt) {
            const token = this.store.getToken();
            if (token !== null && token !== '') {
                headers.Authorization = `Bearer ${token}`;
            }
        }
        return headers;
    }
}
