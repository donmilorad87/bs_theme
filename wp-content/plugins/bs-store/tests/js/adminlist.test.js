import { describe, it, expect, vi, beforeAll } from 'vitest';

// The shared admin script only adds document listeners; it is loaded once for the whole file.
beforeAll(async () => {
	await import('../../assets/js/admin/bootstrap.js');
});

describe('admin lists', () => {
	it('submits the list form when a filter or per-page choice changes', () => {
		document.body.innerHTML = '<form><select name="per_page" data-bs-store-autosubmit><option>20</option><option>50</option></select><select name="other"><option>a</option><option>b</option></select></form>';
		const form = document.querySelector('form');
		form.requestSubmit = vi.fn();

		const other = form.querySelector('[name="other"]');
		other.value = 'b';
		other.dispatchEvent(new Event('change', { bubbles: true }));
		expect(form.requestSubmit).not.toHaveBeenCalled();

		const perPage = form.querySelector('[data-bs-store-autosubmit]');
		perPage.value = '50';
		perPage.dispatchEvent(new Event('change', { bubbles: true }));
		expect(form.requestSubmit).toHaveBeenCalledTimes(1);
		expect(form.requestSubmit).toHaveBeenCalledWith();
	});

	it('keeps one row menu open and closes it on Escape, giving focus back to its button', () => {
		const menu = (id) => `<details class="bs-store-rowmenu__more" id="${id}"><summary>More</summary><ul><li><a href="#">Delete</a></li></ul></details>`;
		document.body.innerHTML = menu('a') + menu('b') + '<p id="outside">x</p>';
		const a = document.getElementById('a');
		const b = document.getElementById('b');

		a.open = true;
		b.querySelector('summary').dispatchEvent(new MouseEvent('click', { bubbles: true }));
		expect(a.open).toBe(false);

		b.open = true;
		document.dispatchEvent(new KeyboardEvent('keydown', { key: 'Escape' }));
		expect(b.open).toBe(false);
		expect(document.activeElement).toBe(b.querySelector('summary'));

		a.open = true;
		document.getElementById('outside').dispatchEvent(new MouseEvent('click', { bubbles: true }));
		expect(a.open).toBe(false);
	});
});
