/**
 * The "Pages" table of the edit form: adds and removes rows and keeps their
 * letters (A, B, C ...) and field names in order.
 */
const MIN_ROWS = 2;

export class VariantList {
	/**
	 * @param {HTMLElement} form The edit form (holds the table, the row template and the "Add page" button).
	 */
	constructor(form) {
		this.table = form.querySelector('.bs-abcx-variants');
		this.rows = form.querySelector('.bs-abcx-variants__rows');
		this.template = form.querySelector('.bs-abcx-variants__template');
		this.addButton = form.querySelector('.bs-abcx-variants__add');
		this.max = Number(this.table.dataset.max) || 26;
	}

	init() {
		this.addButton.addEventListener('click', () => this.add());
		this.rows.addEventListener('click', (event) => {
			const button = event.target instanceof Element ? event.target.closest('.bs-abcx-variants__remove') : null;
			if (button) {
				this.remove(button.closest('.bs-abcx-variants__row'));
			}
		});
		this.renumber();
	}

	count() {
		return this.rows.children.length;
	}

	add() {
		if (this.count() >= this.max) {
			return;
		}
		this.rows.append(this.template.content.cloneNode(true));
		this.renumber();
		this.rows.lastElementChild.querySelector('select').focus();
	}

	remove(row) {
		if (row && this.count() > MIN_ROWS) {
			row.remove();
			this.renumber();
		}
	}

	/** Letters, field names and ids follow the row's position; the buttons follow the limits. */
	renumber() {
		[...this.rows.children].forEach((row, index) => {
			row.querySelector('.bs-abcx-variants__label').textContent = String.fromCharCode(65 + index);
			row.querySelectorAll('[name]').forEach((field) => {
				field.name = field.name.replace(/\[variants\]\[[^\]]*\]/, `[variants][${index}]`);
			});
			row.querySelector('select').id = `bs-abcx-page-${index}`;
			row.querySelector('.bs-abcx-variants__remove').disabled = this.count() <= MIN_ROWS;
		});
		this.addButton.disabled = this.count() >= this.max;
	}
}
