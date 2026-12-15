import { describe, it, expect, vi, beforeEach } from 'vitest';
import { Tracker } from '../../assets/js/public/classes/Tracker.js';

const config = { testId: 7, variantId: 31, selector: '.cta', endpoint: '/wp-json/bs-abcx/v1/event', cookiePrefix: 'bs_abcx_t' };
const sent = (send) => send.mock.calls.map(([url, body]) => [url, body.toString()]);

describe('Tracker', () => {
	let send;
	beforeEach(() => {
		send = vi.fn();
		document.body.innerHTML = '<a class="cta" href="#"><span id="inner">Buy</span></a><button id="other">Other</button>';
	});
	const tracker = (cookies, overrides = {}) => new Tracker({ ...config, ...overrides }, { cookies, send });

	it('reports a landing for a visitor the test sent to this page', () => {
		expect(tracker('a=1; bs_abcx_t7=31; b=2').start()).toBe(true);
		expect(sent(send)).toEqual([['/wp-json/bs-abcx/v1/event', 'variant=31&type=landing']]);
	});

	it.each([
		['no cookie at all', ''],
		['assigned to another page of the test', 'bs_abcx_t7=32'],
		['cookie of another test', 'bs_abcx_t70=31'],
		['a cookie whose name only ends the same', 'xbs_abcx_t7=31'],
	])('counts nothing with %s', (_, cookies) => {
		expect(tracker(cookies).start()).toBe(false);
		document.querySelector('.cta').click();
		expect(send).not.toHaveBeenCalled();
	});

	it('reports a conversion for a click on the element or inside it, every time', () => {
		tracker('bs_abcx_t7=31').start();
		document.querySelector('#inner').click();
		document.querySelector('.cta').click();
		expect(sent(send).map(([, body]) => body)).toEqual(['variant=31&type=landing', 'variant=31&type=conversion', 'variant=31&type=conversion']);
	});

	it('ignores clicks elsewhere', () => {
		tracker('bs_abcx_t7=31').start();
		document.querySelector('#other').click();
		expect(send).toHaveBeenCalledTimes(1);
	});

	it('works with an #id and with an element added later', () => {
		tracker('bs_abcx_t7=31', { selector: '#late' }).start();
		document.body.insertAdjacentHTML('beforeend', '<button id="late">Late</button>');
		document.querySelector('#late').click();
		expect(sent(send).at(-1)[1]).toBe('variant=31&type=conversion');
	});
});
