/**
 * The menu being edited, as plain data. No DOM here.
 *
 * A node is { key, id, type, label, url, icon, badge, viewAll, children }.
 * "key" identifies a node on this page only; "id" is its database id (0 = new).
 */

// Parent type ('' = top level) => child types it accepts. Mirrors Model\NodeType in PHP.
const CHILD_TYPES = { '': ['category'], category: ['group', 'link'], group: ['link'], link: [] };
const TEXT_FIELDS = ['label', 'url', 'icon', 'badge', 'viewAll'];

export class TreeStore {
	/**
	 * @param {Array} tree Saved menu from the server.
	 */
	constructor(tree) {
		this.nextKey = 1;
		this.roots = (Array.isArray(tree) ? tree : []).map((raw) => this.#node(raw));
	}

	#node(raw) {
		const node = { key: `n${this.nextKey++}`, id: Number(raw.id) || 0, type: raw.type, children: [] };
		TEXT_FIELDS.forEach((field) => { node[field] = typeof raw[field] === 'string' ? raw[field] : ''; });
		node.children = (Array.isArray(raw.children) ? raw.children : []).map((child) => this.#node(child));
		return node;
	}

	/** @return {Array} Every node, parents before their children. */
	all() {
		const walk = (nodes) => nodes.flatMap((node) => [node, ...walk(node.children)]);
		return walk(this.roots);
	}

	count() {
		return this.all().length;
	}

	find(key) {
		return this.all().find((node) => node.key === key) || null;
	}

	/** @return {Array|null} The list a node sits in (the roots or its parent's children). */
	#siblings(key) {
		if (this.roots.some((node) => node.key === key)) {
			return this.roots;
		}
		const parent = this.all().find((node) => node.children.some((child) => child.key === key));
		return parent ? parent.children : null;
	}

	#parentKey(key) {
		const parent = this.all().find((node) => node.children.some((child) => child.key === key));
		return parent ? parent.key : null;
	}

	/**
	 * @param {string|null} parentKey null for the top level.
	 * @param {string}      type
	 */
	canAccept(parentKey, type) {
		const parent = parentKey === null ? { type: '' } : this.find(parentKey);
		return Boolean(parent) && CHILD_TYPES[parent.type].includes(type);
	}

	/** @return {Object|null} The new node, or null when the type does not fit there. */
	add(parentKey, type) {
		if (!this.canAccept(parentKey, type)) {
			return null;
		}
		const node = this.#node({ type });
		(parentKey === null ? this.roots : this.find(parentKey).children).push(node);
		return node;
	}

	update(key, fields) {
		const node = this.find(key);
		TEXT_FIELDS.forEach((field) => {
			if (node && typeof fields[field] === 'string') {
				node[field] = fields[field];
			}
		});
	}

	remove(key) {
		const siblings = this.#siblings(key);
		if (siblings) {
			siblings.splice(siblings.findIndex((node) => node.key === key), 1);
		}
	}

	/** Moves a node one place up (-1) or down (1) among its siblings. */
	moveBy(key, delta) {
		const siblings = this.#siblings(key);
		const from = siblings ? siblings.findIndex((node) => node.key === key) : -1;
		const to = from + delta;
		if (from < 0 || to < 0 || to >= siblings.length) {
			return false;
		}
		siblings.splice(to, 0, siblings.splice(from, 1)[0]);
		return true;
	}

	/**
	 * Drag and drop: a node dropped on a target of its own type lands beside
	 * it; dropped on any other target it goes inside, at the end.
	 *
	 * @param {string}  draggedKey
	 * @param {string}  targetKey
	 * @param {boolean} after Beside the target: after it instead of before.
	 * @return {boolean} Whether anything moved.
	 */
	drop(draggedKey, targetKey, after) {
		const dragged = this.find(draggedKey);
		const target = this.find(targetKey);
		if (!dragged || !target || dragged === target) {
			return false;
		}
		const beside = dragged.type === target.type;
		const parentKey = beside ? this.#parentKey(targetKey) : targetKey;
		if (!this.canAccept(parentKey, dragged.type)) {
			return false;
		}
		this.remove(draggedKey);
		const list = parentKey === null ? this.roots : this.find(parentKey).children;
		const index = beside ? list.indexOf(target) + (after ? 1 : 0) : list.length;
		list.splice(index, 0, dragged);
		return true;
	}

	/** @return {Array} The tree in the shape the server expects. */
	toJSON() {
		const strip = ({ key, children, ...fields }) => ({ ...fields, children: children.map(strip) });
		return this.roots.map(strip);
	}
}
