import { describe, it, expect, beforeEach } from 'vitest';
import { VariantList } from '../../assets/js/admin/classes/VariantList.js';

const row = (index, page = '') => `
	<tr class="bs-abcx-variants__row"><th class="bs-abcx-variants__label"></th>
		<td><select name="test[variants][${index}][post_id]"><option value="${page}">p</option></select></td>
		<td><input name="test[variants][${index}][selector]"></td>
		<td><button type="button" class="bs-abcx-variants__remove"></button></td></tr>`;

function mount(max = 26) {
	document.body.innerHTML = `<form>
		<table class="bs-abcx-variants" data-max="${max}"><tbody class="bs-abcx-variants__rows">${row(0, '10')}${row(1, '20')}</tbody></table>
		<template class="bs-abcx-variants__template">${row('__i__')}</template>
		<button type="button" class="bs-abcx-variants__add"></button></form>`;
	const list = new VariantList(document.querySelector('form'));
	list.init();
	return list;
}
const labels = () => [...document.querySelectorAll('.bs-abcx-variants__rows .bs-abcx-variants__label')].map((cell) => cell.textContent);
const names = () => [...document.querySelectorAll('.bs-abcx-variants__rows select')].map((select) => select.name);
const removeButtons = () => [...document.querySelectorAll('.bs-abcx-variants__rows .bs-abcx-variants__remove')];

describe('VariantList', () => {
	beforeEach(() => { document.body.innerHTML = ''; });

	it('letters the rows and will not go below two', () => {
		mount();
		expect(labels()).toEqual(['A', 'B']);
		expect(removeButtons().every((button) => button.disabled)).toBe(true);
		removeButtons()[0].click();
		expect(labels()).toEqual(['A', 'B']);
	});

	it('adds a row with the next letter, real field names and focus', () => {
		mount();
		document.querySelector('.bs-abcx-variants__add').click();
		expect(labels()).toEqual(['A', 'B', 'C']);
		expect(names()[2]).toBe('test[variants][2][post_id]');
		expect(document.activeElement.tagName).toBe('SELECT');
		expect(removeButtons().some((button) => button.disabled)).toBe(false);
	});

	it('renumbers after removing a row in the middle and keeps the others', () => {
		mount();
		document.querySelector('.bs-abcx-variants__add').click();
		removeButtons()[1].click();
		expect(labels()).toEqual(['A', 'B']);
		expect(names()).toEqual(['test[variants][0][post_id]', 'test[variants][1][post_id]']);
		expect(document.querySelector('.bs-abcx-variants__rows select').value).toBe('10');
	});

	it('stops adding at the maximum', () => {
		const list = mount(3);
		const add = document.querySelector('.bs-abcx-variants__add');
		add.click();
		expect(add.disabled).toBe(true);
		list.add();
		expect(labels()).toEqual(['A', 'B', 'C']);
	});
});
