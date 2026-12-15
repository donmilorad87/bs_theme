import { describe, it, expect, beforeEach, vi } from 'vitest';
import { SpeechPlayer, splitSentences } from '../../assets/js/public/speech.js';
import { VoicePicker } from '../../assets/js/admin/classes/VoicePicker.js';

const voices = [
	{ name: 'Anna', lang: 'de-DE' },
	{ name: 'Daniel', lang: 'en-GB' },
];

function fakeSynth() {
	return { spoken: [], getVoices: () => voices, speak: vi.fn(function speak(u) { this.spoken.push(u); }), cancel: vi.fn(), pause: vi.fn(), resume: vi.fn() };
}
class Utterance {
	constructor(text) {
		this.text = text;
	}
}

function player({ text = 'First sentence. Second one!', voice = 'Daniel' } = {}) {
	document.body.innerHTML = `
		<div class="bs-read-page bs-read-page--speech" hidden data-voice="${voice}" data-rate="1.2" data-pitch="0.8" data-label-play="Play" data-label-pause="Pause">
			<button class="bs-read-page__play" aria-label="Play"></button>
			<button class="bs-read-page__stop" hidden></button>
			<select class="bs-read-page__speed"><option value="1">1x</option><option value="2">2x</option></select>
			<progress class="bs-read-page__progress" value="0" max="1"></progress>
			<script type="application/json" class="bs-read-page__text">${JSON.stringify(text)}</script>
		</div>`;
	return document.querySelector('.bs-read-page');
}

describe('splitSentences', () => {
	it('splits on sentence ends', () => {
		expect(splitSentences('One. Two! Three?')).toEqual(['One.', 'Two!', 'Three?']);
	});
	it('breaks a long sentence between words, never inside one', () => {
		const pieces = splitSentences('aaa bbb ccc ddd.', 7);
		expect(pieces).toEqual(['aaa bbb', 'ccc', 'ddd.']);
	});
	it('returns nothing for empty text', () => {
		expect(splitSentences('')).toEqual([]);
	});
});

describe('SpeechPlayer', () => {
	let synth;
	beforeEach(() => {
		synth = fakeSynth();
	});
	const make = (options) => {
		const root = player(options);
		const instance = new SpeechPlayer(root, { synth, Utterance, lang: 'en-US' });
		instance.init();
		return { root, instance };
	};

	it('stays hidden when the browser cannot speak', () => {
		const root = player();
		new SpeechPlayer(root, { synth: undefined, Utterance: undefined }).init();
		expect(root.hidden).toBe(true);
	});

	it('speaks the first sentence with the chosen voice, rate and pitch', () => {
		const { root } = make();
		root.querySelector('.bs-read-page__play').click();

		expect(root.hidden).toBe(false);
		expect(synth.spoken[0].text).toBe('First sentence.');
		expect(synth.spoken[0].voice).toBe(voices[1]);
		expect(synth.spoken[0].rate).toBeCloseTo(1.2);
		expect(synth.spoken[0].pitch).toBeCloseTo(0.8);
		expect(root.classList.contains('bs-read-page--playing')).toBe(true);
		expect(root.querySelector('.bs-read-page__play').getAttribute('aria-label')).toBe('Pause');
	});

	it('falls back to the page language when the visitor lacks the chosen voice', () => {
		const { root } = make({ voice: 'Not Installed' });
		root.querySelector('.bs-read-page__play').click();

		expect(synth.spoken[0].voice).toBeUndefined();
		expect(synth.spoken[0].lang).toBe('en-US');
	});

	it('moves through the sentences, updates progress and resets at the end', () => {
		const { root } = make();
		root.querySelector('.bs-read-page__play').click();
		synth.spoken[0].onend();
		expect(synth.spoken[1].text).toBe('Second one!');
		expect(root.querySelector('progress').value).toBe(0.5);

		synth.spoken[1].onend();
		expect(root.classList.contains('bs-read-page--playing')).toBe(false);
		expect(root.querySelector('.bs-read-page__stop').hidden).toBe(true);
	});

	it('pauses and resumes', () => {
		const { root } = make();
		const play = root.querySelector('.bs-read-page__play');
		play.click();
		play.click();
		expect(synth.pause).toHaveBeenCalled();
		expect(play.getAttribute('aria-label')).toBe('Play');
		play.click();
		expect(synth.resume).toHaveBeenCalled();
	});

	it('stop cancels and does not speak the next sentence', () => {
		const { root } = make();
		root.querySelector('.bs-read-page__play').click();
		root.querySelector('.bs-read-page__stop').click();
		synth.spoken[0].onend();

		expect(synth.cancel).toHaveBeenCalled();
		expect(synth.spoken).toHaveLength(1);
	});

	it('the speed select multiplies the configured rate from the next sentence', () => {
		const { root } = make();
		const speed = root.querySelector('.bs-read-page__speed');
		root.querySelector('.bs-read-page__play').click();
		speed.value = '2';
		speed.dispatchEvent(new Event('change'));
		synth.spoken[0].onend();

		expect(synth.spoken[1].rate).toBeCloseTo(2.4);
	});
});

describe('VoicePicker', () => {
	function picker(selected = '') {
		document.body.innerHTML = `
			<table data-bs-read-page-voice-picker data-sample="Sample." data-default-label="Default" data-missing-label="(missing)">
				<tr><td><select data-selected="${selected}"><option value="">Default</option></select>
				<button type="button" data-bs-read-page-test></button>
				<input name="s[browser_rate]" value="1.5"><input name="s[browser_pitch]" value="0.5"></td></tr>
			</table>`;
		return document.querySelector('[data-bs-read-page-voice-picker]');
	}

	it('lists this browser\'s voices and selects the saved one', () => {
		const root = picker('Daniel');
		new VoicePicker(root, { synth: fakeSynth(), Utterance }).init();
		const select = root.querySelector('select');

		expect([...select.options].map((option) => option.value)).toEqual(['', 'Anna', 'Daniel']);
		expect(select.value).toBe('Daniel');
	});

	it('keeps a saved voice that this device does not have', () => {
		const root = picker('Zarvox');
		new VoicePicker(root, { synth: fakeSynth(), Utterance }).init();

		expect(root.querySelector('select').value).toBe('Zarvox');
	});

	it('tests with the chosen voice, speed and pitch', () => {
		const root = picker('Anna');
		const synth = fakeSynth();
		new VoicePicker(root, { synth, Utterance }).init();
		root.querySelector('[data-bs-read-page-test]').click();

		expect(synth.spoken[0]).toMatchObject({ text: 'Sample.', voice: voices[0], rate: 1.5, pitch: 0.5 });
	});
});
