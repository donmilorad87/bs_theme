/**
 * Images tab: adds images from the media library, removes rows, orders them by dragging (the position numbers follow)
 * and keeps one cover ticked.
 */
export default class ProductImages {
	/**
	 * @param {HTMLTableElement} table Image table; its <template> sits right after it.
	 */
	constructor(table) {
		this.table = table;
		this.rows = table.querySelector('[data-bs-store-images-rows]');
		this.template = table.parentElement.querySelector('[data-bs-store-images-template]');
		this.addButton = table.parentElement.querySelector('[data-bs-store-images-add]');
		this.dragged = null;
		this.counter = 0;
	}

	init() {
		this.addButton.addEventListener('click', () => this.choose());
		this.rows.addEventListener('click', (event) => {
			const remove = event.target.closest('[data-bs-store-image-remove]');
			if (remove) {
				remove.closest('[data-bs-store-image]').remove();
				this.renumber();
				this.addButton.focus();
			}
		});
		this.rows.addEventListener('dragstart', (event) => {
			this.dragged = event.target.closest('[data-bs-store-image]');
			event.dataTransfer.effectAllowed = 'move';
		});
		this.rows.addEventListener('dragover', (event) => {
			const over = event.target.closest('[data-bs-store-image]');
			if (!this.dragged || !over || over === this.dragged) {
				return;
			}
			event.preventDefault();
			const box = over.getBoundingClientRect();
			over.parentElement.insertBefore(this.dragged, event.clientY > box.top + box.height / 2 ? over.nextSibling : over);
		});
		this.rows.addEventListener('dragend', () => {
			this.dragged = null;
			this.renumber();
		});
	}

	/** Opens the media library to pick several images. */
	choose() {
		const frame = window.wp.media({ multiple: true, library: { type: 'image' } });
		frame.on('select', () => {
			frame
				.state()
				.get('selection')
				.toJSON()
				.forEach((file) => this.add(file));
			this.renumber();
		});
		frame.open();
	}

	/**
	 * Appends a row for a media-library image.
	 *
	 * @param {{id:number,url:string,alt:string,sizes?:{thumbnail?:{url:string}}}} file Attachment.
	 */
	add(file) {
		const key = `n${Date.now()}${this.counter++}`;
		const row = this.template.content.firstElementChild.cloneNode(true);
		row.querySelectorAll('[name]').forEach((input) => {
			input.name = input.name.replace('__key__', key);
			if (input.type === 'radio') {
				input.value = key;
			}
		});
		row.querySelector('[data-bs-store-image-file]').value = String(file.id);
		const image = document.createElement('img');
		image.src = file.sizes && file.sizes.thumbnail ? file.sizes.thumbnail.url : file.url;
		image.alt = file.alt || '';
		image.width = 80;
		row.querySelector('[data-bs-store-image-preview]').replaceChildren(image);
		this.rows.append(row);
	}

	/** Positions 1…n in table order; the first image becomes the cover when none is ticked. */
	renumber() {
		const rows = [...this.rows.querySelectorAll('[data-bs-store-image]')];
		rows.forEach((row, index) => {
			row.querySelector('[data-bs-store-image-position]').value = String(index + 1);
		});
		if (rows.length > 0 && !this.rows.querySelector('input[type="radio"]:checked')) {
			rows[0].querySelector('input[type="radio"]').checked = true;
		}
	}
}
