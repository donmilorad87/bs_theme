// One polite live region for the whole page: what the cart script did ("Added to your cart.").
export default class Announcer {
	constructor(doc = document) {
		this.region = doc.querySelector('[data-bs-store-live]');
		if (!this.region) {
			this.region = doc.createElement('div');
			this.region.className = 'bs-store-live';
			this.region.setAttribute('role', 'status');
			this.region.setAttribute('aria-live', 'polite');
			this.region.setAttribute('data-bs-store-live', '');
			doc.body.appendChild(this.region);
		}
	}

	say(message) {
		// Emptying first makes screen readers repeat the same message.
		this.region.textContent = '';
		window.setTimeout(() => {
			this.region.textContent = message;
		}, 50);
	}
}

// Messages of the cart's "errors" list (strings, or objects with a message).
export function errorMessages(cart) {
	const errors = cart && Array.isArray(cart.errors) ? cart.errors : [];
	return errors.map((error) => (typeof error === 'string' ? error : String(error.message || ''))).filter(Boolean);
}
