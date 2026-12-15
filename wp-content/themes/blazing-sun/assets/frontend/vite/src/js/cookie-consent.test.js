import { describe, it, expect, vi, beforeEach } from 'vitest';

import CookieConsent, { parseConsent, serializeConsent } from './cookie-consent.ts';

const UUID = '11111111-2222-3333-4444-555555555555';

function clearCookies() {
    for (const pair of document.cookie.split(';')) {
        document.cookie = `${pair.split('=')[0].trim()}=;path=/;max-age=0`;
    }
}

function mount() {
    document.body.innerHTML = `
        <div id="bs-ck" data-bs-ck-version="2" data-bs-ck-days="180" data-bs-ck-rest="http://test.com/consent">
            <button class="bs-ck-fab" data-bs-consent-open hidden></button>
            <section class="bs-ck-bar" hidden>
                <button data-bs-ck-action="reject"></button>
                <button data-bs-ck-action="accept"></button>
            </section>
            <dialog class="bs-ck-dlg">
                <div data-bs-ck-main>
                    <input type="checkbox" data-bs-ck-cat="necessary" checked disabled>
                    <input type="checkbox" data-bs-ck-cat="statistics">
                    <button data-bs-ck-open="statistics"></button>
                    <input type="checkbox" data-bs-ck-cat="marketing">
                    <button data-bs-ck-action="save"></button>
                </div>
                <section data-bs-ck-sub="statistics" hidden>
                    <h3 class="bs-ck-ttl" tabindex="-1"></h3>
                    <input type="checkbox" data-bs-ck-svc="ga" data-bs-ck-parent="statistics" data-bs-ck-cookies="_ga*">
                    <input type="checkbox" data-bs-ck-svc="hotjar" data-bs-ck-parent="statistics" data-bs-ck-cookies="">
                    <button data-bs-ck-action="back"></button>
                </section>
            </dialog>
            <template data-bs-consent="ga"><script>window.gaLoaded = true;</script></template>
        </div>
        <script type="text/plain" data-bs-consent="marketing">window.adsLoaded = true;</script>
    `;
}

const q = (selector) => document.querySelector(selector);
// jsdom does not execute scripts, so "loaded" means: turned from an inert node into a live <script>.
const gaLoaded = () => q('template[data-bs-consent="ga"]') === null && q('#bs-ck ~ script:not([type])') !== null;
const adsLoaded = () => q('script[type="text/plain"]') === null;

describe('consent cookie format', () => {
    it('round-trips keys and id', () => {
        const value = serializeConsent(2, { id: UUID, keys: ['statistics', 'ga'] }, 1700000000000);
        expect(value).toBe(`2~${UUID}~1700000000~statistics.ga`);
        expect(parseConsent(`a=b; bs_consent=${value}`, 2)).toEqual({ id: UUID, keys: ['statistics', 'ga'] });
    });

    it('treats another version, a malformed value or no cookie as no consent', () => {
        expect(parseConsent(`bs_consent=1~${UUID}~1~ga`, 2)).toBeNull();
        expect(parseConsent('bs_consent=garbage', 2)).toBeNull();
        expect(parseConsent('', 2)).toBeNull();
    });

    it('keeps "rejected all" as a valid, empty consent', () => {
        expect(parseConsent(`bs_consent=2~${UUID}~1~`, 2)).toEqual({ id: UUID, keys: [] });
    });
});

