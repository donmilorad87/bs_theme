// Mini-cart: shows the number of items on every [data-bs-store-mini-cart] of the page, and remembers it so pages
// outside the store only ask the cart API when the cart may hold something.
const STORAGE_KEY = 'bsStoreCartCount';

export default class MiniCart {
	constructor(doc, i18n) {
		this.doc = doc;
		this.i18n = i18n;
	}

	// Last count seen in this browser; null when unknown (never seen, or storage blocked).
	static stored() {
		try {
			const value = window.localStorage.getItem(STORAGE_KEY);
			return value === null ? null : Number(value) || 0;
		} catch {
			return null;
		}
	}

	init() {
		this.doc.addEventListener('bs-store:cart', (event) => this.render(event.detail));
	}

	render(cart) {
		const count = Number(cart && cart.count) || 0;
		const label = (count === 1 ? this.i18n.countOne : this.i18n.countMany).replace('%d', String(count));
		this.doc.querySelectorAll('[data-bs-store-mini-cart]').forEach((element) => {
			const badge = element.querySelector('[data-bs-store-cart-count]');
			if (badge) {
				badge.textContent = String(count);
				badge.hidden = count === 0;
			}
			const link = element.querySelector('[data-bs-store-cart-link]');
			if (link) {
				link.setAttribute('aria-label', label);
			}
		});
		try {
			window.localStorage.setItem(STORAGE_KEY, String(count));
		} catch {
			// Storage blocked: every page asks the cart API.
		}
	}
}
