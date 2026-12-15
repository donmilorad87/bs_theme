/**
 * A button that copies its data-bs-abcx-copy text to the clipboard and says so for a moment.
 */
const FEEDBACK_MS = 1800;

export class CopyButton {
	/**
	 * @param {HTMLButtonElement} button
	 * @param {{writeText?: Function, wait?: number}} env Replaceable for tests.
	 */
	constructor(button, { writeText = (text) => navigator.clipboard.writeText(text), wait = FEEDBACK_MS } = {}) {
		this.button = button;
		this.writeText = writeText;
		this.wait = wait;
		this.label = button.textContent;
	}

	init() {
		this.button.addEventListener('click', () => this.copy());
	}

	async copy() {
		try {
			await this.writeText(this.button.dataset.bsAbcxCopy);
			this.say(this.button.dataset.copied);
		} catch (error) {
			console.error('bs-abcx-test:', error);
			this.say(this.button.dataset.failed);
		}
	}

	/** The button is an aria-live region, so the change is also announced. */
	say(text) {
		this.button.textContent = text;
		window.setTimeout(() => { this.button.textContent = this.label; }, this.wait);
	}
}
