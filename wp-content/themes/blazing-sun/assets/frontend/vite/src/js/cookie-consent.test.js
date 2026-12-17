import { describe, it, expect, vi, beforeEach } from 'vitest';

import CookieConsent, { cookieDomains, parseConsent, serializeConsent } from './cookie-consent.ts';

const UUID = '11111111-2222-3333-4444-555555555555';
const SERVER_ID = '99999999-8888-7777-6666-555555555555';
const SIG = 'ab'.repeat(16);
const ISSUED = 1767225600;

/** The consent endpoint: echoes the keys back with a server id and signature. */
function serverAnswer(url, init) {
    const body = JSON.parse(init.body);
    const keys = body.action === 'reject_all' || body.action === 'gpc' ? [] : body.services;
    return Promise.resolve({
        ok: true,
        json: () =>
            Promise.resolve({
                success: true,
                consent_id: SERVER_ID,
                issued_at: ISSUED,
                signature: SIG,
                consent_version: 2,
                keys,
            }),
    });
}

/** Lets the fetch promise chain settle. */
const settle = () => new Promise((resolve) => setTimeout(resolve, 0));
const lastBody = () => JSON.parse(fetch.mock.calls.at(-1)[1].body);

function clearCookies() {
    for (const pair of document.cookie.split(';')) {
        document.cookie = `${pair.split('=')[0].trim()}=;path=/;max-age=0`;
    }
}

