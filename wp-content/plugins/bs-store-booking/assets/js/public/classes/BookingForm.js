// Booking form of a bookable product: free dates and start times from the store API, the length the customer may
// choose, and the add to the cart. The answer of the add is the whole cart, sent to the page as the "bs-store:cart"
// event so the store's mini-cart updates.

// Lengths (minutes) a customer may choose for a start: from the shortest in steps, up to what is free.
export function lengthsFor(duration, max) {
	const out = [];
	const step = Math.max(1, Number(duration.step) || 1);
	const longest = Math.min(Number(duration.max) || 0, Number(max) || 0);
	for (let minutes = Number(duration.min) || 0, i = 0; minutes <= longest && i < 1440; minutes += step, i += 1) {
		out.push(minutes);
		if (duration.mode === 'fixed') {
			break;
		}
	}
	return out;
}

// "90 minutes" below two hours, else "2 h 30 min".
export function formatLength(minutes, i18n) {
	if (minutes < 120) {
		return i18n.minutes.replace('%d', String(minutes));
	}
	return i18n.hours.replace('%1$d', String(Math.floor(minutes / 60))).replace('%2$02d', String(minutes % 60).padStart(2, '0'));
}

// Dates that have at least one free start.
export function freeDays(days) {
	return (days || []).filter((day) => Array.isArray(day.starts) && day.starts.length > 0);
}

// Y-m-d of a date plus some days (calendar arithmetic in UTC, so no clock change moves it).
export function addDays(ymd, count) {
	const date = new Date(`${ymd}T00:00:00Z`);
	date.setUTCDate(date.getUTCDate() + count);
	return date.toISOString().slice(0, 10);
}

export default class BookingForm {
	constructor(form, config, fetchFn = (...args) => window.fetch(...args)) {
		this.form = form;
		this.api = config.api;
		this.nonce = config.nonce;
		this.fetchFn = fetchFn;
		this.id = Number(form.dataset.bsStoreBooking);
		const i18n = form.querySelector('[data-bs-booking-i18n]');
		this.i18n = i18n ? JSON.parse(i18n.textContent) : {};
		this.date = form.querySelector('[data-bs-booking-date]');
		this.time = form.querySelector('[data-bs-booking-time]');
		this.length = form.querySelector('[data-bs-booking-length]');
		this.status = form.querySelector('[data-bs-booking-status]');
		this.submit = form.querySelector('[data-bs-booking-submit]');
		this.later = form.querySelector('[data-bs-booking-later]');
		this.days = [];
		this.duration = null;
		this.from = null;
	}

	init() {
		this.date.addEventListener('change', () => this.fillTimes());
		this.time.addEventListener('change', () => this.fillLengths());
		this.later.addEventListener('click', () => this.load(addDays(this.from, 14)));
		this.form.addEventListener('submit', (event) => {
			event.preventDefault();
			this.add();
		});
		return this.load(null);
	}

	// Loads 14 days from `from` (today when null). `message` replaces the "found" text afterwards (the add result).
	async load(from, message = null) {
		this.say(message || this.i18n.loading);
		this.setBusy(true);
		const query = from ? `?from=${encodeURIComponent(from)}&to=${encodeURIComponent(addDays(from, 13))}` : '';
		try {
			const data = await this.request('GET', `booking/${this.id}/availability${query}`);
			this.duration = data.duration;
			this.days = freeDays(data.days);
			this.from = data.days && data.days.length ? data.days[0].date : from;
			this.fillDays();
			this.say(message || (this.days.length ? this.i18n.found.replace('%d', String(this.days.length)) : this.i18n.none));
		} catch (error) {
			this.say(error.message || this.i18n.failed);
		} finally {
			this.setBusy(false);
		}
	}

	fillDays() {
		const format = new Intl.DateTimeFormat(document.documentElement.lang || undefined, { weekday: 'short', day: 'numeric', month: 'short', timeZone: 'UTC' });
		this.replaceOptions(
			this.date,
			this.days.map((day) => [day.date, `${format.format(new Date(`${day.date}T00:00:00Z`))} (${this.i18n.times.replace('%d', String(day.starts.length))})`]),
		);
		this.fillTimes();
	}

	fillTimes() {
		const day = this.days.find((item) => item.date === this.date.value);
		this.replaceOptions(this.time, day ? day.starts.map((start) => [start.start, start.time]) : []);
		this.fillLengths();
	}

	fillLengths() {
		const day = this.days.find((item) => item.date === this.date.value);
		const start = day ? day.starts.find((item) => item.start === this.time.value) : null;
		const lengths = start && this.duration ? lengthsFor(this.duration, start.max) : [];
		this.replaceOptions(this.length, lengths.map((minutes) => [String(minutes), formatLength(minutes, this.i18n)]));
		this.submit.disabled = lengths.length === 0;
	}

	async add() {
		this.submit.disabled = true;
		this.say(this.i18n.adding);
		let message = this.i18n.failed;
		try {
			const cart = await this.request('POST', 'booking/cart', {
				id_product: this.id,
				start: this.time.value,
				duration: Number(this.length.value),
			});
			document.dispatchEvent(new CustomEvent('bs-store:cart', { detail: cart }));
			const errors = Array.isArray(cart.errors) ? cart.errors : [];
			message = errors.length ? errors.join(' ') : this.i18n.added;
		} catch (error) {
			message = error.message || this.i18n.failed;
		}
		// The time just held (or just taken by someone else) is no longer free.
		await this.load(this.from, message);
	}

	async request(method, path, body) {
		const headers = { Accept: 'application/json' };
		if (body !== undefined) {
			headers['Content-Type'] = 'application/json';
		}
		if (method !== 'GET') {
			headers['X-WP-Nonce'] = this.nonce;
		}
		const response = await this.fetchFn(this.api + path, {
			method,
			headers,
			credentials: 'same-origin',
			cache: 'no-store',
			body: body === undefined ? undefined : JSON.stringify(body),
		});
		const fresh = response.headers.get('X-WP-Nonce');
		if (fresh) {
			this.nonce = fresh;
		}
		const data = await response.json();
		if (!response.ok) {
			throw new Error(data && data.message ? data.message : this.i18n.failed);
		}
		return data;
	}

	replaceOptions(select, options) {
		select.replaceChildren(
			...options.map(([value, label]) => {
				const option = document.createElement('option');
				option.value = value;
				option.textContent = label;
				return option;
			}),
		);
		select.disabled = options.length === 0;
	}

	setBusy(busy) {
		this.form.setAttribute('aria-busy', busy ? 'true' : 'false');
		this.later.disabled = busy;
		if (busy) {
			this.submit.disabled = true;
		}
	}

	say(text) {
		this.status.textContent = text;
	}
}
