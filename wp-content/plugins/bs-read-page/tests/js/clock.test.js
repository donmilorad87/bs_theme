import { describe, it, expect } from 'vitest';
import { formatClock } from '../../assets/js/public/clock.js';

describe('formatClock', () => {
	it('formats minutes and zero-padded seconds', () => {
		expect(formatClock(0)).toBe('0:00');
		expect(formatClock(5)).toBe('0:05');
		expect(formatClock(65)).toBe('1:05');
		expect(formatClock(3600)).toBe('60:00');
	});
	it('drops fractions', () => {
		expect(formatClock(59.9)).toBe('0:59');
	});
	it('treats bad input as zero', () => {
		expect(formatClock(-3)).toBe('0:00');
		expect(formatClock(NaN)).toBe('0:00');
		expect(formatClock(Infinity)).toBe('0:00');
		expect(formatClock(undefined)).toBe('0:00');
	});
});
