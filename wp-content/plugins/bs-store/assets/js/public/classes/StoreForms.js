// Checkout and "My account" forms: sent to the store's REST routes (bs-store-front/v1/<data-bs-store-form>) so a
// refused form shows its errors next to the fields without a reload. Every form also works without this script
// (it posts to the page), and the script falls back to that plain post when the REST call cannot be made.

// Form values as an object; names like delivery[city] become nested objects.
export function formValues(form) {
	const values = {};
	new FormData(form).forEach((value, name) => {
		if (name === 'bs_store_action' || name === '_bs_store_nonce') {
			return;
		}
		const nested = /^([^[\]]+)\[([^[\]]*)\]$/.exec(name);
		if (nested) {
			values[nested[1]] = values[nested[1]] || {};
			values[nested[1]][nested[2]] = value;
		} else {
			values[name] = value;
		}
	});
	return values;
}

export default class StoreForms {
	constructor(root, config, announcer, fetchFn = (...args) => window.fetch(...args)) {
		this.root = root;
		this.api = config.api;
		this.nonce = config.nonce;
		this.i18n = config.i18n || {};
		this.announcer = announcer;
		this.fetchFn = fetchFn;
		this.navigate = (url) => {
			const target = new URL(url, window.location.href);
			const here = window.location;
			if (target.pathname === here.pathname && target.search === here.search) {
				// Same page (the one-page checkout's next section): a hash change alone would not reload it.
				here.hash = target.hash;
				here.reload();
				return;
			}
			here.assign(target.href);
		};
	}

	init() {
		this.root.querySelectorAll('form[data-bs-store-form]').forEach((form) => {
			form.addEventListener('submit', (event) => this.submit(event, form));
		});
		this.root.querySelectorAll('[data-bs-store-address]').forEach((box) => this.addressFields(box));
		this.root.querySelectorAll('input[data-bs-store-same]').forEach((box) => this.sameAddress(box));
		this.root.querySelectorAll('form[data-bs-store-autosave]').forEach((form) => {
			form.addEventListener('change', (event) => {
				if (event.target.name === 'id_carrier') {
					form.requestSubmit();
				}
			});
		});
		const focus = this.root.querySelector('[data-bs-store-focus-on-load] [tabindex="-1"]');
		if (focus) {
			focus.focus();
		}
	}

	async submit(event, form) {
		event.preventDefault();
		if (form.dataset.bsStoreConfirm && !window.confirm(form.dataset.bsStoreConfirm)) {
			return;
		}
		const button = form.querySelector('[type="submit"]');
		if (button) {
			button.setAttribute('aria-busy', 'true');
		}
		let data = null;
		try {
			const response = await this.fetchFn(this.api + form.dataset.bsStoreForm, {
				method: 'POST',
				headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-WP-Nonce': this.nonce },
				credentials: 'same-origin',
				cache: 'no-store',
				body: JSON.stringify(formValues(form)),
			});
			data = response.ok ? await response.json() : null;
		} catch {
			data = null;
		}
		if (button) {
			button.removeAttribute('aria-busy');
		}
		if (!data || typeof data.ok !== 'boolean') {
			// Expired nonce, network trouble: the plain post does the same work with the form's own nonce.
			HTMLFormElement.prototype.submit.call(form);
			return;
		}
		if (data.ok) {
			this.navigate(data.redirect || window.location.href);
			return;
		}
		this.showErrors(form, data.errors || {});
	}

	showErrors(form, errors) {
		form.querySelectorAll('[data-bs-store-error]').forEach((slot) => {
			slot.textContent = '';
			slot.hidden = true;
		});
		form.querySelectorAll('[aria-invalid]').forEach((field) => field.removeAttribute('aria-invalid'));
		const general = form.querySelector('[data-bs-store-form-errors]');
		const generalTexts = [];
		Object.entries(errors).forEach(([key, message]) => {
			const slot = form.querySelector(`[data-bs-store-error="${CSS.escape(key)}"]`);
			if (!slot) {
				generalTexts.push(String(message));
				return;
			}
			slot.textContent = String(message);
			slot.hidden = false;
			const field = form.querySelector(`[aria-describedby~="${CSS.escape(slot.id)}"]`);
			const target = field && field.matches('fieldset') ? field.querySelector('input, select, textarea') : field;
			if (target) {
				target.setAttribute('aria-invalid', 'true');
			}
		});
		if (general) {
			general.replaceChildren(
				...generalTexts.map((text) => {
					const p = form.ownerDocument.createElement('p');
					p.textContent = text;
					return p;
				}),
			);
			general.hidden = generalTexts.length === 0;
		}
		// The first marked field in page order, not in the order the server listed the errors.
		const first = form.querySelector('[aria-invalid="true"]');
		const focus = generalTexts.length && general ? general : first;
		if (focus) {
			focus.focus();
		}
		this.announcer.say(generalTexts.length ? generalTexts.join(' ') : this.i18n.formErrors || '');
	}

	// State list: only the chosen country's states, and only for countries with states; same for the ID number.
	addressFields(box) {
		const country = box.querySelector('select[data-bs-store-country]');
		const state = box.querySelector('select[data-bs-store-state]');
		const dni = box.querySelector('input[data-bs-store-dni]');
		if (!country || !state) {
			return;
		}
		const withStates = (box.dataset.bsStoreWithStates || '').split(',');
		const withDni = (box.dataset.bsStoreWithDni || '').split(',');
		const update = () => {
			const name = country.selectedOptions[0] ? country.selectedOptions[0].textContent : '';
			let keep = false;
			state.querySelectorAll('optgroup').forEach((group) => {
				group.hidden = group.label !== name;
				group.disabled = group.hidden;
				keep = keep || (!group.hidden && Boolean(group.querySelector(`option[value="${CSS.escape(state.value)}"]`)));
			});
			if (!keep) {
				state.value = '0';
			}
			state.closest('.bs-store-field').hidden = !withStates.includes(country.value);
			if (dni) {
				dni.closest('.bs-store-field').hidden = !withDni.includes(country.value);
			}
		};
		country.addEventListener('change', update);
		update();
	}

	// "Use the same address for the invoice" hides the invoice part.
	sameAddress(box) {
		const invoice = box.form && box.form.querySelector('[data-bs-store-invoice]');
		if (!invoice) {
			return;
		}
		const update = () => {
			invoice.hidden = box.checked;
		};
		box.addEventListener('change', update);
		update();
	}
}
