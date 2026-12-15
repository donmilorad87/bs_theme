import { describe, it, expect, vi } from 'vitest';
// jsdom has no CSS.escape; the values in these tests need no escaping.
globalThis.CSS = globalThis.CSS || { escape: (value) => String(value) };
import StoreForms, { formValues } from '../../assets/js/public/classes/StoreForms.js';

function setup(html) {
	document.body.innerHTML = html;
	const announcer = { say: vi.fn() };
	return { announcer, form: document.querySelector('form') };
}

const html = `<form data-bs-store-form="checkout/address">
	<input type="hidden" name="bs_store_action" value="address"><input type="hidden" name="_bs_store_nonce" value="n">
	<div data-bs-store-form-errors tabindex="-1" hidden></div>
	<input id="pc" name="delivery[postcode]" value="AB!" aria-describedby="pc-error"><p id="pc-error" data-bs-store-error="delivery_postcode" hidden></p>
	<input type="checkbox" name="same_address" value="1" checked>
	<button type="submit">Go</button></form>`;

describe('formValues', () => {
	it('nests bracket names and leaves out the plain-post fields', () => {
		const { form } = setup(html);
		expect(formValues(form)).toEqual({ delivery: { postcode: 'AB!' }, same_address: '1' });
	});
});

describe('StoreForms', () => {
	it('posts to the REST route with the nonce and shows field errors with focus', async () => {
		const { form, announcer } = setup(html);
		const fetchFn = vi.fn().mockResolvedValue({ ok: true, json: async () => ({ ok: false, errors: { delivery_postcode: 'Bad postcode', order: 'Whole form' } }) });
		const forms = new StoreForms(document, { api: '/api/', nonce: 'rest', i18n: {} }, announcer, fetchFn);
		await forms.submit(new Event('submit'), form);
		expect(fetchFn.mock.calls[0][0]).toBe('/api/checkout/address');
		expect(fetchFn.mock.calls[0][1].headers['X-WP-Nonce']).toBe('rest');
		const slot = document.getElementById('pc-error');
		expect(slot.hidden).toBe(false);
		expect(slot.textContent).toBe('Bad postcode');
		expect(document.getElementById('pc').getAttribute('aria-invalid')).toBe('true');
		const general = form.querySelector('[data-bs-store-form-errors]');
		expect(general.hidden).toBe(false);
		expect(document.activeElement).toBe(general);
	});

	it('follows the redirect of an accepted form', async () => {
		const { form, announcer } = setup(html);
		const fetchFn = vi.fn().mockResolvedValue({ ok: true, json: async () => ({ ok: true, errors: {}, redirect: '/next/' }) });
		const forms = new StoreForms(document, { api: '/api/', nonce: 'rest' }, announcer, fetchFn);
		forms.navigate = vi.fn();
		await forms.submit(new Event('submit'), form);
		expect(forms.navigate).toHaveBeenCalledWith('/next/');
	});

	it('falls back to the plain post when the REST call is refused', async () => {
		const { form, announcer } = setup(html);
		const submit = vi.spyOn(HTMLFormElement.prototype, 'submit').mockImplementation(() => {});
		const fetchFn = vi.fn().mockResolvedValue({ ok: false, status: 403, json: async () => ({}) });
		await new StoreForms(document, { api: '/api/', nonce: 'old' }, announcer, fetchFn).submit(new Event('submit'), form);
		expect(submit).toHaveBeenCalled();
		submit.mockRestore();
	});
});
