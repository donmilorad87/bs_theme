// BS Abandoned Carts on store pages: keeps the email a visitor types at checkout with their cart (after a short pause,
// only a valid address; with GDPR mode on only once the reminder box is ticked) and adds "Email me this cart" to the
// cart page for visitors who are not signed in. Settings come from WordPress as JSON next to the module.

const VALID = /^[^\s@<>]+@[^\s@<>]+\.[^\s@<>]+$/;

class ContactClient {
	constructor(config) {
		this.config = config;
	}

	send(email, consent) {
		return fetch(this.config.api + 'recovery/contact', {
			method: 'POST',
			credentials: 'same-origin',
			headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': this.config.nonce },
			body: JSON.stringify({ email, consent }),
		}).then((response) => (response.ok ? response.json() : Promise.reject(response)));
	}
}

class CheckoutEmail {
	constructor(input, client, config) {
		this.input = input;
		this.client = client;
		this.config = config;
		this.timer = 0;
		this.sent = '';
		this.box = null;
	}

	init() {
		if (this.config.consent) {
			const label = document.createElement('label');
			label.className = 'bs-store-notify bs-store-notify--remind';
			this.box = document.createElement('input');
			this.box.type = 'checkbox';
			label.append(this.box, ' ', this.config.i18n.remind);
			(this.input.closest('.bs-store-field') || this.input).after(label);
			this.box.addEventListener('change', () => this.later(0));
		}
		this.input.addEventListener('input', () => this.later(800));
		this.input.addEventListener('change', () => this.later(0));
	}

	later(delay) {
		window.clearTimeout(this.timer);
		this.timer = window.setTimeout(() => this.capture(), delay);
	}

	capture() {
		const email = this.input.value.trim();
		const consent = this.box ? this.box.checked : false;
		if (!VALID.test(email) || email === this.sent || (this.config.consent && !consent)) {
			return;
		}
		this.sent = email;
		this.client.send(email, consent).catch(() => {
			this.sent = '';
		});
	}
}

class SaveCart {
	constructor(anchor, client, config) {
		this.anchor = anchor;
		this.client = client;
		this.config = config;
	}

	init() {
		const i18n = this.config.i18n;
		const form = document.createElement('form');
		form.className = 'bs-store-notify bs-store-notify--save';
		form.noValidate = true;
		form.innerHTML =
			'<p class="bs-store-notify__title"></p><p class="bs-store-notify__tip"></p>' +
			'<div class="bs-store-notify__row"><label class="screen-reader-text" for="bs-store-save-cart-email"></label>' +
			'<input type="email" id="bs-store-save-cart-email" autocomplete="email" required>' +
			'<button type="submit" class="bs-store-button bs-store-button--secondary"></button></div>' +
			'<p class="bs-store-notify__status" role="status"></p>';
		form.querySelector('.bs-store-notify__title').textContent = i18n.save;
		form.querySelector('.bs-store-notify__tip').textContent = i18n.saveTip;
		form.querySelector('label').textContent = i18n.email;
		form.querySelector('button').textContent = i18n.saveBtn;
		const input = form.querySelector('input');
		const status = form.querySelector('[role="status"]');
		form.addEventListener('submit', (event) => {
			event.preventDefault();
			if (!VALID.test(input.value.trim())) {
				status.textContent = i18n.failed;
				input.focus();
				return;
			}
			this.client
				.send(input.value.trim(), true)
				.then((body) => {
					status.textContent = body.ok ? i18n.saved : i18n.failed;
				})
				.catch(() => {
					status.textContent = i18n.failed;
				});
		});
		this.anchor.after(form);
	}
}

const dataBlock = document.getElementById('wp-script-module-data-bs-store-recovery');
const config = dataBlock ? JSON.parse(dataBlock.textContent) : null;

if (config) {
	const client = new ContactClient(config);
	const guest = document.querySelector('#bs-store-guest-email, form[data-bs-store-form] input[type="email"][name="email"]');
	if (guest) {
		new CheckoutEmail(guest, client, config).init();
	}
	const cart = document.querySelector('[data-bs-store-cart-page]');
	if (cart && !document.body.classList.contains('logged-in')) {
		new SaveCart(cart, client, config).init();
	}
}
