/**
 * "Generate" button next to a voucher code: fills the field with 8 random characters, as thirty bees does
 * (letters and digits without O and 0, which are easy to mix up).
 */
export default class CodeGenerator {
	static CHARACTERS = 'ABCDEFGHIJKLMNPQRSTUVWXYZ123456789';

	static LENGTH = 8;

	/**
	 * @param {HTMLButtonElement} button Button whose data-bs-store-generate-code holds the id of the code field.
	 */
	constructor(button) {
		this.button = button;
		this.field = document.getElementById(button.dataset.bsStoreGenerateCode);
	}

	init() {
		if (!this.field) {
			window.console.error('[bs-store] Code field not found for the generate button');
			return;
		}
		this.button.addEventListener('click', () => {
			this.field.value = CodeGenerator.code();
			this.field.focus();
		});
	}

	/** A random code. */
	static code() {
		const random = new Uint32Array(CodeGenerator.LENGTH);
		window.crypto.getRandomValues(random);
		return [...random].map((value) => CodeGenerator.CHARACTERS[value % CodeGenerator.CHARACTERS.length]).join('');
	}
}
