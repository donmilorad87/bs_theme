import { describe, it, expect, beforeAll, beforeEach } from 'vitest';

import ThemeSwitcher from './theme-switcher.ts';

// jsdom has no matchMedia.
window.matchMedia = () => ({
    matches: false,
    addEventListener: () => {
        // colour-scheme changes are not part of these tests
    },
});

function clearCookie() {
    document.cookie = 'bs_theme=;path=/;max-age=0';
}

function mount(allowed) {
    clearCookie();
    document.documentElement.setAttribute('data-theme', 'light');
    document.body.innerHTML = '<button class="bs-tt" id="tt"></button>';
    window.bsConsent = { has: (key) => allowed() && key === 'bs_theme', services: () => [] };
}

describe('ThemeSwitcher and GDPR consent', () => {
    let allowed = false;
    beforeAll(() => {
        mount(() => allowed);
        new ThemeSwitcher(); // one instance: its click listener sits on document
    });
    beforeEach(() => {
        allowed = false;
        clearCookie();
        document.documentElement.setAttribute('data-theme', 'light');
    });

    it('switches the theme without consent but stores no cookie', () => {
        document.getElementById('tt').click();
        expect(document.documentElement.getAttribute('data-theme')).toBe('dark');
        expect(document.cookie).not.toContain('bs_theme=');
    });

    it('stores the cookie with consent for bs_theme', () => {
        allowed = true;
        document.getElementById('tt').click();
        expect(document.cookie).toContain('bs_theme=dark');
    });

    it('saves the current theme when consent is given later and forgets it when withdrawn', () => {
        document.getElementById('tt').click();
        allowed = true;
        document.dispatchEvent(new CustomEvent('bs:consent'));
        expect(document.cookie).toContain('bs_theme=dark');
        allowed = false;
        document.dispatchEvent(new CustomEvent('bs:consent'));
        expect(document.cookie).not.toContain('bs_theme=');
    });
});
