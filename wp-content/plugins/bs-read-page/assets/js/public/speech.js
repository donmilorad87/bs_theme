/**
 * BS Read Page — browser-voice player (Web Speech API, no audio file).
 *
 * The text is spoken sentence by sentence: Chrome cuts off one long
 * utterance after about 15 seconds, and short pieces give a progress bar.
 */

const MAX_PIECE_CHARS = 220;

/**
 * Splits text into sentence-sized pieces no longer than maxChars.
 *
 * @param {string} text
 * @param {number} maxChars
 * @return {string[]}
 */
export function splitSentences(text, maxChars = MAX_PIECE_CHARS) {
	const sentences = text.match(/[^.!?…]+[.!?…]*\s*/gu) || [];
	const pieces = [];
	for (const sentence of sentences) {
		let current = '';
		for (const word of sentence.trim().split(/\s+/u)) {
			const candidate = current === '' ? word : `${current} ${word}`;
			if (current !== '' && candidate.length > maxChars) {
				pieces.push(current);
				current = word;
			} else {
				current = candidate;
			}
		}
		if (current !== '') {
			pieces.push(current);
		}
	}
	return pieces;
}

export class SpeechPlayer {
	/**
	 * @param {HTMLElement} root The .bs-read-page--speech element.
	 * @param {{synth?: SpeechSynthesis, Utterance?: Function, lang?: string}} deps
	 */
	constructor(root, { synth = globalThis.speechSynthesis, Utterance = globalThis.SpeechSynthesisUtterance, lang = document.documentElement.lang } = {}) {
		this.root = root;
		this.synth = synth;
		this.Utterance = Utterance;
		this.lang = lang;
		this.pieces = splitSentences(JSON.parse(root.querySelector('.bs-read-page__text')?.textContent || '""'));
		this.index = 0;
		this.speed = 1;
		this.state = 'stopped';
		this.playButton = root.querySelector('.bs-read-page__play');
		this.stopButton = root.querySelector('.bs-read-page__stop');
		this.progress = root.querySelector('.bs-read-page__progress');
	}

	/** Shows the player when the browser can speak; it stays hidden otherwise. */
	init() {
		if (!this.synth || !this.Utterance || this.pieces.length === 0) {
			return;
		}
		this.root.hidden = false;
		this.playButton.addEventListener('click', () => this.toggle());
		this.stopButton.addEventListener('click', () => this.stop());
		this.root.querySelector('.bs-read-page__speed')?.addEventListener('change', (event) => this.setSpeed(Number(event.target.value) || 1));
		// Speech would otherwise keep going after the visitor leaves the page.
		globalThis.addEventListener('pagehide', () => this.synth.cancel());
	}

	toggle() {
		if (this.state === 'playing') {
			this.synth.pause();
			this.show('paused');
		} else if (this.state === 'paused') {
			this.synth.resume();
			this.show('playing');
		} else {
			this.index = 0;
			this.show('playing');
			this.speakNext();
		}
	}

	stop() {
		this.show('stopped');
		this.index = 0;
		this.synth.cancel();
		this.progress.value = 0;
	}

	/** Takes effect from the next sentence; the one being spoken cannot change speed. */
	setSpeed(speed) {
		this.speed = speed;
	}

	speakNext() {
		if (this.state === 'stopped') {
			return;
		}
		if (this.index >= this.pieces.length) {
			this.stop();
			return;
		}
		const utterance = new this.Utterance(this.pieces[this.index]);
		const voice = this.synth.getVoices().find((candidate) => candidate.name === this.root.dataset.voice);
		if (voice) {
			utterance.voice = voice;
			utterance.lang = voice.lang;
		} else if (this.lang) {
			utterance.lang = this.lang;
		}
		utterance.rate = (Number(this.root.dataset.rate) || 1) * this.speed;
		utterance.pitch = Number(this.root.dataset.pitch ?? 1);
		utterance.onend = () => {
			this.index += 1;
			this.progress.value = this.index / this.pieces.length;
			this.speakNext();
		};
		utterance.onerror = (event) => {
			// stop() cancels the queue on purpose; anything else is a real failure.
			if (event.error !== 'canceled' && event.error !== 'interrupted') {
				// eslint-disable-next-line no-console
				console.error('[bs-read-page] Speech failed:', event.error);
				this.stop();
			}
		};
		this.synth.speak(utterance);
	}

	show(state) {
		this.state = state;
		const playing = state === 'playing';
		this.root.classList.toggle('bs-read-page--playing', playing);
		this.playButton.setAttribute('aria-label', playing ? this.root.dataset.labelPause : this.root.dataset.labelPlay);
		this.stopButton.hidden = state === 'stopped';
	}
}

function start() {
	document.querySelectorAll('.bs-read-page--speech').forEach((root) => new SpeechPlayer(root).init());
}

if (document.readyState === 'loading') {
	document.addEventListener('DOMContentLoaded', start);
} else {
	start();
}
