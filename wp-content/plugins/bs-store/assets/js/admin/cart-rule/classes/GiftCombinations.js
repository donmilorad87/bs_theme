/**
 * Free gift of a cart rule: when another gift product is chosen in its picker, the combination list is filled with
 * that product's combinations (the bs_store_cart_rule_combinations AJAX action).
 */
export default class GiftCombinations {
	/**
	 * @param {HTMLElement} element Container with data-bs-store-gift-url / -nonce, the gift picker and the combination select.
	 */
	constructor(element) {
		this.element = element;
		this.chosen = element.querySelector('[data-bs-store-picker-chosen]');
		this.select = element.querySelector('[data-bs-store-gift-combinations]');
		this.product = this.current();
		this.request = 0;
	}

	init() {
		if (!this.chosen || !this.select) {
			window.console.error('[bs-store] Gift picker or combination list missing');
			return;
		}
		new MutationObserver(() => {
			const product = this.current();
			if (product !== this.product) {
				this.product = product;
				this.load(product);
			}
		}).observe(this.chosen, { childList: true });
	}

	/** Id of the chosen gift product, '' for none. */
	current() {
		const input = this.chosen ? this.chosen.querySelector('input[type="hidden"]') : null;
		return input ? input.value : '';
	}

	/**
	 * @param {string} product Product id, '' for none.
	 */
	async load(product) {
		const none = this.select.options[0];
		const request = ++this.request;
		let combinations = [];
		if (product !== '') {
			const url = new URL(this.element.dataset.bsStoreGiftUrl, window.location.href);
			url.searchParams.set('id_product', product);
			url.searchParams.set('nonce', this.element.dataset.bsStoreGiftNonce);
			try {
				const response = await fetch(url, { credentials: 'same-origin' });
				const body = await response.json();
				combinations = response.ok && body.success ? body.data : [];
			} catch (error) {
				window.console.error('[bs-store] Loading the gift combinations failed', error);
			}
		}
		if (request !== this.request) {
			return;
		}
		this.select.replaceChildren(
			none,
			...combinations.map((combination) => new Option(combination.name, String(combination.id)))
		);
	}
}
