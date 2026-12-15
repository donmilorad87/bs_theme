import { describe, it, expect, vi } from 'vitest';
import BookingForm, { lengthsFor, formatLength, freeDays, addDays } from '../../assets/js/public/classes/BookingForm.js';

const i18n = {
	loading: 'Loading',
	none: 'None',
	times: '%d free',
	found: 'Found %d',
	failed: 'Failed',
	adding: 'Adding',
	added: 'Added',
	minutes: '%d minutes',
	hours: '%1$d h %2$02d min',
};

describe('lengthsFor', () => {
	it('offers one length for a fixed duration when it is free', () => {
		expect(lengthsFor({ mode: 'fixed', min: 120, max: 120, step: 15 }, 120)).toEqual([120]);
		expect(lengthsFor({ mode: 'fixed', min: 120, max: 120, step: 15 }, 60)).toEqual([]);
	});
	it('offers steps up to what is free', () => {
		expect(lengthsFor({ mode: 'range', min: 60, max: 180, step: 30 }, 120)).toEqual([60, 90, 120]);
	});
});

describe('formatLength', () => {
	it('writes minutes, then hours', () => {
		expect(formatLength(90, i18n)).toBe('90 minutes');
		expect(formatLength(150, i18n)).toBe('2 h 30 min');
		expect(formatLength(120, i18n)).toBe('2 h 00 min');
	});
});

describe('dates', () => {
	it('keeps days with free times and adds days across a clock change', () => {
		expect(freeDays([{ date: '2026-12-14', starts: [{}] }, { date: '2026-12-15', starts: [] }])).toHaveLength(1);
		expect(addDays('2026-03-28', 2)).toBe('2026-03-30');
	});
});

describe('BookingForm', () => {
	function form() {
		document.body.innerHTML = `<form data-bs-store-booking="9">
			<select data-bs-booking-date></select><select data-bs-booking-time></select><select data-bs-booking-length></select>
			<p data-bs-booking-status></p><button data-bs-booking-submit></button><button type="button" data-bs-booking-later></button>
			<script type="application/json" data-bs-booking-i18n>${JSON.stringify(i18n)}</script></form>`;
		return document.querySelector('form');
	}
	const availability = {
		duration: { mode: 'fixed', min: 120, max: 120, step: 15 },
		days: [
			{ date: '2026-12-14', starts: [{ start: '2026-12-14T12:15:00+01:00', time: '12:15', max: 120 }] },
			{ date: '2026-12-15', starts: [] },
		],
	};
	const reply = (body, ok = true) => ({ ok, headers: { get: () => null }, json: async () => body });

	it('fills the date, time and length and sends the chosen time with the nonce', async () => {
		const fetchFn = vi.fn().mockResolvedValueOnce(reply(availability)).mockResolvedValueOnce(reply({ errors: [], count: 2 })).mockResolvedValueOnce(reply(availability));
		const element = form();
		const booking = new BookingForm(element, { api: '/api/', nonce: 'n1' }, fetchFn);
		await booking.init();
		expect(element.querySelector('[data-bs-booking-date]').options).toHaveLength(1);
		expect(element.querySelector('[data-bs-booking-time]').value).toBe('2026-12-14T12:15:00+01:00');
		expect(element.querySelector('[data-bs-booking-status]').textContent).toBe('Found 1');
		const cartEvent = vi.fn();
		document.addEventListener('bs-store:cart', cartEvent);
		await booking.add();
		const [url, options] = fetchFn.mock.calls[1];
		expect(url).toBe('/api/booking/cart');
		expect(options.headers['X-WP-Nonce']).toBe('n1');
		expect(JSON.parse(options.body)).toEqual({ id_product: 9, start: '2026-12-14T12:15:00+01:00', duration: 120 });
		expect(cartEvent).toHaveBeenCalled();
		expect(element.querySelector('[data-bs-booking-status]').textContent).toBe('Added');
	});

	it('announces a refused time', async () => {
		const fetchFn = vi.fn().mockResolvedValueOnce(reply(availability)).mockResolvedValueOnce(reply({ errors: ['Taken.'] })).mockResolvedValueOnce(reply(availability));
		const element = form();
		const booking = new BookingForm(element, { api: '/api/', nonce: 'n1' }, fetchFn);
		await booking.init();
		await booking.add();
		expect(element.querySelector('[data-bs-booking-status]').textContent).toBe('Taken.');
	});
});
