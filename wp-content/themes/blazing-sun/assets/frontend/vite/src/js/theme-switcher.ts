/**
 * ThemeSwitcher — dark/light mode toggle.
 *
 * Handles toggle button clicks, cookie persistence,
 * aria-checked state sync, and system preference detection.
 * The bs_theme cookie is a GDPR "preferences" service: it is written only with consent
 * (window.bsConsent, cookie-consent.ts); without it the switch lasts for this page only.
 */

const COOKIE_NAME = 'bs_theme';
const MAX_AGE = 31536000;
const THEME_LIGHT = 'light';
const THEME_DARK = 'dark';
const MAX_BUTTONS = 10;

type Theme = typeof THEME_LIGHT | typeof THEME_DARK;

export default class ThemeSwitcher {
    constructor() {
        this.bindToggleButtons();
        this.listenForSystemPreferenceChange();
        // Consent given → remember the current theme; withdrawn → forget it.
        document.addEventListener('bs:consent', () => {
            this.remember(this.getCurrentTheme());
        });
    }

    private remember(theme: Theme): void {
        const consent = (window as Window & { bsConsent?: { has: (key: string) => boolean } }).bsConsent;
        document.cookie =
            consent?.has('bs_theme') === true
                ? `${COOKIE_NAME}=${theme};path=/;max-age=${String(MAX_AGE)};SameSite=Lax`
                : `${COOKIE_NAME}=;path=/;max-age=0;SameSite=Lax`;
    }

    private getCurrentTheme(): Theme {
        const attr = document.documentElement.getAttribute('data-theme');
        if (attr === THEME_DARK || attr === THEME_LIGHT) {
            return attr;
        }
        return THEME_LIGHT;
    }

    private syncToggleAria(): void {
        const buttons = document.querySelectorAll<HTMLElement>('.bs-tt');
        const isDark = this.getCurrentTheme() === THEME_DARK;
        const len = Math.min(buttons.length, MAX_BUTTONS);

        for (let i = 0; i < len; i++) {
            const btn = buttons[i];
            if (btn !== undefined) {
                btn.setAttribute('aria-checked', isDark ? 'true' : 'false');
            }
        }
    }

    private setTheme(theme: Theme): void {
        document.documentElement.setAttribute('data-theme', theme);
        this.remember(theme);
        this.syncToggleAria();
    }

    private handleToggleClick(): void {
        const current = this.getCurrentTheme();
        const next: Theme = current === THEME_DARK ? THEME_LIGHT : THEME_DARK;
        this.setTheme(next);
    }

    private bindToggleButtons(): void {
        document.addEventListener('click', (e) => {
            if (!(e.target instanceof HTMLElement)) {
                return;
            }
            const btn = e.target.closest('.bs-tt');
            if (btn === null) {
                return;
            }
            this.handleToggleClick();
        });

        this.syncToggleAria();
    }

    private listenForSystemPreferenceChange(): void {
        const mq = window.matchMedia('(prefers-color-scheme: dark)');

        mq.addEventListener('change', (e) => {
            const cookieMatch = /(?:^|;\s*)bs_theme=(light|dark)/.exec(document.cookie);
            if (cookieMatch !== null) {
                return;
            }
            this.setTheme(e.matches ? THEME_DARK : THEME_LIGHT);
        });
    }
}
