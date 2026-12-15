/**
 * Product details as tabs (WAI-ARIA tabs pattern): one tab per section, named by the section's heading.
 * Without JavaScript the sections stay one under the other.
 */
export default class Tabs {
	/**
	 * @param {HTMLElement} root Element with data-bs-store-tabs whose children are the sections.
	 */
	constructor(root) {
		this.root = root;
		this.sections = Array.from(root.querySelectorAll(':scope > .bs-store-section'));
		this.tabs = [];
	}

	init() {
		if (this.sections.length < 2) {
			return;
		}
		const list = document.createElement('div');
		list.className = 'bs-store-tabs__list';
		list.setAttribute('role', 'tablist');
		this.tabs = this.sections.map((section, index) => {
			const heading = section.querySelector('.bs-store-section__title');
			const base = heading && heading.id ? heading.id : 'bs-store-tab-' + index;
			const tab = document.createElement('button');
			tab.type = 'button';
			tab.className = 'bs-store-tabs__tab';
			tab.id = base + '-tab';
			tab.setAttribute('role', 'tab');
			tab.setAttribute('aria-controls', base + '-panel');
			tab.textContent = heading ? heading.textContent.trim() : String(index + 1);
			tab.addEventListener('click', () => this.select(index, false));
			tab.addEventListener('keydown', (event) => this.key(event, index));
			section.id = base + '-panel';
			section.setAttribute('role', 'tabpanel');
			section.setAttribute('aria-labelledby', tab.id);
			section.tabIndex = 0;
			list.append(tab);
			return tab;
		});
		this.root.prepend(list);
		this.root.classList.add('is-tabbed');
		this.select(0, false);
	}

	select(index, focus) {
		this.tabs.forEach((tab, i) => {
			const open = i === index;
			tab.setAttribute('aria-selected', String(open));
			tab.tabIndex = open ? 0 : -1;
			this.sections[i].hidden = !open;
		});
		if (focus) {
			this.tabs[index].focus();
		}
	}

	key(event, index) {
		const last = this.tabs.length - 1;
		const moves = { ArrowRight: index === last ? 0 : index + 1, ArrowLeft: index === 0 ? last : index - 1, Home: 0, End: last };
		if (!(event.key in moves)) {
			return;
		}
		event.preventDefault();
		this.select(moves[event.key], true);
	}
}
