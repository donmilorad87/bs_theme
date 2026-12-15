/**
 * Settings page: fills the browser-voice list from this browser's voices
 * and plays a sample with the chosen voice, speed and pitch.
 */
export class VoicePicker {
	/**
	 * @param {HTMLElement} root The [data-bs-read-page-voice-picker] element.
	 * @param {{synth?: SpeechSynthesis, Utterance?: Function}} deps
	 */
	constructor(root, { synth = globalThis.speechSynthesis, Utterance = globalThis.SpeechSynthesisUtterance } = {}) {
		this.root = root;
		this.synth = synth;
		this.Utterance = Utterance;
		this.select = root.querySelector('select');
		this.testButton = root.querySelector('[data-bs-read-page-test]');
	}

	init() {
		if (!this.synth || !this.Utterance) {
			this.testButton.disabled = true;
			this.fill([]);
			return;
		}
		this.fill(this.synth.getVoices());
		// Chrome loads its voice list after the page; Firefox and Safari have it at once.
		this.synth.addEventListener?.('voiceschanged', () => this.fill(this.synth.getVoices()));
		this.testButton.addEventListener('click', () => this.test());
	}

	/** @param {SpeechSynthesisVoice[]} voices */
	fill(voices) {
		const wanted = this.select.value || this.select.dataset.selected || '';
		const names = voices.map((voice) => voice.name);
		const options = [new Option(this.root.dataset.defaultLabel, '')];
		for (const voice of voices) {
			options.push(new Option(`${voice.name} (${voice.lang})`, voice.name));
		}
		// Keep a saved voice this device does not have, or saving would silently drop it.
		if (wanted !== '' && !names.includes(wanted)) {
			options.push(new Option(`${wanted} ${this.root.dataset.missingLabel}`, wanted));
		}
		this.select.replaceChildren(...options);
		this.select.value = wanted;
	}

	test() {
		const utterance = new this.Utterance(this.root.dataset.sample);
		const voice = this.synth.getVoices().find((candidate) => candidate.name === this.select.value);
		if (voice) {
			utterance.voice = voice;
			utterance.lang = voice.lang;
		}
		utterance.rate = Number(this.root.querySelector('[name$="[browser_rate]"]')?.value) || 1;
		utterance.pitch = Number(this.root.querySelector('[name$="[browser_pitch]"]')?.value ?? 1);
		this.synth.cancel();
		this.synth.speak(utterance);
	}
}

function start() {
	document.querySelectorAll('[data-bs-read-page-voice-picker]').forEach((root) => new VoicePicker(root).init());
}

if (document.readyState === 'loading') {
	document.addEventListener('DOMContentLoaded', start);
} else {
	start();
}
