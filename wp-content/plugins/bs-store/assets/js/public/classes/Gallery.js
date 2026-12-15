// Product images: thumbnails switch the large image; a combination with its own images shows only those.
export default class Gallery {
	constructor(gallery, product) {
		this.gallery = gallery;
		this.product = product;
	}

	init() {
		this.gallery.addEventListener('click', (event) => {
			const thumb = event.target.closest('[data-bs-store-thumb]');
			if (thumb) {
				this.show(thumb.dataset.bsStoreThumb);
			}
		});
		this.product.addEventListener('bs-store:images', (event) => this.limit(event.detail.map(String)));
	}

	show(id) {
		this.gallery.querySelectorAll('[data-bs-store-image]').forEach((figure) => {
			figure.hidden = figure.dataset.bsStoreImage !== id;
		});
		this.gallery.querySelectorAll('[data-bs-store-thumb]').forEach((thumb) => {
			thumb.setAttribute('aria-pressed', thumb.dataset.bsStoreThumb === id ? 'true' : 'false');
		});
	}

	limit(ids) {
		const items = [...this.gallery.querySelectorAll('[data-bs-store-thumb-item]')];
		const all = [...this.gallery.querySelectorAll('[data-bs-store-image]')].map((figure) => figure.dataset.bsStoreImage);
		const shown = ids.filter((id) => all.includes(id));
		const visible = shown.length ? shown : all;
		items.forEach((item) => {
			item.hidden = !visible.includes(item.dataset.bsStoreThumbItem);
		});
		if (visible.length) {
			this.show(visible[0]);
		}
	}
}
