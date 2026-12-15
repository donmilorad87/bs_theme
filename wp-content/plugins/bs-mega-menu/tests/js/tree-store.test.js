import { describe, it, expect, beforeEach } from 'vitest';
import { TreeStore } from '../../assets/js/admin/classes/TreeStore.js';

const saved = () => [
	{
		id: 1, type: 'category', label: 'Casino', url: '/casino/', icon: 'chip', badge: '', viewAll: 'All', children: [
			{ id: 3, type: 'group', label: 'Popular', url: '', icon: '', badge: '', viewAll: '', children: [
				{ id: 5, type: 'link', label: 'Slots', url: '/slots/', icon: '', badge: '', viewAll: '', children: [] },
				{ id: 6, type: 'link', label: 'Roulette', url: '/roulette/', icon: '', badge: '', viewAll: '', children: [] },
			] },
			{ id: 4, type: 'link', label: 'All games', url: '/games/', icon: '', badge: 'New', viewAll: '', children: [] },
		],
	},
	{ id: 2, type: 'category', label: 'News', url: '/news/', icon: '', badge: '', viewAll: '', children: [] },
];
const labels = (nodes) => nodes.map((n) => n.label);

describe('TreeStore', () => {
	let store;
	const key = (label) => store.all().find((n) => n.label === label).key;
	beforeEach(() => { store = new TreeStore(saved()); });

	it('gives every node a unique key and counts them', () => {
		const keys = store.all().map((n) => n.key);
		expect(new Set(keys).size).toBe(6);
		expect(store.count()).toBe(6);
	});

	it('serialises back to what the server sent, without keys', () => {
		expect(store.toJSON()).toEqual(saved());
	});

	it('knows which types fit where', () => {
		expect(store.canAccept(null, 'category')).toBe(true);
		expect(store.canAccept(null, 'link')).toBe(false);
		expect(store.canAccept(key('Casino'), 'group')).toBe(true);
		expect(store.canAccept(key('Casino'), 'link')).toBe(true);
		expect(store.canAccept(key('Casino'), 'category')).toBe(false);
		expect(store.canAccept(key('Popular'), 'link')).toBe(true);
		expect(store.canAccept(key('Popular'), 'group')).toBe(false);
		expect(store.canAccept(key('Slots'), 'link')).toBe(false);
		expect(store.canAccept('missing', 'link')).toBe(false);
	});

	it('adds a new item at the end of its parent with id 0', () => {
		const node = store.add(key('Popular'), 'link');
		expect(node).toMatchObject({ id: 0, type: 'link', label: '', children: [] });
		expect(store.find(key('Popular')).children.at(-1)).toBe(node);
		expect(store.add(null, 'category').type).toBe('category');
		expect(store.roots).toHaveLength(3);
	});

	it('refuses to add a type where it does not fit', () => {
		expect(store.add(null, 'link')).toBeNull();
		expect(store.add(key('Slots'), 'link')).toBeNull();
		expect(store.count()).toBe(6);
	});

	it('updates only known text fields', () => {
		store.update(key('Slots'), { label: 'Slot machines', type: 'category', children: 'x', key: 'k' });
		const node = store.find(key('Slot machines'));
		expect(node.type).toBe('link');
		expect(node.children).toEqual([]);
	});

	it('removes an item together with its children', () => {
		store.remove(key('Popular'));
		expect(labels(store.all())).toEqual(['Casino', 'All games', 'News']);
	});

	it('moves an item up and down among its siblings and stops at the ends', () => {
		expect(store.moveBy(key('News'), -1)).toBe(true);
		expect(labels(store.roots)).toEqual(['News', 'Casino']);
		expect(store.moveBy(key('News'), -1)).toBe(false);
		expect(store.moveBy(key('Slots'), 1)).toBe(true);
		expect(labels(store.find(key('Popular')).children)).toEqual(['Roulette', 'Slots']);
		expect(store.moveBy(key('Slots'), 1)).toBe(false);
	});

	describe('drop', () => {
		it('puts an item before or after a target of the same type', () => {
			expect(store.drop(key('Roulette'), key('Slots'), false)).toBe(true);
			expect(labels(store.find(key('Popular')).children)).toEqual(['Roulette', 'Slots']);
			expect(store.drop(key('Roulette'), key('Slots'), true)).toBe(true);
			expect(labels(store.find(key('Popular')).children)).toEqual(['Slots', 'Roulette']);
		});

		it('moves a link next to a link in another parent', () => {
			expect(store.drop(key('Slots'), key('All games'), true)).toBe(true);
			expect(labels(store.find(key('Casino')).children)).toEqual(['Popular', 'All games', 'Slots']);
			expect(labels(store.find(key('Popular')).children)).toEqual(['Roulette']);
		});

		it('drops into a target of another type that accepts it', () => {
			expect(store.drop(key('All games'), key('Popular'), false)).toBe(true);
			expect(labels(store.find(key('Popular')).children)).toEqual(['Slots', 'Roulette', 'All games']);
			expect(store.drop(key('Popular'), key('News'), false)).toBe(true);
			expect(labels(store.find(key('News')).children)).toEqual(['Popular']);
			expect(labels(store.find(key('Popular')).children)).toEqual(['Slots', 'Roulette', 'All games']);
		});

		it('refuses drops that break the nesting rules or do nothing', () => {
			const before = JSON.stringify(store.toJSON());
			expect(store.drop(key('Casino'), key('Slots'), false)).toBe(false);
			expect(store.drop(key('Popular'), key('Slots'), false)).toBe(false);
			expect(store.drop(key('Slots'), key('Slots'), true)).toBe(false);
			expect(store.drop('missing', key('Slots'), true)).toBe(false);
			expect(store.drop(key('Slots'), 'missing', true)).toBe(false);
			expect(JSON.stringify(store.toJSON())).toBe(before);
		});
	});

	it('tolerates a missing or malformed saved tree', () => {
		expect(new TreeStore(undefined).toJSON()).toEqual([]);
		expect(new TreeStore([{ type: 'category' }]).toJSON()[0]).toMatchObject({ id: 0, label: '', children: [] });
	});
});
