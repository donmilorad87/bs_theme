/**
 * Store search box (Preferences → Search). Both features read the store's own results page for the words typed
 * (server-rendered, so the search rules, prices and visibility are the same as after pressing Search):
 * - suggestions while typing (BS_SEARCH_AJAX): its first products under the box, as a WAI-ARIA combobox with a list
 *   box (arrow keys move, Enter opens the product, Escape closes);
 * - instant results (BS_INSTANT_SEARCH): on the results page itself, its product list is swapped in as the visitor types.
 * Without JavaScript the box is a plain form that opens the results page.
 */
export default class StoreSearch {
	/** Parts of a results page that instant results replace: the classic list, or the store blocks of the page. */
	static REGIONS = '.bs-store-listing--search, [class*="wp-block-bs-store-store-"]';

	/** Most suggestions shown. */
	static MAX = 10;

	/**
	 * @param {HTMLFormElement} form   The .bs-store-search form.
	 * @param {{search:{ajax:boolean,instant:boolean,minLength:number},i18n:Object}} config Store settings.
	 * @param {Window} win Window (fetch, location, history, timers).
	 */
	constructor(form, config, win = window) {
		this.form = form;
		this.input = form.querySelector('input[name="s"]');
		this.settings = config.search || {};
		this.i18n = config.i18n || {};
		this.win = win;
		this.timer = 0;
		this.request = 0;
		this.list = null;
		this.active = -1;
	}

	init() {
		if (!this.input || (!this.settings.ajax && !this.instant())) {
			return;
		}
		if (this.settings.ajax) {
			this.buildList();
		}
		this.input.addEventListener('input', () => this.schedule());
		this.input.addEventListener('keydown', (event) => this.key(event));
		this.input.addEventListener('blur', () => this.win.setTimeout(() => this.close(), 150));
	}

	/** Whether instant results apply: switched on, and this page is the results page the form opens. */
	instant() {
		const page = new URL(this.win.location.href);
		return Boolean(this.settings.instant) && this.url('').pathname === page.pathname;
	}

	/**
	 * @param {string} words Words searched.
	 * @returns {URL} Address of the results page.
	 */
	url(words) {
		const url = new URL(this.form.getAttribute('action') || '', this.win.location.href);
		url.searchParams.set('s', words);
		return url;
	}

	buildList() {
		this.list = document.createElement('ul');
		this.list.id = (this.input.id || 'bs-store-search') + '-suggestions';
		this.list.className = 'bs-store-search__suggestions';
		this.list.setAttribute('role', 'listbox');
		this.list.setAttribute('aria-label', this.i18n.suggestions || '');
		this.list.hidden = true;
		this.form.classList.add('has-suggestions');
		this.form.append(this.list);
		this.input.setAttribute('role', 'combobox');
		this.input.setAttribute('aria-autocomplete', 'list');
		this.input.setAttribute('aria-controls', this.list.id);
		this.input.setAttribute('aria-expanded', 'false');
		this.input.setAttribute('autocomplete', 'off');
	}

	schedule() {
		this.win.clearTimeout(this.timer);
		this.timer = this.win.setTimeout(() => this.run(), 250);
	}

	run() {
		const words = this.input.value.trim();
		const request = ++this.request;
		if (words.length < Math.max(2, this.settings.minLength || 3)) {
			this.close();
			return Promise.resolve();
		}
		const url = this.url(words);
		return this.win
			.fetch(url.toString(), { credentials: 'same-origin' })
			.then((response) => (response.ok ? response.text() : Promise.reject(new Error(String(response.status)))))
			.then((html) => {
				if (request !== this.request) {
					return;
				}
				const page = new DOMParser().parseFromString(html, 'text/html');
				if (this.list) {
					this.show(StoreSearch.cards(page));
				}
				if (this.instant()) {
					this.replaceResults(page, url);
				}
			})
			.catch(() => this.close());
	}

	/**
	 * @param {Document} page Results page.
	 * @returns {Array<{name:string,url:string,price:string}>}
	 */
	static cards(page) {
		return Array.from(page.querySelectorAll('.bs-store-card'))
			.slice(0, StoreSearch.MAX)
			.map((card) => {
				const link = card.querySelector('.bs-store-card__name a');
				const price = card.querySelector('.bs-store-price__current');
				return { name: link ? link.textContent.trim() : '', url: link ? link.href : '', price: price ? price.textContent.trim() : '' };
			})
			.filter((item) => item.url !== '');
	}

	/** Top-level result regions of a page, leaving out any that holds a search box. */
	static regions(root) {
		return Array.from(root.querySelectorAll(StoreSearch.REGIONS)).filter(
			(region) => !region.parentElement.closest(StoreSearch.REGIONS) && !region.querySelector('form.bs-store-search')
		);
	}

	replaceResults(page, url) {
		const fresh = StoreSearch.regions(page);
		const current = StoreSearch.regions(document);
		if (fresh.length === 0 || fresh.length !== current.length) {
			return;
		}
		current.forEach((region, index) => region.replaceWith(document.importNode(fresh[index], true)));
		this.win.history.replaceState(null, '', url.toString());
	}

	/**
	 * @param {Array<{name:string,url:string,price:string}>} items Suggestions.
	 */
	show(items) {
		this.list.replaceChildren();
		this.active = -1;
		items.forEach((item, index) => {
			const option = document.createElement('li');
			option.id = this.list.id + '-' + index;
			option.className = 'bs-store-search__suggestion';
			option.setAttribute('role', 'option');
			option.setAttribute('aria-selected', 'false');
			const link = document.createElement('a');
			link.href = item.url;
			link.tabIndex = -1;
			link.textContent = item.name;
			const price = document.createElement('span');
			price.className = 'bs-store-search__price';
			price.textContent = item.price;
			link.append(price);
			option.append(link);
			// Keeps the focus in the box so the blur does not close the list before the click lands.
			option.addEventListener('mousedown', (event) => event.preventDefault());
			this.list.append(option);
		});
		if (items.length === 0) {
			const none = document.createElement('li');
			none.className = 'bs-store-search__none';
			none.textContent = this.i18n.noSuggestions || '';
			this.list.append(none);
		}
		this.list.hidden = false;
		this.input.setAttribute('aria-expanded', 'true');
	}

	close() {
		if (!this.list) {
			return;
		}
		this.list.hidden = true;
		this.active = -1;
		this.input.setAttribute('aria-expanded', 'false');
		this.input.removeAttribute('aria-activedescendant');
	}

	key(event) {
		const options = this.list && !this.list.hidden ? Array.from(this.list.querySelectorAll('[role="option"]')) : [];
		if (event.key === 'Escape') {
			this.close();
			return;
		}
		if (options.length === 0) {
			return;
		}
		if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
			event.preventDefault();
			const step = event.key === 'ArrowDown' ? 1 : -1;
			// Up from the box goes to the last suggestion; both ends wrap around.
			this.active = this.active < 0 && step < 0 ? options.length - 1 : (this.active + step + options.length) % options.length;
			options.forEach((option, index) => option.setAttribute('aria-selected', String(index === this.active)));
			this.input.setAttribute('aria-activedescendant', options[this.active].id);
		} else if (event.key === 'Enter' && this.active >= 0) {
			event.preventDefault();
			this.win.location.assign(options[this.active].querySelector('a').href);
		}
	}
}
