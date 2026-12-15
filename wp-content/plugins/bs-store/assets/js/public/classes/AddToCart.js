import { errorMessages } from './Announcer.js';

// Add-to-cart forms ([data-bs-store-add]): sent to the cart API, result announced.
// cartUrl: open the cart after an item went in ('' = stay on the page, BS_CART_REDIRECT); go: how to open it (tests).
export default class AddToCart {
	constructor(doc, client, announcer, i18n, cartUrl = '', go = (url) => window.location.assign(url)) {
		this.doc = doc;
		this.client = client;
		this.announcer = announcer;
		this.i18n = i18n;
		this.cartUrl = cartUrl;
		this.go = go;
		this.count = 0;
	}

	init() {
		this.doc.addEventListener('bs-store:cart', (event) => {
			this.count = Number(event.detail && event.detail.count) || 0;
		});
		this.doc.addEventListener('submit', (event) => {
			const form = event.target.closest('[data-bs-store-add]');
			if (form) {
				event.preventDefault();
				this.send(form);
			}
		});
	}

	async send(form) {
		const button = form.querySelector('[data-bs-store-add-button]');
		if (!button || button.disabled || button.getAttribute('aria-busy') === 'true') {
			return;
		}
		const quantity = Math.max(1, parseInt(form.elements.quantity.value, 10) || 1);
		button.setAttribute('aria-busy', 'true');
		const before = this.count;
		try {
			// Personalisation fields (texts, images) go with the product, so the whole form is sent.
			const cart = form.querySelector('[data-bs-store-customization]')
				? await this.client.addForm(new FormData(form))
				: await this.client.add(
						parseInt(form.elements.id_product.value, 10),
						parseInt(form.elements.id_product_attribute.value, 10) || 0,
						quantity,
					);
			// The cart may carry notes about other things (delivery); what matters here is whether the items went in.
			const added = (Number(cart && cart.count) || 0) > before;
			const errors = errorMessages(cart);
			this.announcer.say(added || !errors.length ? this.i18n.added : errors.join(' '));
			if (added && this.cartUrl) {
				this.go(this.cartUrl);
			}
		} catch (error) {
			this.announcer.say((error.data && error.data.message) || this.i18n.failed);
		} finally {
			button.removeAttribute('aria-busy');
		}
	}
}
