/**
 * Draws the menu tree on the admin page and turns clicks, typing and drags
 * into TreeStore changes. Nothing reaches the server until "Save menu".
 */
const SEARCH_DELAY_MS = 250;

export class Builder {
	/**
	 * @param {HTMLElement} root   .bs-mega-menu-builder
	 * @param {Object}      store  TreeStore
	 * @param {Object}      client AjaxClient
	 * @param {Function}    createStore Builds a TreeStore from a saved tree (used after saving).
	 */
	constructor(root, store, client, createStore) {
		this.root = root;
		this.store = store;
		this.client = client;
		this.createStore = createStore;
		this.strings = JSON.parse(root.dataset.strings || '{}');
		this.icons = JSON.parse(root.dataset.icons || '{}');
		this.maxItems = Number(root.dataset.maxItems) || 300;
		this.tree = root.querySelector('.bs-mega-menu-builder__tree');
		this.empty = root.querySelector('.bs-mega-menu-builder__empty');
		this.status = root.querySelector('.bs-mega-menu-builder__status');
		this.saveButton = root.querySelector('.bs-mega-menu-builder__save');
		this.suggestions = root.querySelector('datalist');
		this.dirty = false;
		this.draggedKey = null;
		this.searchTimer = 0;
	}

	init() {
		this.root.querySelector('.bs-mega-menu-builder__add-category').addEventListener('click', () => this.add(null, 'category'));
		this.saveButton.addEventListener('click', () => this.save());
		this.tree.addEventListener('click', (event) => this.onClick(event));
		this.tree.addEventListener('input', (event) => this.onInput(event));
		this.tree.addEventListener('dragstart', (event) => this.onDragStart(event));
		this.tree.addEventListener('dragover', (event) => this.onDragOver(event));
		this.tree.addEventListener('drop', (event) => this.onDrop(event));
		this.tree.addEventListener('dragend', () => this.clearDrag());
		window.addEventListener('beforeunload', (event) => {
			if (this.dirty) {
				event.preventDefault();
			}
		});
		this.render();
	}

	// ---- drawing -------------------------------------------------------

	render() {
		this.tree.replaceChildren(...this.store.roots.map((node) => this.item(node)));
		this.empty.hidden = this.store.roots.length > 0;
	}

	el(tag, className, props = {}) {
		const element = document.createElement(tag);
		element.className = className;
		Object.assign(element, props);
		return element;
	}

	button(action, text, className = 'button button-small') {
		const button = this.el('button', `${className} bs-mega-menu-builder__${action}`, { type: 'button', textContent: text });
		button.dataset.action = action;
		return button;
	}

	field(node, name, extraClass = '') {
		const input = this.el('input', `bs-mega-menu-builder__field bs-mega-menu-builder__field--${name} ${extraClass}`.trim(), { type: 'text', value: node[name] });
		input.dataset.field = name;
		input.placeholder = this.strings[name] || name;
		input.setAttribute('aria-label', this.strings[name] || name);
		return input;
	}

	iconSelect(node) {
		const select = this.el('select', 'bs-mega-menu-builder__field bs-mega-menu-builder__field--icon');
		select.dataset.field = 'icon';
		select.setAttribute('aria-label', this.strings.icon || 'Icon');
		select.append(new Option(this.strings.noIcon || '', ''), ...Object.entries(this.icons).map(([value, label]) => new Option(label, value)));
		select.value = node.icon;
		return select;
	}

	item(node) {
		const item = this.el('li', `bs-mega-menu-builder__item bs-mega-menu-builder__item--${node.type}`);
		item.dataset.key = node.key;

		const handle = this.el('span', 'bs-mega-menu-builder__handle dashicons dashicons-move', { draggable: true, title: this.strings.drag || '' });
		const row = this.el('div', 'bs-mega-menu-builder__row');
		row.append(handle, this.el('span', 'bs-mega-menu-builder__type', { textContent: this.strings[node.type] || node.type }), this.field(node, 'label'));
		if (node.type !== 'group') {
			const url = this.field(node, 'url');
			url.setAttribute('list', this.suggestions.id);
			row.append(url, this.field(node, 'badge'));
		}
		if (node.type === 'category') {
			row.append(this.iconSelect(node), this.field(node, 'viewAll'));
		}

		const actions = this.el('span', 'bs-mega-menu-builder__actions');
		if (node.type === 'category') {
			actions.append(this.button('add-group', this.strings.addGroup));
		}
		if (node.type !== 'link') {
			actions.append(this.button('add-link', this.strings.addLink));
		}
		const up = this.button('up', '↑');
		const down = this.button('down', '↓');
		const remove = this.button('remove', '×', 'button button-small button-link-delete');
		up.setAttribute('aria-label', this.strings.moveUp || 'Up');
		down.setAttribute('aria-label', this.strings.moveDown || 'Down');
		remove.setAttribute('aria-label', this.strings.remove || 'Delete');
		actions.append(up, down, remove);
		row.append(actions);
		item.append(row);

		if (node.type !== 'link') {
			const children = this.el('ul', 'bs-mega-menu-builder__children');
			children.append(...node.children.map((child) => this.item(child)));
			item.append(children);
		}
		return item;
	}