describe('CookieConsent', () => {
    beforeEach(() => {
        clearCookies();
        vi.stubGlobal(
            'fetch',
            vi.fn(() => Promise.resolve({ ok: true }))
        );
        HTMLDialogElement.prototype.showModal ??= function showModal() {
            this.open = true;
        };
        HTMLDialogElement.prototype.close ??= function close() {
            this.open = false;
        };
        mount();
    });

    it('shows the banner and loads nothing optional before a choice is made', () => {
        new CookieConsent();
        expect(q('.bs-ck-bar').hidden).toBe(false);
        expect(q('.bs-ck-fab').hidden).toBe(true);
        expect(q('[data-bs-ck-cat="statistics"]').checked).toBe(false);
        expect(gaLoaded()).toBe(false);
        expect(adsLoaded()).toBe(false);
        expect(window.bsConsent.has('statistics')).toBe(false);
    });

    it('accept all stores every optional key, runs held-back scripts and logs the consent', () => {
        new CookieConsent();
        q('[data-bs-ck-action="accept"]').click();

        expect(parseConsent(document.cookie, 2).keys).toEqual(['statistics', 'marketing', 'ga', 'hotjar']);
        expect(gaLoaded()).toBe(true);
        expect(adsLoaded()).toBe(true);
        expect(q('.bs-ck-bar').hidden).toBe(true);
        expect(q('.bs-ck-fab').hidden).toBe(false);
        expect(JSON.parse(fetch.mock.calls[0][1].body).keys).toContain('ga');
    });

    it('reject all stores an empty consent and loads nothing', () => {
        new CookieConsent();
        q('[data-bs-ck-action="reject"]').click();

        expect(parseConsent(document.cookie, 2).keys).toEqual([]);
        expect(gaLoaded()).toBe(false);
        expect(q('.bs-ck-bar').hidden).toBe(true);
    });

    it('the question mark opens the sub-options and Back returns', () => {
        new CookieConsent();
        q('[data-bs-ck-open="statistics"]').click();
        expect(q('[data-bs-ck-sub="statistics"]').hidden).toBe(false);
        expect(q('[data-bs-ck-main]').hidden).toBe(true);

        q('[data-bs-ck-action="back"]').click();
        expect(q('[data-bs-ck-sub="statistics"]').hidden).toBe(true);
        expect(q('[data-bs-ck-main]').hidden).toBe(false);
    });

    it('a category switch drives its services and the last service switches the category off', () => {
        new CookieConsent();
        const category = q('[data-bs-ck-cat="statistics"]');
        const ga = q('[data-bs-ck-svc="ga"]');
        const hotjar = q('[data-bs-ck-svc="hotjar"]');

        category.click();
        expect([ga.checked, hotjar.checked]).toEqual([true, true]);

        ga.click();
        expect(category.checked).toBe(true);
        hotjar.click();
        expect(category.checked).toBe(false);
    });

    it('saves a single service and only runs that one', () => {
        new CookieConsent();
        q('[data-bs-ck-svc="ga"]').click();
        q('[data-bs-ck-action="save"]').click();

        expect(parseConsent(document.cookie, 2).keys).toEqual(['statistics', 'ga']);
        expect(gaLoaded()).toBe(true);
        expect(adsLoaded()).toBe(false);
    });

    it('restores an earlier choice without showing the banner', () => {
        document.cookie = `bs_consent=2~${UUID}~1~statistics.ga;path=/`;
        new CookieConsent();

        expect(q('.bs-ck-bar').hidden).toBe(true);
        expect(q('[data-bs-ck-svc="ga"]').checked).toBe(true);
        expect(q('[data-bs-ck-svc="hotjar"]').checked).toBe(false);
        expect(gaLoaded()).toBe(true);
    });

    it('withdrawing consent removes the listed cookies and keeps the consent id', () => {
        document.cookie = `bs_consent=2~${UUID}~1~statistics.ga;path=/`;
        document.cookie = '_ga_ABC=1;path=/';
        // jsdom cannot navigate; reload is the last step of a withdrawal.
        vi.stubGlobal('location', { ...window.location, reload: vi.fn(), protocol: 'http:', hostname: 'localhost' });
        new CookieConsent();

        q('[data-bs-ck-action="reject"]').click();

        expect(document.cookie).not.toContain('_ga_ABC');
        expect(parseConsent(document.cookie, 2)).toEqual({ id: UUID, keys: [] });
        expect(window.location.reload).toHaveBeenCalled();
        vi.unstubAllGlobals();
    });
    it('under an opt-out law everything runs until the visitor refuses', () => {
        q('#bs-ck').dataset.bsCkMode = 'optout';
        q('#bs-ck').dataset.bsCkGpc = '1';
        const events = [];
        document.addEventListener('bs:consent', (event) => events.push(event.detail.keys), { once: true });
        new CookieConsent();

        expect(gaLoaded()).toBe(true);
        expect(adsLoaded()).toBe(true);
        expect(events[0]).toEqual(['statistics', 'marketing', 'ga', 'hotjar']);
        expect(q('.bs-ck-bar').hidden).toBe(false);
    });

    it('the Global Privacy Control signal counts as a refusal under an opt-out law', () => {
        q('#bs-ck').dataset.bsCkMode = 'optout';
        q('#bs-ck').dataset.bsCkGpc = '1';
        Object.defineProperty(navigator, 'globalPrivacyControl', { value: true, configurable: true });
        new CookieConsent();
        delete navigator.globalPrivacyControl;

        expect(gaLoaded()).toBe(false);
        expect(adsLoaded()).toBe(false);
    });

    it('a held-back embed shows a button that allows it, then loads', () => {
        q('#bs-ck').dataset.bsCkEmbed = 'Load this content';
        document.body.insertAdjacentHTML(
            'beforeend',
            '<iframe data-bs-consent="third_party" data-bs-src="https://video.example/embed"></iframe>'
        );
        const frame = q('iframe');
        new CookieConsent();

        expect(frame.hidden).toBe(true);
        expect(frame.hasAttribute('src')).toBe(false);
        expect(q('.bs-ck-embed').textContent).toBe('Load this content');

        q('.bs-ck-embed').click();

        expect(frame.getAttribute('src')).toBe('https://video.example/embed');
        expect(frame.hidden).toBe(false);
        expect(q('.bs-ck-embed')).toBeNull();
        expect(parseConsent(document.cookie, 2).keys).toEqual(['third_party']);
    });

    it('a held-back module script gets its type back', () => {
        document.body.insertAdjacentHTML(
            'beforeend',
            '<script type="text/plain" data-bs-consent="marketing" data-bs-type="module" src="https://ads.example/a.js" id="held"></script>'
        );
        new CookieConsent();
        q('[data-bs-ck-action="accept"]').click();

        expect(q('#held').type).toBe('module');
        expect(q('#held').hasAttribute('data-bs-consent')).toBe(false);
    });
});
