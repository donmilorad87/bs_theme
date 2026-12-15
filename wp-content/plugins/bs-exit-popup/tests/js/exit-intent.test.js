import { describe, expect, it } from 'vitest';
import { ExitIntent } from '../../assets/js/public/ExitIntent.js';

const DAY = 86400000;

function memoryStorage(initial = {}) {
	const data = { ...initial };
	return {
		getItem: (key) => (key in data ? data[key] : null),
		setItem: (key, value) => {
			data[key] = value;
		},
		data,
	};
}

function intent(overrides = {}) {
	return new ExitIntent({ storage: memoryStorage(), delaySeconds: 2, repeatDays: 1, loadedAt: 1000, ...overrides });
}

describe('ExitIntent', () => {
	it('waits until the visitor has been on the page long enough', () => {
		const exit = intent();
		expect(exit.mayShow(2999)).toBe(false);
		expect(exit.mayShow(3000)).toBe(true);
	});

	it('does not show again until the repeat time has passed', () => {
		const storage = memoryStorage();
		const exit = intent({ storage });
		exit.markShown(5000);
		expect(storage.data[ExitIntent.KEY]).toBe('5000');
		expect(exit.mayShow(5000 + DAY - 1)).toBe(false);
		expect(exit.mayShow(5000 + DAY)).toBe(true);
	});

	it('still works when storage is blocked', () => {
		const blocked = {
			getItem: () => {
				throw new Error('blocked');
			},
			setItem: () => {
				throw new Error('blocked');
			},
		};
		const exit = intent({ storage: blocked });
		expect(exit.mayShow(5000)).toBe(true);
		expect(() => exit.markShown(5000)).not.toThrow();
	});

	it('takes the mouse leaving through the top edge as leaving', () => {
		const exit = intent();
		expect(exit.isLeavingByMouse({ clientY: -3, relatedTarget: null })).toBe(true);
		expect(exit.isLeavingByMouse({ clientY: 0, relatedTarget: null })).toBe(true);
		expect(exit.isLeavingByMouse({ clientY: 200, relatedTarget: null })).toBe(false);
		expect(exit.isLeavingByMouse({ clientY: -3, relatedTarget: {} })).toBe(false);
	});

	it('takes scrolling down a screen and back up half a screen as leaving on touch screens', () => {
		const exit = intent();
		expect(exit.isLeavingByScroll(300, 800)).toBe(false);
		expect(exit.isLeavingByScroll(100, 800)).toBe(false);
		expect(exit.isLeavingByScroll(1600, 800)).toBe(false);
		expect(exit.isLeavingByScroll(1300, 800)).toBe(false);
		expect(exit.isLeavingByScroll(1200, 800)).toBe(true);
	});
});
