import { describe, it, expect, vi, beforeEach } from 'vitest';
import CartClient from '../../assets/js/public/classes/CartClient.js';
import MiniCart from '../../assets/js/public/classes/MiniCart.js';
import CombinationPicker, { findCombination } from '../../assets/js/public/classes/CombinationPicker.js';
import { errorMessages } from '../../assets/js/public/classes/Announcer.js';

const i18n = { countOne: 'Cart, %d item', countMany: 'Cart, %d items', unavailable: 'Not available' };

function response(body, ok = true, nonce = null) {
	return {
		ok,
		status: ok ? 200 : 400,
		headers: { get: (name) => (name === 'X-WP-Nonce' ? nonce : null) },
		json: async () => body,
	};
}

describe('findCombination', () => {
	const combinations = [
		{ id: 1, attributes: [3, 10] },
		{ id: 2, attributes: [4, 10] },
	];
	it('matches the chosen values in any order', () => {
		expect(findCombination(combinations, [10, 4]).id).toBe(2);
	});
	it('returns null for a choice no combination has', () => {
		expect(findCombination(combinations, [5, 10])).toBeNull();
		expect(findCombination(combinations, [3])).toBeNull();
	});
});

describe('CartClient', () => {
	it('sends the nonce on every request (reads too, so a logged-in customer keeps their cart) and keeps a fresh one', async () => {
		const fetchFn = vi.fn().mockResolvedValueOnce(response({ count: 1 }, true, 'fresh')).mockResolvedValueOnce(response({ count: 0 }));
		const client = new CartClient({ api: '/wp-json/bs-store-front/v1/', nonce: 'old' }, fetchFn);
		await client.add(12, 34, 2);
		expect(fetchFn.mock.calls[0][0]).toBe('/wp-json/bs-store-front/v1/cart/items');
		expect(fetchFn.mock.calls[0][1].headers['X-WP-Nonce']).toBe('old');
		expect(JSON.parse(fetchFn.mock.calls[0][1].body)).toEqual({ id_product: 12, id_product_attribute: 34, quantity: 2 });
		await client.get();
		expect(fetchFn.mock.calls[1][1].headers['X-WP-Nonce']).toBe('fresh');
		expect(client.nonce).toBe('fresh');
	});

	it('sends no nonce header when the page has none', async () => {
		const fetchFn = vi.fn().mockResolvedValue(response({ count: 0 }));
		await new CartClient({ api: '/x/', nonce: '' }, fetchFn).get();
		expect(fetchFn.mock.calls[0][1].headers['X-WP-Nonce']).toBeUndefined();
	});

	it('announces every cart answer as an event', async () => {
		const seen = vi.fn();
		document.addEventListener('bs-store:cart', (event) => seen(event.detail));
		const client = new CartClient({ api: '/api/', nonce: 'n' }, vi.fn().mockResolvedValue(response({ count: 3 })));
		await client.remove('12-34');
		expect(seen).toHaveBeenCalledWith({ count: 3 });
	});

	it('sends a personalised product as a multipart form without a JSON content type', async () => {
		const fetchFn = vi.fn().mockResolvedValue(response({ count: 1 }));
		const client = new CartClient({ api: '/api/', nonce: 'n' }, fetchFn);
		const form = new FormData();
		form.append('id_product', '12');
		await client.addForm(form);
		const [url, options] = fetchFn.mock.calls[0];
		expect(url).toBe('/api/cart/items');
		expect(options.body).toBe(form);
		expect(options.headers['Content-Type']).toBeUndefined();
		expect(options.headers['X-WP-Nonce']).toBe('n');
	});

	it('throws with the API message on failure', async () => {
		const client = new CartClient({ api: '/api/', nonce: 'n' }, vi.fn().mockResolvedValue(response({ message: 'Out of stock' }, false)));
		await expect(client.update('1-0', 5)).rejects.toThrow('Out of stock');
	});
});

describe('MiniCart', () => {
	it('shows the count and labels the link', () => {
		document.body.innerHTML = '<div data-bs-store-mini-cart><a data-bs-store-cart-link><span data-bs-store-cart-count hidden>0</span></a></div>';
		const mini = new MiniCart(document, i18n);
		mini.render({ count: 3 });
		expect(document.querySelector('[data-bs-store-cart-count]').textContent).toBe('3');
		expect(document.querySelector('[data-bs-store-cart-count]').hidden).toBe(false);
		expect(document.querySelector('[data-bs-store-cart-link]').getAttribute('aria-label')).toBe('Cart, 3 items');
		mini.render({ count: 0 });
		expect(document.querySelector('[data-bs-store-cart-count]').hidden).toBe(true);
	});

	it('remembers the last count so other pages know whether to ask the cart API', () => {
		window.localStorage.clear();
		expect(MiniCart.stored()).toBe(null);
		new MiniCart(document, i18n).render({ count: 2 });
		expect(MiniCart.stored()).toBe(2);
		new MiniCart(document, i18n).render({ count: 0 });
		expect(MiniCart.stored()).toBe(0);
	});
});

