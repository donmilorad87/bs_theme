import { describe, it, expect, vi, beforeEach, afterEach } from 'vitest';

import PolicyNotice from './policy-notice.ts';
import PrivacyRequest from './privacy-request.ts';

const settle = () => new Promise((resolve) => setTimeout(resolve, 0));
const q = (selector) => document.querySelector(selector);

beforeEach(() => {
    HTMLDialogElement.prototype.showModal ??= function showModal() {
        this.open = true;
    };
    HTMLDialogElement.prototype.close ??= function close() {
        this.open = false;
    };
});

afterEach(() => {
    vi.unstubAllGlobals();
    window.history.replaceState(null, '', '/');
});

describe('PrivacyRequest', () => {
    function mount() {
        document.body.innerHTML = `
            <form data-bs-privacy-request data-bs-rest="/wp-json/blazing-sun/v1/gdpr/request"
                data-bs-verified="Confirmed" data-bs-invalid="Expired" data-bs-fail="Failed">
                <p data-bs-gr-msg></p>
                <select name="type"><option value="access">Access</option><option value="erasure">Erasure</option></select>
                <input type="email" name="email" required>
                <input name="name">
                <textarea name="details"></textarea>
                <button type="submit">Send</button>
            </form>`;
    }

    it('posts the fields as JSON and shows the server message as text', async () => {
        mount();
        vi.stubGlobal(
            'fetch',
            vi.fn(() =>
                Promise.resolve({ json: () => Promise.resolve({ success: true, message: '<b>Check your email</b>' }) })
            )
        );
        new PrivacyRequest();
        q('[name="type"]').value = 'erasure';
        q('[name="email"]').value = ' ana@example.com ';
        q('[name="details"]').value = 'Delete me';
        q('form').requestSubmit();
        await settle();

        const [url, init] = fetch.mock.calls[0];
        expect(url).toBe('/wp-json/blazing-sun/v1/gdpr/request');
        expect(JSON.parse(init.body)).toEqual({
            type: 'erasure',
            email: 'ana@example.com',
            name: '',
            details: 'Delete me',
        });
        expect(q('[data-bs-gr-msg]').textContent).toBe('<b>Check your email</b>');
        expect(q('[data-bs-gr-msg] b')).toBeNull();
        expect(q('[name="email"]').value).toBe('');
    });

    it('does not send an invalid form', () => {
        mount();
        vi.stubGlobal('fetch', vi.fn());
        new PrivacyRequest();
        q('form').requestSubmit();

        expect(fetch).not.toHaveBeenCalled();
    });

    it('shows the outcome of the confirmation link', () => {
        window.history.replaceState(null, '', '/privacy-request/?bs_request=invalid');
        mount();
        new PrivacyRequest();

        expect(q('[data-bs-gr-msg]').textContent).toBe('Expired');
    });
});

describe('PolicyNotice', () => {
    function mount() {
        document.body.innerHTML = `
            <dialog data-bs-reconsent data-bs-rest="/wp-json/blazing-sun-auth/v1/profile/accept" data-bs-nonce="n1" data-bs-fail="Failed">
                <p data-bs-rc-msg></p>
                <input type="checkbox" data-bs-rc-ok>
                <button type="button" data-bs-rc-accept disabled>Accept</button>
            </dialog>`;
    }

    it('opens at once, cannot be cancelled with Escape, and accepts only after the box is ticked', async () => {
        mount();
        vi.stubGlobal(
            'fetch',
            vi.fn(() => Promise.resolve({ status: 200, json: () => Promise.resolve({ success: true }) }))
        );
        new PolicyNotice();
        const dialog = q('dialog');
        expect(dialog.open).toBe(true);

        const cancel = new Event('cancel', { cancelable: true });
        dialog.dispatchEvent(cancel);
        expect(cancel.defaultPrevented).toBe(true);
        expect(q('[data-bs-rc-accept]').disabled).toBe(true);

        q('[data-bs-rc-ok]').click();
        q('[data-bs-rc-accept]').click();
        await settle();

        const [, init] = fetch.mock.calls[0];
        expect(init.headers['X-WP-Nonce']).toBe('n1');
        expect(JSON.parse(init.body)).toEqual({ accept: true });
        expect(q('dialog')).toBeNull();
    });

    it('stays open with a message when saving fails', async () => {
        mount();
        vi.stubGlobal(
            'fetch',
            vi.fn(() => Promise.resolve({ status: 500, json: () => Promise.resolve({ success: false }) }))
        );
        const error = vi.spyOn(console, 'error').mockImplementation(() => null);
        new PolicyNotice();
        q('[data-bs-rc-ok]').click();
        q('[data-bs-rc-accept]').click();
        await settle();

        expect(q('dialog').open).toBe(true);
        expect(q('[data-bs-rc-msg]').textContent).toBe('Failed');
        expect(q('[data-bs-rc-accept]').disabled).toBe(false);
        error.mockRestore();
    });
});
