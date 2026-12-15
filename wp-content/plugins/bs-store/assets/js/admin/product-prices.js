// Product editor, Prices tab: keeps "retail price with tax" in step with the price without tax, the tax rule and the eco-tax.
class BsStoreProductPrices {
	/**
	 * @param {HTMLElement} table Table with data-bs-store-tax-rates (tax rules group id => rate) and data-bs-store-ecotax-rate.
	 */
	constructor(table) {
		this.rates = JSON.parse(table.dataset.bsStoreTaxRates || '{}');
		this.ecotaxRate = Number(table.dataset.bsStoreEcotaxRate || 0);
		this.excl = table.querySelector('[name="price"]');
		this.incl = table.querySelector('[name="price_incl"]');
		this.tax = table.querySelector('[name="id_tax_rules_group"]');
		this.ecotax = table.querySelector('[name="ecotax"]');
	}

	/** Wires the inputs and fills in the price with tax once. */
	start() {
		if (!this.excl || !this.incl || !this.tax) {
			return;
		}
		[this.excl, this.tax, this.ecotax].forEach((field) => field?.addEventListener('input', () => this.fromExcl()));
		this.incl.addEventListener('input', () => this.fromIncl());
		this.fromExcl();
	}

	/** Tax rate of the chosen tax rule, as a factor. */
	factor() {
		return 1 + Number(this.rates[this.tax.value] || 0) / 100;
	}

	/** Eco-tax with its own tax. */
	ecotaxIncl() {
		return this.ecotax ? BsStoreProductPrices.number(this.ecotax.value) * (1 + this.ecotaxRate / 100) : 0;
	}

	fromExcl() {
		this.incl.value = (BsStoreProductPrices.number(this.excl.value) * this.factor() + this.ecotaxIncl()).toFixed(2);
	}

	fromIncl() {
		const excl = (BsStoreProductPrices.number(this.incl.value) - this.ecotaxIncl()) / this.factor();
		this.excl.value = Math.max(0, excl).toFixed(6).replace(/\.?0+$/, '');
	}

	/**
	 * A typed number; a decimal comma is accepted, anything else counts as 0.
	 *
	 * @param {string} value Typed text.
	 */
	static number(value) {
		const parsed = Number(String(value).replace(',', '.'));
		return Number.isFinite(parsed) ? parsed : 0;
	}
}

document.querySelectorAll('[data-bs-store-prices]').forEach((table) => new BsStoreProductPrices(table).start());
