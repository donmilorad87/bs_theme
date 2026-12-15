/**
 * AuthStore — localStorage manager for the JWT bearer token.
 *
 * Standalone copy for the frontend-auth bundle; mirrors the shape in
 * frontend/vite/src/js/auth/auth-store.ts.
 */

import { STORAGE_TOKEN_KEY } from './auth-config.ts';

export default class AuthStore {
    public readonly _cacheVersion: string;

    constructor(cacheVersion: string) {
        this._cacheVersion = cacheVersion !== '' ? cacheVersion : '0';
    }

    public getCacheVersion(): string {
        return this._cacheVersion;
    }

    public getToken(): string | null {
        return localStorage.getItem(STORAGE_TOKEN_KEY);
    }

    public setToken(token: string): void {
        localStorage.setItem(STORAGE_TOKEN_KEY, token);
    }

    public clearToken(): void {
        localStorage.removeItem(STORAGE_TOKEN_KEY);
    }
}
