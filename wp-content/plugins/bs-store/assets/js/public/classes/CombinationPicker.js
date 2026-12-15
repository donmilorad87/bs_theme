// Product page: the combination selectors update price, reference, availability, images and the add-to-cart form.
// The combinations come from the page's JSON block [data-bs-store-combinations].

// Combination whose attribute values are exactly the selected ones, or null.
export function findCombination(combinations, selected) {
	const wanted = [...new Set(selected)].sort((a, b) => a - b).join(',');
	return combinations.find((item) => [...item.attributes].sort((a, b) => a - b).join(',') === wanted) || null;
}

export default class CombinationPicker {
	constructor(product, i18n) {
		this.product = product;
		this.i18n = i18n;
		this.data = JSON.parse(product.querySelector('[data-bs-store-combinations]').textContent);
	}

	init() {
		this.product.addEventListener('change', (event) => {
			if (event.target.matches('[data-bs-store-group]')) {
				this.update();
			}
		});
		const fromHash = /(?:^#|&)ipa=(\d+)/.exec(window.location.hash);
		const chosen = fromHash && this.data.combinations.find((item) => item.id === Number(fromHash[1]));
		if (chosen) {
			this.select(chosen.attributes);
		}
		this.update();
	}

	selected() {
		const values = [];
		this.product.querySelectorAll('select[data-bs-store-group]').forEach((select) => values.push(Number(select.value)));
		this.product.querySelectorAll('input[data-bs-store-group]:checked').forEach((input) => values.push(Number(input.value)));
		return values;
	}

	select(attributes) {
		this.product.querySelectorAll('[data-bs-store-group]').forEach((field) => {
			if (field.tagName === 'SELECT') {
				const match = [...field.options].find((option) => attributes.includes(Number(option.value)));
				if (match) {
					field.value = match.value;
				}
			} else {
				field.checked = attributes.includes(Number(field.value));
			}
		});
	}

	update() {
		const combination = findCombination(this.data.combinations, this.selected());
		this.setText('[data-bs-store-reference]', combination ? combination.reference : '');
		this.setPrice(combination);
		this.setAvailability(combination);
		this.setForm(combination);
		this.product.dispatchEvent(new CustomEvent('bs-store:images', { detail: combination ? combination.images : [] }));
	}

	setPrice(combination) {
		if (!combination || !combination.price) {
			return;
		}
		this.setText('[data-bs-store-price]', combination.price);
		this.setText('[data-bs-store-old-price]', combination.old_price);
		this.toggle('[data-bs-store-old-price-wrap]', combination.old_price !== '');
		this.setText('[data-bs-store-reduction]', combination.reduction);
		this.toggle('[data-bs-store-reduction]', combination.reduction !== '');
	}

	setAvailability(combination) {
		const element = this.product.querySelector('[data-bs-store-availability]');
		if (!element) {
			return;
		}
		const state = combination ? combination.availability.state : 'unavailable';
		const text = combination ? combination.availability.text : this.i18n.unavailable;
		element.className = `bs-store-availability bs-store-availability--${state}`;
		element.textContent = text;
		element.hidden = text === '';
	}

	setForm(combination) {
		const form = this.product.querySelector('[data-bs-store-add]');
		if (!form) {
			return;
		}
		form.querySelector('[data-bs-store-ipa]').value = combination ? String(combination.id) : '0';
		const quantity = form.querySelector('[data-bs-store-quantity]');
		if (combination && quantity) {
			quantity.min = String(combination.minimal_quantity);
			if (Number(quantity.value) < combination.minimal_quantity) {
				quantity.value = String(combination.minimal_quantity);
			}
		}
		const button = form.querySelector('[data-bs-store-add-button]');
		// A product that needs personalisation stays disabled whatever is chosen.
		if (button.dataset.bsStoreLocked === undefined) {
			button.dataset.bsStoreLocked = button.disabled ? '1' : '0';
		}
		button.disabled = button.dataset.bsStoreLocked === '1' || !combination || !combination.availability.orderable;
	}

	setText(selector, text) {
		const element = this.product.querySelector(selector);
		if (element) {
			element.textContent = text;
		}
	}

	toggle(selector, visible) {
		const element = this.product.querySelector(selector);
		if (element) {
			element.hidden = !visible;
		}
	}
}