function mount() {
    document.body.innerHTML = `
        <button id="opener" data-gdpr-consent-open>Cookies</button>
        <div id="bs-ck" data-bs-ck-version="2" data-bs-ck-days="180" data-bs-ck-rest="http://test.com/consent" data-bs-ck-hash="${'c'.repeat(64)}">
            <button class="bs-ck-fab" data-bs-consent-open hidden></button>
            <section class="bs-ck-bar" hidden>
                <p data-bs-ck-error hidden>Could not save</p>
                <button data-bs-ck-action="reject"></button>
                <button data-bs-ck-action="accept"></button>
            </section>
            <dialog class="bs-ck-dlg">
                <p data-bs-ck-error hidden>Could not save</p>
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
const cookieOf = (keys) => `bs_consent=2~${UUID}~1~${keys}~${SIG};path=/`;
const adsLoaded = () => q('script[type="text/plain"]') === null;

describe('consent cookie format', () => {
    it('round-trips keys, id, the server-issued time and the server signature', () => {
        const value = serializeConsent(2, {
            id: UUID,
            issuedAt: 1700000000,
            keys: ['statistics', 'ga'],
            signature: SIG,
        });
        expect(value).toBe(`2~${UUID}~1700000000~statistics.ga~${SIG}`);
        expect(parseConsent(`a=b; bs_consent=${value}`, 2)).toEqual({
            id: UUID,
            issuedAt: 1700000000,
            keys: ['statistics', 'ga'],
            signature: SIG,
        });
    });

    it('treats another version, a malformed value, an unsigned old cookie or no cookie as no consent', () => {
        expect(parseConsent(`bs_consent=1~${UUID}~1~ga~${SIG}`, 2)).toBeNull();
        expect(parseConsent(`bs_consent=2~${UUID}~1~ga`, 2)).toBeNull();
        expect(parseConsent(`bs_consent=2~${UUID}~1~ga~nothex`, 2)).toBeNull();
        expect(parseConsent('bs_consent=garbage', 2)).toBeNull();
        expect(parseConsent('', 2)).toBeNull();
    });

    it('keeps "rejected all" as a valid, empty consent', () => {
        expect(parseConsent(`bs_consent=2~${UUID}~1~~${SIG}`, 2)).toEqual({
            id: UUID,
            issuedAt: 1,
            keys: [],
            signature: SIG,
        });
    });

    it('lists the host and every parent domain, so cookies set on example.co.uk are found', () => {
        expect(cookieDomains('www.shop.example.co.uk')).toEqual([
            '',
            ';domain=www.shop.example.co.uk',
            ';domain=.shop.example.co.uk',
            ';domain=.example.co.uk',
            ';domain=.co.uk',
        ]);
        expect(cookieDomains('localhost')).toEqual(['', ';domain=localhost']);
    });
});

describe('CookieConsent', () => {
    beforeEach(() => {
        clearCookies();
        vi.stubGlobal('fetch', vi.fn(serverAnswer));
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

    it('accept all runs held-back scripts once the server recorded it and stores the server-issued, signed consent', async () => {
        new CookieConsent();
        q('[data-bs-ck-action="accept"]').click();
        expect(gaLoaded()).toBe(false);
        await settle();

        expect(gaLoaded()).toBe(true);
        expect(adsLoaded()).toBe(true);
        expect(q('.bs-ck-bar').hidden).toBe(true);
        expect(q('.bs-ck-fab').hidden).toBe(false);
        expect(lastBody()).toMatchObject({
            action: 'accept_all',
            consent_version: 2,
            banner_hash: 'c'.repeat(64),
            page: '/',
        });
        expect(lastBody().services).toEqual(['statistics', 'marketing', 'ga', 'hotjar']);
        expect(parseConsent(document.cookie, 2)).toEqual({
            id: SERVER_ID,
            issuedAt: ISSUED,
            keys: ['statistics', 'marketing', 'ga', 'hotjar'],
            signature: SIG,
        });
    });

    it('reject all stores an empty consent and loads nothing', async () => {
        new CookieConsent();
        q('[data-bs-ck-action="reject"]').click();
        await settle();

        expect(lastBody().action).toBe('reject_all');
        expect(parseConsent(document.cookie, 2).keys).toEqual([]);
        expect(gaLoaded()).toBe(false);
        expect(q('.bs-ck-bar').hidden).toBe(true);
    });

    it('grants nothing when the server did not record a grant: the banner stays with an error', async () => {
        fetch.mockImplementation(() => Promise.resolve({ ok: false, json: () => Promise.resolve({}) }));
        const warn = vi.spyOn(console, 'warn').mockImplementation(() => null);
        new CookieConsent();
        q('[data-bs-ck-action="accept"]').click();
        await settle();

        expect(gaLoaded()).toBe(false);
        expect(adsLoaded()).toBe(false);
        expect(window.bsConsent.has('statistics')).toBe(false);
        expect(q('.bs-ck-bar').hidden).toBe(false);
        expect(q('.bs-ck-bar [data-bs-ck-error]').hidden).toBe(false);
        expect(parseConsent(document.cookie, 2)).toBeNull();
        expect(warn).toHaveBeenCalled();

        fetch.mockImplementation(serverAnswer);
        q('[data-bs-ck-action="accept"]').click();
        await settle();
        expect(gaLoaded()).toBe(true);
        expect(q('.bs-ck-bar [data-bs-ck-error]').hidden).toBe(true);
        warn.mockRestore();
    });

    it('a refusal still applies to the page when the server is unreachable, without a cookie', async () => {
        fetch.mockImplementation(() => Promise.reject(new Error('offline')));
        const warn = vi.spyOn(console, 'warn').mockImplementation(() => null);
        new CookieConsent();
        q('[data-bs-ck-action="reject"]').click();
        await settle();

        expect(q('.bs-ck-bar').hidden).toBe(true);
        expect(q('.bs-ck-bar [data-bs-ck-error]').hidden).toBe(true);
        expect(gaLoaded()).toBe(false);
        expect(parseConsent(document.cookie, 2)).toBeNull();
        warn.mockRestore();
    });

    it('a grant from an embed button that fails opens the dialog to show the error', async () => {
        fetch.mockImplementation(() => Promise.resolve({ ok: false, json: () => Promise.resolve({}) }));
        const warn = vi.spyOn(console, 'warn').mockImplementation(() => null);
        document.cookie = cookieOf('');
        document.body.insertAdjacentHTML(
            'beforeend',
            '<iframe data-bs-consent="third_party" data-bs-src="https://video.example/embed"></iframe>'
        );
        new CookieConsent();
        q('.bs-ck-embed').click();
        await settle();

        expect(q('iframe').hasAttribute('src')).toBe(false);
        expect(q('.bs-ck-dlg').open).toBe(true);
        expect(q('.bs-ck-dlg [data-bs-ck-error]').hidden).toBe(false);
        warn.mockRestore();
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

    it('a category switch is on only while all its services are on', () => {
        new CookieConsent();
        const category = q('[data-bs-ck-cat="statistics"]');
        const ga = q('[data-bs-ck-svc="ga"]');
        const hotjar = q('[data-bs-ck-svc="hotjar"]');

        category.click();
        expect([ga.checked, hotjar.checked]).toEqual([true, true]);

        ga.click();
        expect(category.checked).toBe(false);
        expect(category.indeterminate).toBe(true);
        ga.click();
        expect(category.checked).toBe(true);
        hotjar.click();
        ga.click();
        expect(category.checked).toBe(false);
        expect(category.indeterminate).toBe(false);
    });

    it('saving one service of a category grants that service, not the whole category', async () => {
        new CookieConsent();
        q('[data-bs-ck-svc="ga"]').click();
        q('[data-bs-ck-action="save"]').click();
        await settle();

        expect(lastBody().services).toEqual(['ga']);
        expect(window.bsConsent.has('ga')).toBe(true);
        expect(window.bsConsent.has('statistics')).toBe(false);
        expect(window.bsConsent.services()).toEqual(['ga']);
        expect(gaLoaded()).toBe(true);
        expect(adsLoaded()).toBe(false);
    });

    it('the event tells listeners which services and whole categories are allowed', async () => {
        const events = [];
        document.addEventListener('bs:consent', (event) => events.push(event.detail));
        new CookieConsent();
        q('[data-bs-ck-svc="ga"]').click();
        q('[data-bs-ck-cat="marketing"]').click();
        q('[data-bs-ck-action="save"]').click();
        await settle();

        expect(events.at(-1)).toEqual({ keys: ['marketing', 'ga'], services: ['ga'], categories: ['marketing'] });
    });

    it('restores an earlier choice without showing the banner', () => {
        document.cookie = cookieOf('statistics.ga');
        new CookieConsent();

        expect(q('.bs-ck-bar').hidden).toBe(true);
        expect(q('[data-bs-ck-svc="ga"]').checked).toBe(true);
        expect(q('[data-bs-ck-svc="hotjar"]').checked).toBe(false);
        expect(gaLoaded()).toBe(true);
    });

    it('withdrawing consent is logged as withdraw, removes the listed cookies and reloads after the new cookie is written', async () => {
        document.cookie = cookieOf('statistics.ga');
        document.cookie = '_ga_ABC=1;path=/';
        // jsdom cannot navigate; reload is the last step of a withdrawal.
        vi.stubGlobal('location', {
            ...window.location,
            reload: vi.fn(),
            protocol: 'http:',
            hostname: 'localhost',
            pathname: '/',
        });
        new CookieConsent();

        q('[data-bs-ck-action="reject"]').click();
        expect(window.location.reload).not.toHaveBeenCalled();
        await settle();

        expect(lastBody().action).toBe('withdraw');
        expect(document.cookie).not.toContain('_ga_ABC');
        expect(parseConsent(document.cookie, 2)).toEqual({ id: SERVER_ID, issuedAt: ISSUED, keys: [], signature: SIG });
        expect(window.location.reload).toHaveBeenCalled();
        vi.unstubAllGlobals();
    });

    it('Escape closes the dialog and gives focus back to the button that opened it', () => {
        new CookieConsent();
        const opener = q('#opener');
        opener.focus();
        opener.click();
        const dialog = q('.bs-ck-dlg');
        expect(dialog.open).toBe(true);

        dialog.dispatchEvent(new KeyboardEvent('keydown', { key: 'Escape', bubbles: true }));

        expect(dialog.open).toBe(false);
        expect(document.activeElement).toBe(opener);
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

    it('the Global Privacy Control signal counts as a refusal under an opt-out law and is logged as gpc', async () => {
        q('#bs-ck').dataset.bsCkMode = 'optout';
        q('#bs-ck').dataset.bsCkGpc = '1';
        Object.defineProperty(navigator, 'globalPrivacyControl', { value: true, configurable: true });
        new CookieConsent();
        delete navigator.globalPrivacyControl;
        await settle();

        expect(gaLoaded()).toBe(false);
        expect(adsLoaded()).toBe(false);
        expect(lastBody().action).toBe('gpc');
        expect(parseConsent(document.cookie, 2).keys).toEqual([]);
    });

    it('held-back tracking pixels and style sheets get their address back once allowed', async () => {
        document.body.insertAdjacentHTML(
            'beforeend',
            '<img data-bs-consent="marketing" data-bs-src="https://px.example/p.gif" data-bs-srcset="https://px.example/p2.gif 2x" alt="">' +
                '<link rel="stylesheet" data-bs-consent="ga" data-bs-src="https://fonts.example/f.css">'
        );
        new CookieConsent();
        expect(q('img').hasAttribute('src')).toBe(false);
        expect(q('.bs-ck-embed')).toBeNull();

        q('[data-bs-ck-action="accept"]').click();
        await settle();

        expect(q('img').getAttribute('src')).toBe('https://px.example/p.gif');
        expect(q('img').getAttribute('srcset')).toBe('https://px.example/p2.gif 2x');
        expect(q('link[rel="stylesheet"]').getAttribute('href')).toBe('https://fonts.example/f.css');
    });

    it('a held-back embed shows a button that allows it, then loads', async () => {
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
        await settle();

        expect(frame.getAttribute('src')).toBe('https://video.example/embed');
        expect(frame.hidden).toBe(false);
        expect(q('.bs-ck-embed')).toBeNull();
        expect(lastBody().services).toEqual(['third_party']);
    });

    it('held-back players, embeds, objects and sources get their addresses back, and the player reloads', async () => {
        const load = vi.spyOn(HTMLMediaElement.prototype, 'load').mockImplementation(() => null);
        document.body.insertAdjacentHTML(
            'beforeend',
            '<video id="v1" data-bs-consent="marketing" data-bs-src="https://videos.example/v.mp4"></video>' +
                '<video id="v2"><source data-bs-consent="marketing" data-bs-src="https://videos.example/v.webm" type="video/webm"></video>' +
                '<audio data-bs-consent="marketing" data-bs-src="https://audio.example/a.mp3"></audio>' +
                '<embed data-bs-consent="marketing" data-bs-src="https://flash.example/e.swf">' +
                '<object data-bs-consent="marketing" data-bs-data="https://docs.example/d.pdf"></object>' +
                '<img id="srcset-only" data-bs-consent="marketing" data-bs-srcset="https://img.example/a.png 2x" alt="">'
        );
        new CookieConsent();
        expect(q('#v1').hasAttribute('src')).toBe(false);

        q('[data-bs-ck-action="accept"]').click();
        await settle();

        expect(q('#v1').getAttribute('src')).toBe('https://videos.example/v.mp4');
        expect(q('#v2 source').getAttribute('src')).toBe('https://videos.example/v.webm');
        expect(q('audio').getAttribute('src')).toBe('https://audio.example/a.mp3');
        expect(q('embed').getAttribute('src')).toBe('https://flash.example/e.swf');
        expect(q('object').getAttribute('data')).toBe('https://docs.example/d.pdf');
        expect(q('#srcset-only').getAttribute('srcset')).toBe('https://img.example/a.png 2x');
        expect(q('#srcset-only').hasAttribute('data-bs-srcset')).toBe(false);
        expect(load).toHaveBeenCalledTimes(1);
        load.mockRestore();
    });

    it('a held-back module script gets its type back', async () => {
        document.body.insertAdjacentHTML(
            'beforeend',
            '<script type="text/plain" data-bs-consent="marketing" data-bs-type="module" src="https://ads.example/a.js" id="held"></script>'
        );
        new CookieConsent();
        q('[data-bs-ck-action="accept"]').click();
        await settle();

        expect(q('#held').type).toBe('module');
        expect(q('#held').hasAttribute('data-bs-consent')).toBe(false);
    });
});
