/**
 * Hides the pages whose title does not contain what is typed in the search field.
 * Ticked pages always stay visible, so a choice is never hidden from view.
 */
export class PageFilter {
	/**
	 * @param {HTMLInputElement} search Search field.
	 * @param {HTMLElement[]}    items  List items, each with a checkbox and a title.
	 */
	constructor(search, items) {
		this.search = search;
		this.items = items;
	}

	init() {
		this.search.addEventListener('input', () => this.apply());
	}

	apply() {
		const wanted = this.search.value.trim().toLowerCase();
		this.items.forEach((item) => {
			const ticked = item.querySelector('input[type="checkbox"]').checked;
			item.hidden = wanted !== '' && !ticked && !item.textContent.toLowerCase().includes(wanted);
		});
	}
}
