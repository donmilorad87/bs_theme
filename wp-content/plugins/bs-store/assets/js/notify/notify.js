// Store pages: the "remind me in this browser" button (Web Push, asked only after a click) on the cart page and an
// SMS opt-in box under the mobile number at checkout. Settings come from WordPress as JSON next to the module.

class NotifyClient {
	constructor(config) {
		this.config = config;
	}

	post(path, body) {
		return fetch(this.config.api + path, {
			method: 'POST',
			credentials: 'same-origin',
			headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': this.config.nonce },
			body: JSON.stringify(body),
		}).then((response) => (response.ok ? response.json() : Promise.reject(response)));
	}
}

class PushButton {
	constructor(anchor, client, config) {
		this.anchor = anchor;
		this.client = client;
		this.config = config;
		this.box = document.createElement('div');
		this.box.className = 'bs-store-notify bs-store-notify--push';
		this.status = document.createElement('p');
		this.status.className = 'bs-store-notify__status';
		this.status.setAttribute('role', 'status');
		this.button = document.createElement('button');
		this.button.type = 'button';
		this.button.className = 'bs-store-button bs-store-button--secondary';
	}

	static supported() {
		return 'serviceWorker' in navigator && 'PushManager' in window && 'Notification' in window;
	}

	init() {
		this.box.append(this.button, this.status);
		this.anchor.after(this.box);
		this.button.addEventListener('click', () => this.toggle());
		return this.current().then((sub) => this.show(sub));
	}

	current() {
		return navigator.serviceWorker.getRegistration('/').then((reg) => (reg ? reg.pushManager.getSubscription() : null));
	}

	show(sub) {
		const i18n = this.config.i18n;
		if (Notification.permission === 'denied') {
			this.button.hidden = true;
			this.status.textContent = i18n.pushDenied;
			return;
		}
		this.button.hidden = false;
		this.button.textContent = sub ? i18n.pushOff : i18n.push;
		this.status.textContent = sub ? i18n.pushOn : '';
	}

	toggle() {
		this.button.disabled = true;
		return this.current()
			.then((sub) => (sub ? this.off(sub) : this.on()))
			.then((sub) => this.show(sub))
			.catch(() => {
				this.status.textContent = this.config.i18n.failed;
			})
			.finally(() => {
				this.button.disabled = false;
			});
	}

	on() {
		return Notification.requestPermission().then((permission) => {
			if (permission !== 'granted') {
				return null;
			}
			return navigator.serviceWorker
				.register(this.config.sw, { scope: '/' })
				.then(() => navigator.serviceWorker.ready)
				.then((reg) => reg.pushManager.subscribe({ userVisibleOnly: true, applicationServerKey: PushButton.key(this.config.key) }))
				.then((sub) => this.client.post('push/subscribe', sub.toJSON()).then(() => sub));
		});
	}

	off(sub) {
		const endpoint = sub.endpoint;
		return sub.unsubscribe().then(() => this.client.post('push/unsubscribe', { endpoint })).then(() => null);
	}

	static key(base64url) {
		const padded = (base64url + '==='.slice((base64url.length + 3) % 4)).replace(/-/g, '+').replace(/_/g, '/');
		return Uint8Array.from(atob(padded), (c) => c.charCodeAt(0));
	}
}

class SmsOptIn {
	constructor(input, client, config) {
		this.input = input;
		this.client = client;
		this.config = config;
		this.form = input.form;
	}

	init() {
		const id = this.input.id + '-sms-optin';
		const wrap = document.createElement('p');
		wrap.className = 'bs-store-notify bs-store-notify--sms';
		wrap.innerHTML = '<label><input type="checkbox"> <span></span></label><span class="bs-store-notify__status" role="status"></span>';
		this.box = wrap.querySelector('input');
		this.box.id = id;
		wrap.querySelector('span').textContent = this.config.i18n.sms;
		this.status = wrap.querySelector('[role="status"]');
		(this.input.closest('.bs-store-field') || this.input).after(wrap);
		this.box.addEventListener('change', () => this.save());
		this.input.addEventListener('change', () => this.box.checked && this.save());
	}

	save() {
		const country = this.form ? this.form.querySelector('select[name$="id_country"], select[name$="id_country]"]') : null;
		this.status.textContent = '';
		return this.client
			.post('notify/consent', {
				kind: 'sms',
				phone: this.input.value,
				id_country: country ? Number(country.value) : 0,
				granted: this.box.checked,
			})
			.then(() => {
				this.status.textContent = this.config.i18n.smsSaved;
			})
			.catch((response) =>
				(response && response.json ? response.json() : Promise.reject())
					.then((body) => {
						this.status.textContent = body.message || this.config.i18n.failed;
					})
					.catch(() => {
						this.status.textContent = this.config.i18n.failed;
					})
					.finally(() => {
						this.box.checked = false;
					}),
			);
	}
}

const dataBlock = document.getElementById('wp-script-module-data-bs-store-notify');
const config = dataBlock ? JSON.parse(dataBlock.textContent) : null;

if (config) {
	const client = new NotifyClient(config);
	const cart = document.querySelector('[data-bs-store-cart-page]');
	if (config.push && config.key && cart && PushButton.supported()) {
		new PushButton(cart, client, config).init();
	}
	const mobile = document.querySelector('input[type="tel"][name$="phone_mobile"], input[type="tel"][name$="phone_mobile]"]');
	if (config.sms && mobile) {
		new SmsOptIn(mobile, client, config).init();
	}
}
