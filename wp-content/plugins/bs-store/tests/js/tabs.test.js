import { describe, it, expect } from 'vitest';
import Tabs from '../../assets/js/public/classes/Tabs.js';

const section = (id, title) => `<section class="bs-store-section" aria-labelledby="${id}"><h2 class="bs-store-section__title" id="${id}">${title}</h2><p>${title} text</p></section>`;

function setup(count) {
	const titles = ['Description', 'Data sheet', 'Downloads'].slice(0, count);
	document.body.innerHTML = `<div class="bs-store-details" data-bs-store-tabs>${titles.map((t, i) => section('s' + i, t)).join('')}</div>`;
	const root = document.querySelector('[data-bs-store-tabs]');
	new Tabs(root).init();
	return root;
}

describe('Tabs', () => {
	it('turns the sections into tabs with the first one open', () => {
		const root = setup(3);
		const tabs = root.querySelectorAll('[role="tab"]');
		expect(root.querySelector('[role="tablist"]')).not.toBeNull();
		expect([...tabs].map((t) => t.textContent)).toEqual(['Description', 'Data sheet', 'Downloads']);
		expect(tabs[0].getAttribute('aria-selected')).toBe('true');
		expect(tabs[1].tabIndex).toBe(-1);
		const panels = root.querySelectorAll('[role="tabpanel"]');
		expect(panels[0].hidden).toBe(false);
		expect(panels[1].hidden).toBe(true);
		expect(panels[1].getAttribute('aria-labelledby')).toBe(tabs[1].id);
		expect(tabs[1].getAttribute('aria-controls')).toBe(panels[1].id);
	});

	it('opens a tab on click and moves with the arrow keys, wrapping around', () => {
		const root = setup(3);
		const tabs = root.querySelectorAll('[role="tab"]');
		tabs[1].click();
		expect(root.querySelectorAll('[role="tabpanel"]')[1].hidden).toBe(false);
		tabs[1].dispatchEvent(new KeyboardEvent('keydown', { key: 'ArrowRight', bubbles: true }));
		expect(tabs[2].getAttribute('aria-selected')).toBe('true');
		expect(document.activeElement).toBe(tabs[2]);
		tabs[2].dispatchEvent(new KeyboardEvent('keydown', { key: 'ArrowRight', bubbles: true }));
		expect(tabs[0].getAttribute('aria-selected')).toBe('true');
		tabs[0].dispatchEvent(new KeyboardEvent('keydown', { key: 'End', bubbles: true }));
		expect(tabs[2].getAttribute('aria-selected')).toBe('true');
	});

	it('leaves a single section as it is', () => {
		const root = setup(1);
		expect(root.querySelector('[role="tablist"]')).toBeNull();
		expect(root.querySelector('section').hidden).toBe(false);
	});
});
