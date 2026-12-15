import { describe, it, expect, beforeEach, vi } from 'vitest';
import { TreeStore } from '../../assets/js/admin/classes/TreeStore.js';
import { AjaxClient } from '../../assets/js/admin/classes/AjaxClient.js';
import { Builder } from '../../assets/js/admin/classes/Builder.js';

const strings = { unsaved: 'Unsaved', saving: 'Saving', saved: 'Saved', network: 'Network', tooMany: 'Full', confirmUndo: 'Deleted' };
const tree = () => [{ id: 1, type: 'category', label: 'Casino', url: '/casino/', icon: 'chip', badge: '', viewAll: '', children: [
	{ id: 2, type: 'link', label: '<img src=x onerror=alert(1)>', url: '/a/', icon: '', badge: '', viewAll: '', children: [] },
] }];

function mount({ send = vi.fn(), maxItems = 300 } = {}) {
	document.body.innerHTML = `
		<div class="bs-mega-menu-builder" data-strings='${JSON.stringify(strings)}' data-icons='{"chip":"Chip"}' data-max-items="${maxItems}">
			<button class="bs-mega-menu-builder__add-category"></button><button class="bs-mega-menu-builder__save"></button>
			<span class="bs-mega-menu-builder__status"></span>
			<ul class="bs-mega-menu-builder__tree"></ul><p class="bs-mega-menu-builder__empty" hidden></p>
			<datalist id="s"></datalist>
		</div>`;
	const root = document.querySelector('.bs-mega-menu-builder');
	const builder = new Builder(root, new TreeStore(tree()), { send }, (saved) => new TreeStore(saved));
	builder.init();
	return builder;
}
const q = (selector) => document.querySelector(selector);
const status = () => q('.bs-mega-menu-builder__status').textContent;

describe('Builder', () => {
	it('draws the saved tree with values in inputs, never as markup', () => {
		mount();
		expect(document.querySelectorAll('.bs-mega-menu-builder__item')).toHaveLength(2);
		expect(q('.bs-mega-menu-builder__item--link [data-field="label"]').value).toBe('<img src=x onerror=alert(1)>');
		expect(q('.bs-mega-menu-builder__tree img')).toBeNull();
		expect(q('[data-field="icon"]').value).toBe('chip');
		expect(q('.bs-mega-menu-builder__item--link [data-field="icon"]')).toBeNull();
	});

	it('adds a category, focuses its label and marks the page unsaved', () => {
		const builder = mount();
		q('.bs-mega-menu-builder__add-category').click();
		expect(builder.store.roots).toHaveLength(2);
		expect(document.activeElement.dataset.field).toBe('label');
		expect(status()).toBe('Unsaved');
		expect(builder.dirty).toBe(true);
	});

	it('refuses to add past the item limit', () => {
		const builder = mount({ maxItems: 2 });
		q('[data-action="add-link"]').click();
		expect(builder.store.count()).toBe(2);
		expect(status()).toBe('Full');
	});

	it('writes typing into the store and removes on delete', () => {
		const builder = mount();
		const label = q('.bs-mega-menu-builder__item--category > .bs-mega-menu-builder__row [data-field="label"]');
		label.value = 'Kazino';
		label.dispatchEvent(new Event('input', { bubbles: true }));
		expect(builder.store.roots[0].label).toBe('Kazino');
		q('.bs-mega-menu-builder__item--link [data-action="remove"]').click();
		expect(builder.store.count()).toBe(1);
		expect(status()).toBe('Deleted');
	});

	it('saves the whole tree and redraws with the ids the server assigned', async () => {
		const send = vi.fn().mockResolvedValue({ tree: [{ ...tree()[0], id: 9, children: [] }] });
		const builder = mount({ send });
		await builder.save();
		expect(send).toHaveBeenCalledWith('bs_mega_menu_save', { tree: JSON.stringify(new TreeStore(tree()).toJSON()) });
		expect(builder.store.roots[0].id).toBe(9);
		expect(document.querySelectorAll('.bs-mega-menu-builder__item')).toHaveLength(1);
		expect(status()).toBe('Saved');
		expect(builder.dirty).toBe(false);
		expect(q('.bs-mega-menu-builder__save').disabled).toBe(false);
	});

	it('keeps the edits and shows the server message when saving is refused', async () => {
		const builder = mount({ send: vi.fn().mockRejectedValue(new Error('Every menu item needs a label.')) });
		builder.changed();
		await builder.save();
		expect(status()).toBe('Every menu item needs a label.');
		expect(builder.dirty).toBe(true);
		expect(builder.store.count()).toBe(2);
	});
});

describe('AjaxClient', () => {
	it('posts action, nonce and fields and returns the data', async () => {
		const fetchFn = vi.fn().mockResolvedValue({ json: () => Promise.resolve({ success: true, data: { ok: 1 } }) });
		await expect(new AjaxClient({ url: '/ajax', nonce: 'n1', fetchFn }).send('act', { q: 'a b' })).resolves.toEqual({ ok: 1 });
		expect(fetchFn.mock.calls[0][1].body.toString()).toBe('action=act&nonce=n1&q=a+b');
	});
	it('throws the server message when refused and an empty one when unreachable', async () => {
		const refused = vi.fn().mockResolvedValue({ json: () => Promise.resolve({ success: false, data: { message: 'No' } }) });
		await expect(new AjaxClient({ url: '/', nonce: 'n', fetchFn: refused }).send('x')).rejects.toThrow('No');
		const log = vi.spyOn(console, 'error').mockImplementation(() => {});
		await expect(new AjaxClient({ url: '/', nonce: 'n', fetchFn: vi.fn().mockRejectedValue(new TypeError('offline')) }).send('x')).rejects.toThrow('');
		expect(log).toHaveBeenCalled();
	});
});
