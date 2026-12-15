// Calls of the cart API (bs-store-front/v1). Every answer is the whole cart; it is also sent to the page as the
// "bs-store:cart" event so the mini-cart and the cart page stay in step.

export class CartError extends Error {
	constructor(message, data) {
		super(message);
		this.data = data;
	}
}

export default class CartClient {
	constructor(config, fetchFn = (...args) => window.fetch(...args)) {
		this.api = config.api;
		this.nonce = config.nonce;
		this.fetchFn = fetchFn;
	}

	get() {
		return this.request('GET', 'cart');
	}

	add(idProduct, idProductAttribute, quantity) {
		return this.request('POST', 'cart/items', {
			id_product: idProduct,
			id_product_attribute: idProductAttribute,
			quantity,
		});
	}

	// A product with personalisation: the whole add-to-cart form (texts and images) as multipart data.
	addForm(formData) {
		return this.request('POST', 'cart/items', formData);
	}

	update(key, quantity) {
		return this.request('PUT', `cart/items/${encodeURIComponent(key)}`, { quantity });
	}

	remove(key) {
		return this.request('DELETE', `cart/items/${encodeURIComponent(key)}`);
	}

	carriers() {
		return this.request('GET', 'cart/carriers', undefined, false);
	}

	setCarrier(idCarrier) {
		return this.request('PUT', 'cart/carrier', { id_carrier: idCarrier });
	}

	addVoucher(code) {
		return this.request('POST', 'cart/vouchers', { code });
	}

	removeVoucher(idCartRule) {
		return this.request('DELETE', `cart/vouchers/${encodeURIComponent(idCartRule)}`);
	}

	async request(method, path, body, isCart = true) {
		const headers = { Accept: 'application/json' };
		const isForm = typeof FormData !== 'undefined' && body instanceof FormData;
		// The browser sets the multipart content type (with its boundary) for a form itself.
		if (body !== undefined && !isForm) {
			headers['Content-Type'] = 'application/json';
		}
		// On every request, reads too: without it WordPress treats a logged-in customer as logged out, and their cart
		// (which may hold their addresses) is not opened for a logged-out request.
		if (this.nonce) {
			headers['X-WP-Nonce'] = this.nonce;
		}
		const response = await this.fetchFn(this.api + path, {
			method,
			headers,
			credentials: 'same-origin',
			cache: 'no-store',
			body: body === undefined || isForm ? body : JSON.stringify(body),
		});
		// WordPress sends a fresh nonce with answers to authenticated requests.
		const fresh = response.headers.get('X-WP-Nonce');
		if (fresh) {
			this.nonce = fresh;
		}
		let data = null;
		try {
			data = await response.json();
		} catch {
			data = null;
		}
		if (!response.ok) {
			throw new CartError((data && data.message) || `HTTP ${response.status}`, data);
		}
		if (isCart && data) {
			document.dispatchEvent(new CustomEvent('bs-store:cart', { detail: data }));
		}
		return data;
	}
}
