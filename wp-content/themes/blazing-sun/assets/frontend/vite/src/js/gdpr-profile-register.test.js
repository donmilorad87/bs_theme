/**
 * GDPR user zone: the profile Privacy tab (frontend-profile bundle) and the
 * registration acceptances (frontend-auth bundle). Only this bundle runs
 * Vitest, so the other bundles' classes are imported by path.
 */

import { describe, it, expect, vi, beforeEach } from 'vitest';

import AuthPage from '../../../../frontend-auth/vite/src/js/auth-page.ts';
import ProfilePrivacy, { base64ToBytes } from '../../../../frontend-profile/vite/src/js/profile-privacy.ts';

const flush = async () => {
    for (let i = 0; i < 10; i++) {
        await Promise.resolve();
    }
};

function respond(map) {
    fetch.mockImplementation((url) => {
        const key = Object.keys(map).find((part) => url.includes(part));
        return Promise.resolve({ status: 200, json: () => Promise.resolve(key ? map[key] : { success: true }) });
    });
}

const bodyOf = (endpoint) => {
    const call = fetch.mock.calls.find(([url]) => url.includes(endpoint));
    return call ? JSON.parse(call[1].body) : null;
};

describe('profile Privacy tab', () => {
    beforeEach(() => {
        vi.stubGlobal('fetch', vi.fn());
        document.body.innerHTML = `
            <div class="bs-pr-c" data-rest-url="http://t/wp-json/a/" data-nonce="n" data-cache-version="1">
                <button data-bs-profile-tab="privacy"></button>
                <div data-bs-profile-panel="privacy">
                    <div data-bs-privacy-data></div>
                    <form data-bs-privacy-details>
                        <input name="full_name" value=" Ana ">
                        <input name="phone" value="123">
                        <textarea name="address">Street 1</textarea>
                        <textarea name="info"></textarea>
                        <input type="checkbox" name="marketing_opt_in" checked>
                        <div data-bs-privacy-details-msg></div>
                        <button type="submit">Save</button>
                    </form>
                    <button data-bs-privacy-download></button>
                    <div data-bs-privacy-consents data-bs-empty="None" data-bs-cols='["Date","Action","Allowed","Id"]' data-bs-labels='{"accept_all":"Accepted all"}'></div>
                    <div data-bs-privacy-acceptances data-bs-empty="No acceptances" data-bs-cols='["Doc","V","Date"]'></div>
                    <form data-bs-privacy-request>
                        <select name="type"><option value="objection">Objection</option></select>
                        <textarea name="details"></textarea>
                        <div data-bs-privacy-request-msg></div>
                        <button type="submit">Send</button>
                    </form>
                    <div data-bs-privacy-requests data-bs-empty="None" data-bs-cols='["Ref","Type","Status","Sent","Due","Answer"]' data-bs-labels='{"received":"Received"}'></div>
                    <div data-bs-privacy-msg></div>
                    <input type="password" id="bs-privacy-pass">
                    <input type="checkbox" data-bs-privacy-confirm>
                    <button data-bs-privacy-delete data-bs-fail="Failed" disabled></button>
                </div>
            </div>`;
    });

    it('lists consents and requests as plain text with readable labels', async () => {
        respond({
            'profile/privacy': {
                success: true,
                data: {
                    consents: [
                        {
                            date: '2026-12-01',
                            consent_id: 'id-1',
                            action: 'accept_all',
                            allowed: '<img src=x onerror=alert(1)>',
                            version: 2,
                        },
                    ],
                    acceptances: [],
                    requests: [
                        {
                            reference: 'r-1',
                            type: 'Objection',
                            status: 'received',
                            created: '2026-12-01',
                            due: '2026-12-31',
                            response: '',
                        },
                    ],
                },
            },
            'profile/data': { success: true, data: { groups: [] } },
        });
        new ProfilePrivacy();
        document.querySelector('[data-bs-profile-tab="privacy"]').click();
        await flush();

        const consents = document.querySelector('[data-bs-privacy-consents]');
        expect(consents.querySelector('img')).toBeNull();
        expect(consents.textContent).toContain('<img src=x onerror=alert(1)>');
        expect(consents.textContent).toContain('Accepted all');
        expect(document.querySelector('[data-bs-privacy-acceptances]').textContent).toBe('No acceptances');
        const cells = [...document.querySelectorAll('[data-bs-privacy-requests] td')].map((td) => td.textContent);
        expect(cells).toEqual(['r-1', 'Objection', 'Received', '2026-12-01', '2026-12-31', '']);
    });

    it('saves the profile details with the opt-in as a boolean', async () => {
        respond({ 'profile/details': { success: true, message: 'Saved' } });
        new ProfilePrivacy();
        document.querySelector('[data-bs-privacy-details] button').click();
        await flush();

        expect(bodyOf('profile/details')).toEqual({
            full_name: 'Ana',
            phone: '123',
            address: 'Street 1',
            info: '',
            marketing_opt_in: true,
        });
        expect(document.querySelector('[data-bs-privacy-details-msg]').textContent).toBe('Saved');
    });

    it('sends a request and reloads the list; an empty description is not sent', async () => {
        respond({
            'profile/requests': { success: true, message: 'Received' },
            'profile/privacy': { success: true, data: { consents: [], acceptances: [], requests: [] } },
        });
        new ProfilePrivacy();
        const form = document.querySelector('[data-bs-privacy-request]');
        form.querySelector('button').click();
        await flush();
        expect(fetch).not.toHaveBeenCalled();

        form.querySelector('textarea').value = 'Stop profiling';
        form.querySelector('button').click();
        await flush();

        expect(bodyOf('profile/requests')).toEqual({ type: 'objection', details: 'Stop profiling' });
        expect(form.querySelector('textarea').value).toBe('');
        expect(fetch.mock.calls.some(([url]) => url.includes('profile/privacy'))).toBe(true);
    });

    it('downloads the export as a ZIP blob', async () => {
        const zip = btoa('PK\x03\x04data');
        respond({ 'profile/export': { success: true, data: { filename: 'my-data.zip', zip } } });
        const blobs = [];
        vi.stubGlobal('URL', {
            createObjectURL: vi.fn((blob) => (blobs.push(blob), 'blob:x')),
            revokeObjectURL: vi.fn(),
        });
        const click = vi.spyOn(HTMLAnchorElement.prototype, 'click').mockImplementation(vi.fn());
        new ProfilePrivacy();
        document.querySelector('[data-bs-privacy-download]').click();
        await flush();

        expect(blobs[0].type).toBe('application/zip');
        expect(blobs[0].size).toBe(8);
        expect(click).toHaveBeenCalled();
        expect([...base64ToBytes(zip).slice(0, 2)]).toEqual([0x50, 0x4b]);
        click.mockRestore();
        vi.unstubAllGlobals();
    });

    it('account deletion sends the password with confirm: true', async () => {
        respond({ 'profile/delete': { success: false, message: 'Password is incorrect.' } });
        new ProfilePrivacy();
        document.querySelector('#bs-privacy-pass').value = 'secret';
        document.querySelector('[data-bs-privacy-confirm]').checked = true;
        document.querySelector('#bs-privacy-pass').dispatchEvent(new Event('input', { bubbles: true }));
        document.querySelector('[data-bs-privacy-delete]').click();
        await flush();

        expect(bodyOf('profile/delete')).toEqual({ password: 'secret', confirm: true });
        expect(document.querySelector('[data-bs-privacy-msg]').textContent).toBe('Password is incorrect.');
    });
});

