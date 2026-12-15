/**
 * Tabs of the product editor: one panel shown at a time, the open tab kept in the address (#slug) and in the
 * form's "tab" field, arrow keys between tabs, tabs of another product type hidden, refused fields marked.
 */
export default class ProductTabs {
	/**
	 * @param {HTMLFormElement} form Editor form.
	 */
	constructor(form) {
		this.form = form;
		this.links = [...form.querySelectorAll('[data-bs-store-tab]')];
		this.field = form.querySelector('[data-bs-store-current-tab]');
		this.type = form.querySelector('[name="type_product"]');
	}

	init() {
		this.markInvalid();
		this.applyType();
		this.links.forEach((link) => {
			link.addEventListener('click', (event) => {
				event.preventDefault();
				this.show(link.dataset.bsStoreTab, true);
			});
			link.addEventListener('keydown', (event) => this.onKey(event, link));
		});
		this.type?.addEventListener('change', () => this.applyType());
		const wanted = window.location.hash.slice(1);
		this.show(this.usable(wanted) ? wanted : this.links[0]?.dataset.bsStoreTab, false);
	}

	/**
	 * Whether a tab can be opened (exists, not waiting for the first save, not hidden by the product type).
	 *
	 * @param {string} slug Tab slug.
	 */
	usable(slug) {
		const link = this.links.find((item) => item.dataset.bsStoreTab === slug);
		return Boolean(link) && link.getAttribute('aria-disabled') !== 'true' && !link.parentElement.hidden;
	}

	/**
	 * @param {string}  slug  Tab slug.
	 * @param {boolean} focus Whether the tab gets the focus.
	 */
	show(slug, focus) {
		if (!this.usable(slug)) {
			return;
		}
		this.links.forEach((link) => {
			const current = link.dataset.bsStoreTab === slug;
			link.setAttribute('aria-selected', String(current));
			link.tabIndex = current ? 0 : -1;
			document.getElementById(link.getAttribute('aria-controls')).hidden = !current;
			if (current && focus) {
				link.focus();
			}
		});
		this.field.value = slug;
		window.history.replaceState(null, '', `#${slug}`);
	}

	/**
	 * Up / down (and left / right) arrows, Home and End move between the usable tabs.
	 *
	 * @param {KeyboardEvent}     event Key event.
	 * @param {HTMLAnchorElement} link  Focused tab.
	 */
	onKey(event, link) {
		const usable = this.links.filter((item) => this.usable(item.dataset.bsStoreTab));
		const index = usable.indexOf(link);
		const moves = { ArrowDown: index + 1, ArrowRight: index + 1, ArrowUp: index - 1, ArrowLeft: index - 1, Home: 0, End: usable.length - 1 };
		if (!(event.key in moves) || usable.length === 0) {
			return;
		}
		event.preventDefault();
		const target = usable[(moves[event.key] + usable.length) % usable.length];
		this.show(target.dataset.bsStoreTab, true);
	}

	/** Hides the tabs of the other product types (Pack, Virtual product) and leaves a hidden tab that was open. */
	applyType() {
		const type = this.type ? this.type.value : '';
		let leave = false;
		this.links.forEach((link) => {
			const panel = document.getElementById(link.getAttribute('aria-controls'));
			const only = panel.querySelector('[data-bs-store-only-type]');
			const hide = Boolean(only) && only.dataset.bsStoreOnlyType !== type;
			link.parentElement.hidden = hide;
			leave = leave || (hide && link.getAttribute('aria-selected') === 'true');
		});
		if (leave) {
			this.show(this.links[0].dataset.bsStoreTab, false);
		}
	}

	/** Marks the fields the server refused (data-bs-store-invalid on each panel lists their names). */
	markInvalid() {
		this.form.querySelectorAll('[data-bs-store-panel]').forEach((panel) => {
			let names = [];
			try {
				names = JSON.parse(panel.dataset.bsStoreInvalid || '[]');
			} catch (error) {
				window.console.error('[bs-store] Unreadable list of refused fields', error);
			}
			names.forEach((name) => {
				panel.querySelectorAll('[name]').forEach((input) => {
					if (input.name === name || input.name.startsWith(`${name}[`)) {
						input.setAttribute('aria-invalid', 'true');
					}
				});
			});
		});
	}
}
