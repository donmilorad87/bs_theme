/**
 * Reports the landing and the conversion clicks of one test page.
 *
 * Only a visitor who was sent here by the test's entry address is counted:
 * that visit left a cookie naming this page as theirs.
 */
export class Tracker {
	/**
	 * @param {{testId: number, variantId: number, selector: string, endpoint: string, cookiePrefix: string}} config
	 * @param {{cookies?: string, send?: Function, root?: Document}} env Replaceable for tests.
	 */
	constructor(config, { cookies = document.cookie, send = Tracker.beacon, root = document } = {}) {
		this.config = config;
		this.cookies = cookies;
		this.send = send;
		this.root = root;
	}

	/** Sends without waiting, so a click on a link is still reported while the page unloads. */
	static beacon(url, body) {
		if (!navigator.sendBeacon || !navigator.sendBeacon(url, body)) {
			fetch(url, { method: 'POST', body, keepalive: true, credentials: 'same-origin' }).catch((error) => console.error('bs-abcx-test:', error));
		}
	}

	/** @return {boolean} Whether the test gave this page to this visitor. */
	isAssigned() {
		const name = `${this.config.cookiePrefix}${this.config.testId}=`;
		const cookie = this.cookies.split(';').map((part) => part.trim()).find((part) => part.startsWith(name));
		return Boolean(cookie) && Number(cookie.slice(name.length)) === Number(this.config.variantId);
	}

	report(type) {
		this.send(this.config.endpoint, new URLSearchParams({ variant: String(this.config.variantId), type }));
	}

	/** @return {boolean} Whether tracking started. */
	start() {
		if (!this.isAssigned()) {
			return false;
		}
		this.report('landing');
		// Listening on the document also covers elements added after the page loaded.
		this.root.addEventListener('click', (event) => {
			if (event.target instanceof Element && event.target.closest(this.config.selector)) {
				this.report('conversion');
			}
		}, true);
		return true;
	}
}
