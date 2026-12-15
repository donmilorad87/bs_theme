import { errorMessages } from './Announcer.js';

// Cart page: lines with quantity steppers and remove, totals and delivery methods, all from the cart API.
export default class CartPage {
	constructor(root, client, announcer, i18n) {
		this.root = root;
		this.client = client;
		this.announcer = announcer;
		this.i18n = i18n;
		this.timers = new Map();
	}

	init() {
		this.root.ownerDocument.addEventListener('bs-store:cart', (event) => this.render(event.detail));
		this.root.addEventListener('click', (event) => this.onClick(event));
		this.root.addEventListener('change', (event) => this.onChange(event));
		const voucherForm = this.root.querySelector('[data-bs-store-voucher-form]');
		if (voucherForm) {
			voucherForm.addEventListener('submit', (event) => this.onVoucher(event, voucherForm));
		}
	}

	async onVoucher(event, form) {
		event.preventDefault();
		const input = form.querySelector('input[name="code"]');
		const code = input.value.trim();
		if (!code) {
			input.focus();
			return;
		}
		const done = await this.run(this.client.addVoucher(code), this.i18n.voucherAdded);
		if (done) {
			input.value = '';
		} else {
			input.focus();
		}
	}

	onClick(event) {
		const button = event.target.closest('button[data-bs-store-action]');
		if (!button) {
			return;
		}
		const key = button.dataset.bsStoreKey;
		const input = this.root.querySelector(`input[data-bs-store-key="${CSS.escape(key)}"]`);
		if (button.dataset.bsStoreAction === 'remove-voucher') {
			this.run(this.client.removeVoucher(button.dataset.bsStoreVoucher), this.i18n.voucherRemoved);
			return;
		}
		if (button.dataset.bsStoreAction === 'remove') {
			this.run(this.client.remove(key), this.i18n.removed);
			return;
		}
		const step = button.dataset.bsStoreAction === 'increase' ? 1 : -1;
		const next = Math.max(Number(input.min) || 1, (parseInt(input.value, 10) || 0) + step);
		input.value = String(next);
		this.queue(key, next);
	}

	onChange(event) {
		const target = event.target;
		if (target.matches('input[data-bs-store-key]')) {
			const quantity = Math.max(Number(target.min) || 1, parseInt(target.value, 10) || 0);
			target.value = String(quantity);
			this.queue(target.dataset.bsStoreKey, quantity);
		} else if (target.matches('input[name="bs-store-carrier"]')) {
			this.run(this.client.setCarrier(Number(target.value)), this.i18n.updated);
		}
	}

	// Several quick clicks on a stepper send one request.
	queue(key, quantity) {
		window.clearTimeout(this.timers.get(key));
		this.timers.set(
			key,
			window.setTimeout(() => this.run(this.client.update(key, quantity), this.i18n.updated), 400),
		);
	}

	// Resolves to true when the change worked without errors.
	async run(promise, message) {
		try {
			const cart = await promise;
			const errors = errorMessages(cart);
			this.announcer.say(errors.length ? errors.join(' ') : message);
			return errors.length === 0;
		} catch (error) {
			this.announcer.say((error.data && error.data.message) || this.i18n.failed);
			this.client.get().catch(() => {});
			return false;
		}
	}

	render(cart) {
		const items = Array.isArray(cart.items) ? cart.items : [];
		const focus = this.focusKey();
		this.root.querySelector('[data-bs-store-cart-status]').hidden = true;
		this.root.querySelector('[data-bs-store-cart-empty]').hidden = items.length > 0;
		this.root.querySelector('[data-bs-store-cart-content]').hidden = items.length === 0;
		this.renderErrors(errorMessages(cart));
		const body = this.root.querySelector('[data-bs-store-cart-lines]');
		body.replaceChildren(...items.map((item) => this.line(item)));
		this.renderTotals(cart);
		this.renderVouchers(cart);
		this.restoreFocus(focus);
		if (items.length) {
			this.loadCarriers(cart);
		}
	}

	renderErrors(errors) {
		const list = this.root.querySelector('[data-bs-store-cart-errors]');
		list.replaceChildren(...errors.map((text) => this.el('li', {}, text)));
		list.hidden = errors.length === 0;
	}

	line(item) {
		const row = this.el('tr', { 'data-bs-store-line': item.key });
		const product = this.el('td', { class: 'bs-store-line__product' });
		if (item.image) {
			product.append(
				this.el('img', {
					src: item.image,
					alt: '',
					width: String(item.image_width || 64),
					height: String(item.image_height || 64),
					loading: 'lazy',
				}),
			);
		}
		const text = this.el('span');
		text.append(this.el('a', { href: item.url }, item.name));
		if (item.attributes) {
			text.append(this.el('span', { class: 'bs-store-line__attributes' }, item.attributes));
		}
		(item.customizations || []).forEach((custom) => {
			text.append(this.el('span', { class: 'bs-store-line__custom' }, `${custom.name}: ${custom.value}`));
		});
		if (item.available === false) {
			text.append(this.el('span', { class: 'bs-store-line__warning' }, this.i18n.unavailable));
		}
		product.append(text);
		row.append(
			product,
			this.el('td', { class: 'bs-store-line__price' }, item.unit_price_formatted),
			this.quantityCell(item),
			this.el('td', { class: 'bs-store-line__total' }, item.total_formatted),
			this.removeCell(item),
		);
		return row;
	}