	say(text, isError = false) {
		this.status.textContent = text || '';
		this.status.classList.toggle('bs-mega-menu-builder__status--error', isError);
	}

	changed(text) {
		this.dirty = true;
		this.say(text || this.strings.unsaved);
	}

	keyOf(target) {
		const item = target instanceof Element ? target.closest('.bs-mega-menu-builder__item') : null;
		return item ? item.dataset.key : null;
	}

	// ---- editing -------------------------------------------------------

	add(parentKey, type) {
		if (this.store.count() >= this.maxItems) {
			this.say(this.strings.tooMany, true);
			return;
		}
		const node = this.store.add(parentKey, type);
		if (!node) {
			return;
		}
		this.render();
		this.changed();
		this.tree.querySelector(`[data-key="${node.key}"] .bs-mega-menu-builder__field--label`).focus();
	}

	onClick(event) {
		const button = event.target instanceof Element ? event.target.closest('button[data-action]') : null;
		const key = this.keyOf(event.target);
		if (!button || !key) {
			return;
		}
		const action = button.dataset.action;
		if (action === 'add-group' || action === 'add-link') {
			this.add(key, action === 'add-group' ? 'group' : 'link');
			return;
		}
		if (action === 'remove') {
			this.store.remove(key);
			this.render();
			this.changed(this.strings.confirmUndo);
			return;
		}
		if (this.store.moveBy(key, action === 'up' ? -1 : 1)) {
			this.render();
			this.changed();
			this.tree.querySelector(`[data-key="${key}"] [data-action="${action}"]`).focus();
		}
	}

	onInput(event) {
		const field = event.target.dataset.field;
		const key = this.keyOf(event.target);
		if (!field || !key) {
			return;
		}
		this.store.update(key, { [field]: event.target.value });
		this.changed();
		if (field === 'url') {
			this.suggest(event.target.value);
		}
	}

	/** Fills the URL suggestions with pages matching what was typed (not for a pasted path or address). */
	suggest(text) {
		window.clearTimeout(this.searchTimer);
		const query = text.trim();
		if (query.length < 2 || query.startsWith('/') || /^https?:/i.test(query)) {
			return;
		}
		this.searchTimer = window.setTimeout(async () => {
			try {
				const { results } = await this.client.send('bs_mega_menu_search', { q: query });
				this.suggestions.replaceChildren(...results.map((result) => new Option(`${result.title} — ${result.url}`, result.url)));
			} catch (error) {
				// Suggestions are a convenience; the URL can still be typed. AjaxClient already logged the cause.
				this.suggestions.replaceChildren();
			}
		}, SEARCH_DELAY_MS);
	}

	// ---- drag and drop -------------------------------------------------

	onDragStart(event) {
		if (!(event.target instanceof Element) || !event.target.classList.contains('bs-mega-menu-builder__handle')) {
			event.preventDefault();
			return;
		}
		this.draggedKey = this.keyOf(event.target);
		event.dataTransfer.effectAllowed = 'move';
		event.dataTransfer.setData('text/plain', this.draggedKey);
		event.dataTransfer.setDragImage(event.target.closest('.bs-mega-menu-builder__row'), 10, 10);
	}

	/** @return {{key: string, after: boolean, row: Element}|null} Where the pointer is. */
	dropTarget(event) {
		const row = event.target instanceof Element ? event.target.closest('.bs-mega-menu-builder__row') : null;
		if (!row || !this.draggedKey) {
			return null;
		}
		const box = row.getBoundingClientRect();
		return { key: this.keyOf(row), after: event.clientY > box.top + box.height / 2, row };
	}

	onDragOver(event) {
		const target = this.dropTarget(event);
		this.tree.querySelectorAll('.is-drop-target').forEach((row) => row.classList.remove('is-drop-target'));
		if (target && target.key !== this.draggedKey) {
			event.preventDefault(); // allows the drop; TreeStore still refuses an invalid one.
			target.row.classList.add('is-drop-target');
		}
	}

	onDrop(event) {
		const target = this.dropTarget(event);
		event.preventDefault();
		const moved = target ? this.store.drop(this.draggedKey, target.key, target.after) : false;
		this.clearDrag();
		if (moved) {
			this.render();
			this.changed();
		}
	}

	clearDrag() {
		this.draggedKey = null;
		this.tree.querySelectorAll('.is-drop-target').forEach((row) => row.classList.remove('is-drop-target'));
	}

	// ---- saving --------------------------------------------------------

	async save() {
		this.saveButton.disabled = true;
		this.say(this.strings.saving);
		try {
			const { tree } = await this.client.send('bs_mega_menu_save', { tree: JSON.stringify(this.store.toJSON()) });
			this.store = this.createStore(tree);
			this.dirty = false;
			this.render();
			this.say(this.strings.saved);
		} catch (error) {
			this.say(error.message || this.strings.network, true);
		}
		this.saveButton.disabled = false;
	}
}
