/**
 * One checkbox that ticks or unticks a group of checkboxes, and follows them when they change one by one.
 */
export class SelectAll {
	/**
	 * @param {HTMLInputElement}   master Checkbox in the table head.
	 * @param {HTMLInputElement[]} boxes  Checkboxes of the rows.
	 */
	constructor(master, boxes) {
		this.master = master;
		this.boxes = boxes;
	}

	init() {
		this.master.addEventListener('change', () => {
			this.boxes.forEach((box) => {
				box.checked = this.master.checked;
			});
		});
		this.boxes.forEach((box) => box.addEventListener('change', () => this.sync()));
	}

	sync() {
		const ticked = this.boxes.filter((box) => box.checked).length;
		this.master.checked = ticked === this.boxes.length;
		this.master.indeterminate = ticked > 0 && ticked < this.boxes.length;
	}
}