	quantityCell(item) {
		const cell = this.el('td');
		const box = this.el('div', { class: 'bs-store-qty' });
		const label = this.i18n.quantityOf.replace('%s', item.name);
		const min = String(Math.max(1, Number(item.minimal_quantity) || 1));
		box.append(
			this.button('decrease', item.key, '−', this.i18n.decrease, Number(item.quantity) <= Number(min)),
			this.el('input', {
				class: 'bs-store-qty__input',
				type: 'number',
				inputmode: 'numeric',
				min,
				max: '9999',
				value: String(item.quantity),
				'aria-label': label,
				'data-bs-store-key': item.key,
				'data-bs-store-focus': `qty:${item.key}`,
			}),
			this.button('increase', item.key, '+', this.i18n.increase, false),
		);
		cell.append(box);
		return cell;
	}

	removeCell(item) {
		const cell = this.el('td');
		const button = this.el('button', {
			type: 'button',
			class: 'bs-store-line__remove',
			'data-bs-store-action': 'remove',
			'data-bs-store-key': item.key,
			'aria-label': this.i18n.removeItem.replace('%s', item.name),
		}, this.i18n.remove);
		cell.append(button);
		return cell;
	}

	button(action, key, text, label, disabled) {
		const button = this.el('button', {
			type: 'button',
			class: 'bs-store-qty__button',
			'data-bs-store-action': action,
			'data-bs-store-key': key,
			'data-bs-store-focus': `${action}:${key}`,
			'aria-label': label,
		}, text);
		button.disabled = disabled;
		return button;
	}

	renderTotals(cart) {
		const totals = cart.totals || {};
		this.root.querySelectorAll('[data-bs-store-total]').forEach((cell) => {
			cell.textContent = totals[`${cell.dataset.bsStoreTotal}_formatted`] || '';
		});
		const discounts = this.root.querySelector('[data-bs-store-total-row="discounts"]');
		discounts.hidden = !(Number(totals.discounts) > 0);
		this.root.querySelector('[data-bs-store-total-row="shipping"]').hidden = cart.is_virtual === true;
	}

	renderVouchers(cart) {
		const list = this.root.querySelector('[data-bs-store-vouchers]');
		if (!list) {
			return;
		}
		const vouchers = Array.isArray(cart.vouchers) ? cart.vouchers : [];
		list.replaceChildren(
			...vouchers.map((voucher) => {
				const name = voucher.name || voucher.code;
				const item = this.el('li', { class: 'bs-store-voucher__item' });
				item.append(this.el('span', {}, `${name} `), this.el('strong', {}, `-${voucher.value_formatted}`));
				item.append(
					this.el(
						'button',
						{
							type: 'button',
							class: 'bs-store-line__remove',
							'data-bs-store-action': 'remove-voucher',
							'data-bs-store-voucher': String(voucher.id_cart_rule),
							'data-bs-store-focus': `voucher:${voucher.id_cart_rule}`,
							'aria-label': (this.i18n.removeVoucher || '%s').replace('%s', name),
						},
						this.i18n.remove,
					),
				);
				return item;
			}),
		);
		list.hidden = vouchers.length === 0;
	}

	async loadCarriers(cart) {
		const box = this.root.querySelector('[data-bs-store-carriers]');
		if (cart.is_virtual) {
			box.hidden = true;
			return;
		}
		let data;
		try {
			data = await this.client.carriers();
		} catch {
			box.hidden = true;
			return;
		}
		const carriers = Array.isArray(data) ? data : (data && data.carriers) || [];
		const list = box.querySelector('[data-bs-store-carrier-list]');
		list.replaceChildren(
			...(carriers.length ? carriers.map((carrier) => this.carrier(carrier)) : [this.el('p', {}, this.i18n.noCarrier)]),
		);
		box.hidden = false;
	}

	carrier(carrier) {
		const id = String(carrier.id_carrier ?? carrier.id);
		const label = this.el('label', { class: 'bs-store-carrier' });
		const input = this.el('input', { type: 'radio', name: 'bs-store-carrier', value: id });
		input.checked = Boolean(carrier.selected);
		const text = this.el('span');
		text.append(this.el('strong', {}, `${carrier.name} `), this.el('span', {}, carrier.price_formatted || ''));
		if (carrier.delay) {
			text.append(this.el('span', { class: 'bs-store-carrier__delay' }, carrier.delay));
		}
		label.append(input, text);
		return label;
	}

	focusKey() {
		const active = this.root.ownerDocument.activeElement;
		return active && this.root.contains(active) ? active.getAttribute('data-bs-store-focus') : null;
	}

	restoreFocus(key) {
		if (!key) {
			return;
		}
		const again = this.root.querySelector(`[data-bs-store-focus="${CSS.escape(key)}"]`);
		(again && !again.disabled ? again : this.root.querySelector('h1')).focus();
	}

	// Element with attributes and text; text is set as text, never as HTML.
	el(tag, attributes = {}, text = null) {
		const element = this.root.ownerDocument.createElement(tag);
		Object.entries(attributes).forEach(([name, value]) => element.setAttribute(name, value));
		if (text !== null) {
			element.textContent = text;
		}
		return element;
	}
}