describe('registration in GDPR mode', () => {
    beforeEach(() => {
        vi.stubGlobal('fetch', vi.fn());
        document.body.innerHTML = `
            <div class="bs-ac" data-rest-url="http://t/wp-json/a/" data-nonce="n" data-cache-version="1" data-email-enabled="0">
                <div data-bs-af="register" class="bs-ac-pan-a">
                    <div class="bs-af">
                        <div class="bs-af-msgs"></div>
                        <input class="bs-af-i" name="username" value="newuser">
                        <input class="bs-af-i" name="email" value="new@example.com">
                        <input class="bs-af-i" name="first_name" value="New">
                        <input class="bs-af-i" name="last_name" value="User">
                        <input class="bs-af-i" name="password" value="Strong1234!">
                        <input class="bs-af-i" name="password_confirm" value="Strong1234!">
                        <div class="bs-af-ag"><input type="checkbox" name="accept_terms" data-bs-validate-agree="true"></div>
                        <div class="bs-af-ag"><input type="checkbox" name="confirm_age" data-bs-validate-agree="true"></div>
                        <div class="bs-af-ag"><input type="checkbox" name="marketing_opt_in"></div>
                        <button data-blazing-sun-auth-action="register"></button>
                    </div>
                </div>
            </div>`;
        respond({ register: { success: true } });
    });

    it('refuses to submit until terms and age are both ticked', async () => {
        new AuthPage();
        document.querySelector('[name="accept_terms"]').checked = true;
        document.querySelector('[data-blazing-sun-auth-action="register"]').click();
        await flush();

        expect(fetch).not.toHaveBeenCalled();
    });

    it('sends the acceptances and the optional marketing choice', async () => {
        new AuthPage();
        document.querySelector('[name="accept_terms"]').checked = true;
        document.querySelector('[name="confirm_age"]').checked = true;
        document.querySelector('[data-blazing-sun-auth-action="register"]').click();
        await flush();

        expect(bodyOf('register')).toMatchObject({
            accept_terms: 'true',
            confirm_age: 'true',
            marketing_opt_in: 'false',
        });
    });
});
