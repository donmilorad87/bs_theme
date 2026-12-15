/**
 * Product picker: a search box (the bs_store_product_search AJAX action) with a list of results, and the chosen
 * products, each a copy of the picker's <template> holding a hidden input with the product id.
 */
export default class ProductPicker {
	/**
	 * @param {HTMLElement} element Container with data-bs-store-picker-url / -nonce / -single / -exclude.
	 */
	constructor(element) {
		this.element = element;
		this.search = element.querySelector('[data-bs-store-picker-search]');
		this.results = element.querySelector('[data-bs-store-picker-results]');
		this.chosen = element.querySelector('[data-bs-store-picker-chosen]');
		this.template = element.querySelector('[data-bs-store-picker-template]');
		this.single = element.dataset.bsStorePickerSingle === '1';
		this.timer = 0;
		this.request = 0;
		this.active = -1;
		this.found = [];
	}

	init() {
		this.search.addEventListener('input', () => {
			window.clearTimeout(this.timer);
			this.timer = window.setTimeout(() => this.find(), 250);
		});
		this.search.addEventListener('keydown', (event) => this.onKey(event));
		this.search.addEventListener('blur', () => window.setTimeout(() => this.close(), 200));
		this.results.addEventListener('mousedown', (event) => {
			const option = event.target.closest('[role="option"]');
			if (option) {
				event.preventDefault();
				this.choose(Number(option.dataset.index));
			}
		});
		this.chosen.addEventListener('click', (event) => {
			const remove = event.target.closest('[data-bs-store-picker-remove]');
			if (remove) {
				remove.closest('[data-bs-store-picker-item]').remove();
				this.search.focus();
			}
		});
	}

	/** Ids already chosen plus the product being edited. */
	excluded() {
		const ids = [...this.chosen.querySelectorAll('input[type="hidden"]')].map((input) => input.value);
		return [...ids, this.element.dataset.bsStorePickerExclude].filter((id) => id && id !== '0');
	}

	async find() {
		const term = this.search.value.trim();
		if (term.length < 2 && !/^\d+$/.test(term)) {
			this.close();
			return;
		}
		const url = new URL(this.element.dataset.bsStorePickerUrl, window.location.href);
		url.searchParams.set('q', term);
		url.searchParams.set('nonce', this.element.dataset.bsStorePickerNonce);
		this.excluded().forEach((id) => url.searchParams.append('exclude[]', id));
		const request = ++this.request;
		try {
			const response = await fetch(url, { credentials: 'same-origin' });
			const body = await response.json();
			if (request === this.request) {
				this.show(response.ok && body.success ? body.data : []);
			}
		} catch (error) {
			window.console.error('[bs-store] Product search failed', error);
			this.show([]);
		}
	}

	/**
	 * @param {Array<{id:number,name:string,reference:string}>} products Search results.
	 */
	show(products) {
		this.found = products;
		this.active = -1;
		this.results.replaceChildren(
			...products.map((product, index) => {
				const option = document.createElement('li');
				option.id = `${this.results.id}-${index}`;
				option.setAttribute('role', 'option');
				option.dataset.index = String(index);
				option.textContent = ProductPicker.label(product);
				return option;
			})
		);
		if (products.length === 0 && this.search.value.trim() !== '') {
			const empty = document.createElement('li');
			empty.textContent = this.element.dataset.bsStorePickerEmpty || '—';
			this.results.append(empty);
		}
		this.results.hidden = false;
		this.search.setAttribute('aria-expanded', 'true');
		this.search.removeAttribute('aria-activedescendant');
	}

	close() {
		this.results.hidden = true;
		this.search.setAttribute('aria-expanded', 'false');
		this.search.removeAttribute('aria-activedescendant');
	}

	/**
	 * Arrows move through the results, Enter chooses (and never submits the form), Escape closes.
	 *
	 * @param {KeyboardEvent} event Key event.
	 */
	onKey(event) {
		if (event.key === 'Enter') {
			event.preventDefault();
			this.choose(this.active);
		} else if (event.key === 'Escape') {
			this.close();
		} else if ((event.key === 'ArrowDown' || event.key === 'ArrowUp') && this.found.length > 0) {
			event.preventDefault();
			const step = event.key === 'ArrowDown' ? 1 : -1;
			this.active = (this.active + step + this.found.length) % this.found.length;
			this.results.querySelectorAll('[role="option"]').forEach((option, index) => {
				option.setAttribute('aria-selected', String(index === this.active));
			});
			this.search.setAttribute('aria-activedescendant', `${this.results.id}-${this.active}`);
		}
	}

	/**
	 * Adds a search result to the chosen products.
	 *
	 * @param {number} index Index in the results.
	 */
	choose(index) {
		const product = this.found[index];
		if (!product) {
			return;
		}
		if (this.single) {
			this.chosen.replaceChildren();
		}
		const item = this.template.content.firstElementChild.cloneNode(true);
		item.querySelector('input[type="hidden"]').value = String(product.id);
		item.querySelector('[data-bs-store-picker-label]').textContent = ProductPicker.label(product);
		this.chosen.append(item);
		this.search.value = '';
		this.close();
	}

	/**
	 * @param {{name:string,reference:string}} product Product.
	 */
	static label(product) {
		return product.reference ? `${product.name} (${product.reference})` : product.name;
	}
}
