import { describe, it, expect, vi } from 'vitest';
import StoreSearch from '../../assets/js/public/classes/StoreSearch.js';

const FORM = '<form class="bs-store-search" action="https://shop.test/shop/search/"><input id="q" type="search" name="s"></form>';

const card = (name, slug, price) =>
	`<li class="bs-store-card"><h3 class="bs-store-card__name"><a href="https://shop.test/shop/${slug}/">${name}</a></h3><p class="bs-store-price"><span class="bs-store-price__current">${price}</span></p></li>`;

const resultsPage = (cards, title = 'Results') =>
	`<main><div class="wp-block-bs-store-store-heading"><h1>${title}</h1></div><div class="wp-block-bs-store-store-products"><ul>${cards}</ul></div></main>`;

function setup(search, html, here = 'https://shop.test/shop/', extra = '') {
	document.body.innerHTML = FORM + extra;
	const fetch = vi.fn(() => Promise.resolve({ ok: true, text: () => Promise.resolve(html) }));
	const win = {
		fetch,
		setTimeout: (fn) => fn(),
		clearTimeout: () => {},
		location: { href: here, assign: vi.fn() },
		history: { replaceState: vi.fn() },
	};
	const form = document.querySelector('form');
	const box = new StoreSearch(form, { search, i18n: { suggestions: 'Products', noSuggestions: 'No products' } }, win);
	box.init();
	return { box, input: form.querySelector('input'), fetch, win };
}

describe('StoreSearch', () => {
	it('does nothing when suggestions and instant results are off', () => {
		const { input, fetch } = setup({ ajax: false, instant: true, minLength: 3 }, '');
		expect(input.getAttribute('role')).toBeNull();
		input.value = 'mug';
		input.dispatchEvent(new Event('input'));
		expect(fetch).not.toHaveBeenCalled();
	});

	it('shows the first products of the results page and moves through them with the arrow keys', async () => {
		const html = resultsPage(card('Mug &lt;b&gt;', 'mug', '€5') + card('Tin cup', 'cup', '€3'));
		const { box, input, fetch, win } = setup({ ajax: true, instant: false, minLength: 3 }, html);
		expect(input.getAttribute('role')).toBe('combobox');
		input.value = 'mu';
		await box.run();
		expect(fetch).not.toHaveBeenCalled();
		input.value = ' mug ';
		await box.run();
		expect(fetch.mock.calls[0][0]).toBe('https://shop.test/shop/search/?s=mug');
		const options = document.querySelectorAll('[role="option"]');
		expect(options).toHaveLength(2);
		expect(options[0].querySelector('a').textContent).toBe('Mug <b>€5');
		expect(input.getAttribute('aria-expanded')).toBe('true');
		input.dispatchEvent(new KeyboardEvent('keydown', { key: 'ArrowUp' }));
		expect(input.getAttribute('aria-activedescendant')).toBe(options[1].id);
		input.dispatchEvent(new KeyboardEvent('keydown', { key: 'Enter' }));
		expect(win.location.assign).toHaveBeenCalledWith('https://shop.test/shop/cup/');
		input.dispatchEvent(new KeyboardEvent('keydown', { key: 'Escape' }));
		expect(document.querySelector('[role="listbox"]').hidden).toBe(true);
	});

	it('says so when nothing matches', async () => {
		const { box, input } = setup({ ajax: true, instant: false, minLength: 3 }, resultsPage(''));
		input.value = 'zzz';
		await box.run();
		expect(document.querySelector('.bs-store-search__none').textContent).toBe('No products');
	});

	it('swaps in the new results on the results page only', async () => {
		const old = '<div class="wp-block-bs-store-store-heading"><h1>old</h1></div><div class="wp-block-bs-store-store-products"></div>';
		const { box, input, win } = setup(
			{ ajax: false, instant: true, minLength: 3 },
			resultsPage(card('Mug', 'mug', '€5'), 'Search results for "mug"'),
			'https://shop.test/shop/search/?s=old',
			old
		);
		input.value = 'mug';
		await box.run();
		expect(document.querySelector('h1').textContent).toBe('Search results for "mug"');
		expect(document.querySelectorAll('.bs-store-card')).toHaveLength(1);
		expect(document.querySelector('form.bs-store-search')).not.toBeNull();
		expect(win.history.replaceState).toHaveBeenCalledWith(null, '', 'https://shop.test/shop/search/?s=mug');
	});
});
