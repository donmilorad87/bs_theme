import { describe, it, expect, vi, beforeEach } from 'vitest';

// Mock fetch globally before importing AuthPage
vi.stubGlobal(
    'fetch',
    vi.fn(() =>
        Promise.resolve({
            json: () => Promise.resolve({}),
            status: 200,
        })
    )
);

import AuthPage from './auth-page.ts';

describe('AuthPage', () => {
    beforeEach(() => {
        document.body.innerHTML = `
            <div class="bs-ac"
                 data-rest-url="http://test.com/wp-json/ct/v1/"
                 data-nonce="test-nonce"
                 data-cache-version="1"
                 data-home-url="/">
                <div class="bs-ac-tabs" style="display:block">
                    <button data-blazing-sun-auth-tab="login" class="bs-ac-tab-a" aria-selected="true">Login</button>
                    <button data-blazing-sun-auth-tab="register" aria-selected="false">Register</button>
                </div>
                <div data-blazing-sun-auth-back-bar style="display:none">
                    <button data-blazing-sun-auth-action="back-to-login">Back</button>
                </div>
                <div data-bs-af="login" class="bs-ac-pan-a">
                    <div class="bs-af">
                        <div class="bs-af-msgs"></div>
                        <input class="bs-af-i" name="username_or_email" value="" />
                        <input class="bs-af-i" name="password" value="" type="password" />
                        <button class="bs-af-sub" data-blazing-sun-auth-action="login">Login</button>
                    </div>
                </div>
                <div data-bs-af="register">
                    <div class="bs-af">
                        <div class="bs-af-msgs"></div>
                        <input class="bs-af-i" name="username" value="" />
                        <input class="bs-af-i" name="email" value="" />
                        <input class="bs-af-i" name="first_name" value="" />
                        <input class="bs-af-i" name="last_name" value="" />
                        <input class="bs-af-i" name="password" value="" type="password" />
                        <input class="bs-af-i" name="password_confirm" value="" type="password" />
                        <button class="bs-af-sub" data-blazing-sun-auth-action="register">Register</button>
                    </div>
                </div>
                <div data-bs-af="forgot-password">
                    <div class="bs-af">
                        <div class="bs-af-msgs"></div>
                        <input class="bs-af-i" name="email" value="" />
                        <button class="bs-af-sub" data-blazing-sun-auth-action="forgot">Send</button>
                    </div>
                </div>
                <div data-bs-af="activation-code">
                    <div class="bs-af">
                        <div class="bs-af-msgs"></div>
                        <input name="email" type="hidden" value="" />
                        <input class="bs-af-i" name="code" value="" />
                        <button class="bs-af-sub" data-blazing-sun-auth-action="verify-activation">Verify</button>
                    </div>
                </div>
                <div data-bs-af="reset-code">
                    <div class="bs-af">
                        <div class="bs-af-msgs"></div>
                        <input name="email" type="hidden" value="" />
                        <input class="bs-af-i" name="code" value="" />
                        <button class="bs-af-sub" data-blazing-sun-auth-action="verify-reset-code">Verify</button>
                    </div>
                </div>
                <div data-bs-af="reset-password">
                    <div class="bs-af">
                        <div class="bs-af-msgs"></div>
                        <input name="reset_token" type="hidden" value="" />
                        <input class="bs-af-i" name="new_password" value="" type="password" />
                        <input class="bs-af-i" name="new_password_confirm" value="" type="password" />
                        <button class="bs-af-sub" data-blazing-sun-auth-action="reset-password">Reset</button>
                    </div>
                </div>
            </div>
        `;
        window.location.hash = '';
    });

    it('Constructor finds .bs-ac and initializes', () => {
        const authPage = new AuthPage();

        expect(authPage).toBeDefined();
        expect(authPage._card).toBeDefined();
        expect(authPage._card.classList.contains('bs-ac')).toBe(true);
        expect(authPage._restUrl).toBe('http://test.com/wp-json/ct/v1/');
        expect(authPage._nonce).toBe('test-nonce');
        expect(authPage._cacheVersion).toBe('1');
        expect(authPage._homeUrl).toBe('/');
    });

    it('Constructor returns early when no .bs-ac exists', () => {
        document.body.innerHTML = '';

        const authPage = new AuthPage();

        expect(authPage._card).toBeNull();
    });

    it('_showForm("register") sets register panel active, hides login panel', () => {
        const authPage = new AuthPage();
        const loginPanel = document.querySelector('[data-bs-af="login"]');
        const registerPanel = document.querySelector('[data-bs-af="register"]');

        authPage._showForm('register');

        expect(loginPanel.classList.contains('bs-ac-pan-a')).toBe(false);
        expect(registerPanel.classList.contains('bs-ac-pan-a')).toBe(true);
    });

    it('_showForm("register") updates tab aria-selected', () => {
        const authPage = new AuthPage();
        const loginTab = document.querySelector('[data-blazing-sun-auth-tab="login"]');
        const registerTab = document.querySelector('[data-blazing-sun-auth-tab="register"]');

        authPage._showForm('register');

        expect(loginTab.getAttribute('aria-selected')).toBe('false');
        expect(loginTab.classList.contains('bs-ac-tab-a')).toBe(false);
        expect(registerTab.getAttribute('aria-selected')).toBe('true');
        expect(registerTab.classList.contains('bs-ac-tab-a')).toBe(true);
    });

    it('_showForm("forgot-password") hides tabs, shows back bar', () => {
        const authPage = new AuthPage();
        const tabsEl = document.querySelector('.bs-ac-tabs');
        const backBarEl = document.querySelector('[data-blazing-sun-auth-back-bar]');

        authPage._showForm('forgot-password');

        expect(tabsEl.classList.contains('bs-dn')).toBe(true);
        expect(backBarEl.classList.contains('bs-dn')).toBe(false);
    });

    it('_showForm("login") shows tabs, hides back bar', () => {
        const authPage = new AuthPage();
        const tabsEl = document.querySelector('.bs-ac-tabs');
        const backBarEl = document.querySelector('[data-blazing-sun-auth-back-bar]');

        // First switch to a non-tab form
        authPage._showForm('forgot-password');
        // Then switch back to login
        authPage._showForm('login');

        expect(tabsEl.classList.contains('bs-dn')).toBe(false);
        expect(backBarEl.classList.contains('bs-dn')).toBe(true);
    });

    it('Clicking tab button switches form', () => {
        const authPage = new AuthPage();
        const registerTab = document.querySelector('[data-blazing-sun-auth-tab="register"]');
        const loginPanel = document.querySelector('[data-bs-af="login"]');
        const registerPanel = document.querySelector('[data-bs-af="register"]');

        registerTab.click();

        expect(loginPanel.classList.contains('bs-ac-pan-a')).toBe(false);
        expect(registerPanel.classList.contains('bs-ac-pan-a')).toBe(true);
        expect(registerTab.getAttribute('aria-selected')).toBe('true');
        expect(registerTab.classList.contains('bs-ac-tab-a')).toBe(true);
    });

    it('Hash #register auto-switches to register form', () => {
        window.location.hash = '#register';

        const authPage = new AuthPage();
        const loginPanel = document.querySelector('[data-bs-af="login"]');
        const registerPanel = document.querySelector('[data-bs-af="register"]');

        expect(loginPanel.classList.contains('bs-ac-pan-a')).toBe(false);
        expect(registerPanel.classList.contains('bs-ac-pan-a')).toBe(true);
    });
});
