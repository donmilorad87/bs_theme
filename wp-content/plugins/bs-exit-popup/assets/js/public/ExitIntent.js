/**
 * Decides when a visitor is about to leave and whether they may see the popup now.
 * Knows nothing about the page: the clock, the storage and the events are handed in.
 */
export class ExitIntent {
	/**
	 * @param {Object}  options
	 * @param {Storage} options.storage      Remembers when the popup was last shown.
	 * @param {number}  options.delaySeconds Seconds on the page before the popup may show.
	 * @param {number}  options.repeatDays   Days until the popup may show again.
	 * @param {number}  options.loadedAt     Time the page was opened, in milliseconds.
	 */
	constructor({ storage, delaySeconds, repeatDays, loadedAt }) {
		this.storage = storage;
		this.delayMs = delaySeconds * 1000;
		this.repeatMs = repeatDays * 86400000;
		this.loadedAt = loadedAt;
		this.deepestScroll = 0;
	}

	static get KEY() {
		return 'bsExitPopupShownAt';
	}

	/**
	 * Long enough on the page, and not shown too recently.
	 *
	 * @param {number} now Milliseconds.
	 * @return {boolean}
	 */
	mayShow(now) {
		if (now - this.loadedAt < this.delayMs) {
			return false;
		}
		const shownAt = Number(this.read());
		return !shownAt || now - shownAt >= this.repeatMs;
	}

	/** @param {number} now Milliseconds. */
	markShown(now) {
		try {
			this.storage.setItem(ExitIntent.KEY, String(now));
		} catch (error) {
			// Storage blocked or full: the popup may show again on the next page, nothing breaks.
			console.warn('[bs-exit-popup] could not remember that the popup was shown:', error);
		}
	}

	/**
	 * The mouse left the page through its top edge, towards the tabs and the address bar.
	 *
	 * @param {{clientY: number, relatedTarget: ?EventTarget}} event mouseout on the document.
	 * @return {boolean}
	 */
	isLeavingByMouse(event) {
		return !event.relatedTarget && event.clientY <= 0;
	}

	/**
	 * Touch screens have no mouse to follow: the sign is scrolling well down the page and then back up by half a screen.
	 *
	 * @param {number} scrollY        Current scroll position.
	 * @param {number} viewportHeight Height of the screen.
	 * @return {boolean}
	 */
	isLeavingByScroll(scrollY, viewportHeight) {
		this.deepestScroll = Math.max(this.deepestScroll, scrollY);
		return this.deepestScroll >= viewportHeight && scrollY <= this.deepestScroll - viewportHeight / 2;
	}

	read() {
		try {
			return this.storage.getItem(ExitIntent.KEY);
		} catch (error) {
			console.warn('[bs-exit-popup] could not read when the popup was last shown:', error);
			return null;
		}
	}
}
