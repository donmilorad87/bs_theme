// Carrier editor: adds and removes range columns of the zones × ranges price grid.
class BsStoreCarrierRanges {
	/**
	 * @param {HTMLTableElement} table Grid with one [data-bs-store-range] cell per range in every row.
	 */
	constructor(table) {
		this.table = table;
	}

	/** Copies the last column, empty, to the end of every row. */
	add() {
		for (const row of this.table.rows) {
			const cells = row.querySelectorAll('[data-bs-store-range]');
			const copy = cells[cells.length - 1].cloneNode(true);
			copy.querySelectorAll('input').forEach((input) => {
				input.value = '';
			});
			row.append(copy);
		}
		this.table.querySelector('thead [data-bs-store-range]:last-child input')?.focus();
	}

	/**
	 * Removes a column; the last one left is only emptied, so the grid keeps its inputs.
	 *
	 * @param {Element} cell Header cell of the column.
	 */
	remove(cell) {
		const index = [...cell.parentElement.querySelectorAll('[data-bs-store-range]')].indexOf(cell);
		const single = cell.parentElement.querySelectorAll('[data-bs-store-range]').length === 1;
		for (const row of this.table.rows) {
			const target = row.querySelectorAll('[data-bs-store-range]')[index];
			if (single) {
				target.querySelectorAll('input').forEach((input) => {
					input.value = '';
				});
			} else {
				target.remove();
			}
		}
	}
}

document.addEventListener('click', (event) => {
	const target = event.target instanceof Element ? event.target : null;
	const table = document.querySelector('[data-bs-store-ranges]');
	if (!target || !table) {
		return;
	}
	const grid = new BsStoreCarrierRanges(table);
	if (target.closest('[data-bs-store-range-add]')) {
		grid.add();
	} else if (target.closest('[data-bs-store-range-remove]')) {
		grid.remove(target.closest('[data-bs-store-range]'));
	}
});