describe('CombinationPicker', () => {
	beforeEach(() => {
		const data = {
			default: 1,
			combinations: [
				{ id: 1, attributes: [3], reference: 'R-S', price: '10 €', old_price: '', reduction: '', images: [], availability: { state: 'in_stock', text: 'In stock', orderable: true }, minimal_quantity: 1 },
				{ id: 2, attributes: [4], reference: 'R-M', price: '12 €', old_price: '15 €', reduction: '-20%', images: [], availability: { state: 'out_of_stock', text: 'Out of stock', orderable: false }, minimal_quantity: 2 },
			],
		};
		document.body.innerHTML = `<article data-bs-store-product>
			<span data-bs-store-reference></span><span data-bs-store-price></span>
			<span data-bs-store-old-price-wrap hidden><del data-bs-store-old-price></del></span><span data-bs-store-reduction hidden></span>
			<select data-bs-store-group="1"><option value="3" selected>S</option><option value="4">M</option></select>
			<p data-bs-store-availability></p>
			<form data-bs-store-add><input data-bs-store-ipa value="1"><input data-bs-store-quantity value="1" min="1"><button data-bs-store-add-button>Add</button></form>
			<script type="application/json" data-bs-store-combinations>${JSON.stringify(data)}</script></article>`;
	});

	it('updates the page for the chosen combination', () => {
		const product = document.querySelector('[data-bs-store-product]');
		new CombinationPicker(product, i18n).init();
		expect(product.querySelector('[data-bs-store-reference]').textContent).toBe('R-S');
		const select = product.querySelector('select');
		select.value = '4';
		select.dispatchEvent(new Event('change', { bubbles: true }));
		expect(product.querySelector('[data-bs-store-price]').textContent).toBe('12 €');
		expect(product.querySelector('[data-bs-store-old-price-wrap]').hidden).toBe(false);
		expect(product.querySelector('[data-bs-store-reduction]').textContent).toBe('-20%');
		expect(product.querySelector('[data-bs-store-ipa]').value).toBe('2');
		expect(product.querySelector('[data-bs-store-quantity]').value).toBe('2');
		expect(product.querySelector('[data-bs-store-add-button]').disabled).toBe(true);
		expect(product.querySelector('[data-bs-store-availability]').className).toContain('out_of_stock');
	});
});

describe('errorMessages', () => {
	it('reads strings and objects', () => {
		expect(errorMessages({ errors: ['A', { message: 'B' }] })).toEqual(['A', 'B']);
		expect(errorMessages({})).toEqual([]);
	});
});

describe('AddToCart', () => {
	it('says "added" when the count grew, even with notes about delivery', async () => {
		const { default: AddToCart } = await import('../../assets/js/public/classes/AddToCart.js');
		document.body.innerHTML = '<form data-bs-store-add><input name="id_product" value="12"><input name="id_product_attribute" value="0"><input name="quantity" value="1"><button data-bs-store-add-button>Add</button></form>';
		const said = [];
		const client = { add: vi.fn().mockResolvedValue({ count: 1, errors: ['No carrier'] }) };
		const add = new AddToCart(document, client, { say: (m) => said.push(m) }, { added: 'Added', failed: 'Failed' });
		add.init();
		await add.send(document.querySelector('form'));
		expect(client.add).toHaveBeenCalledWith(12, 0, 1);
		expect(said).toEqual(['Added']);
		client.add.mockResolvedValue({ count: 0, errors: ['Out of stock'] });
		add.count = 0;
		await add.send(document.querySelector('form'));
		expect(said[1]).toBe('Out of stock');
	});
});

describe('AddToCart going to the cart', () => {
	it('opens the cart after an item went in when the shop asks for it (BS_CART_REDIRECT)', async () => {
		const { default: AddToCart } = await import('../../assets/js/public/classes/AddToCart.js');
		document.body.innerHTML = '<form data-bs-store-add><input name="id_product" value="12"><input name="id_product_attribute" value="0"><input name="quantity" value="1"><button data-bs-store-add-button>Add</button></form>';
		const go = vi.fn();
		const client = { add: vi.fn().mockResolvedValue({ count: 1, errors: [] }) };
		const add = new AddToCart(document, client, { say: () => {} }, { added: 'Added', failed: 'Failed' }, '/shop/cart/', go);
		await add.send(document.querySelector('form'));
		expect(go).toHaveBeenCalledWith('/shop/cart/');
		go.mockClear();
		add.count = 1;
		client.add.mockResolvedValue({ count: 1, errors: ['Out of stock'] });
		await add.send(document.querySelector('form'));
		expect(go).not.toHaveBeenCalled();
	});
});

describe('AddToCart with personalisation', () => {
	it('sends the whole form, files included, when it has personalisation fields', async () => {
		const { default: AddToCart } = await import('../../assets/js/public/classes/AddToCart.js');
		document.body.innerHTML = '<form data-bs-store-add><input name="id_product" value="12"><input name="id_product_attribute" value="0"><fieldset data-bs-store-customization><input name="bs_text[5]" value="Ana"></fieldset><input name="quantity" value="2"><button data-bs-store-add-button>Add</button></form>';
		const client = { add: vi.fn(), addForm: vi.fn().mockResolvedValue({ count: 2, errors: [] }) };
		const said = [];
		const add = new AddToCart(document, client, { say: (m) => said.push(m) }, { added: 'Added', failed: 'Failed' });
		await add.send(document.querySelector('form'));
		expect(client.add).not.toHaveBeenCalled();
		const sent = client.addForm.mock.calls[0][0];
		expect(sent.get('bs_text[5]')).toBe('Ana');
		expect(sent.get('quantity')).toBe('2');
		expect(said).toEqual(['Added']);
	});
});
