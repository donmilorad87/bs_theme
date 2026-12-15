/**
 * BS Read Page — audio player (WordPress Interactivity API).
 *
 * The <audio> element does the playing; this store mirrors its state into
 * the block context so the buttons, slider and clock follow it.
 */
import { store, getContext, getElement } from '@wordpress/interactivity';
import { formatClock } from 'bs-read-page/clock';

const { state } = store('bs/read-page', {
	actions: {
		toggle() {
			const audio = playerAudio();
			if (!audio.paused) {
				audio.pause();
				return;
			}
			getContext().started = true;
			audio.play().catch((error) => {
				// eslint-disable-next-line no-console
				console.error('[bs-read-page] Playback failed:', error);
			});
		},
		stop() {
			const context = getContext();
			const audio = playerAudio();
			audio.pause();
			audio.currentTime = 0;
			context.started = false;
			showTime(context, 0);
		},
		seek(event) {
			playerAudio().currentTime = Number(event.target.value);
		},
		setSpeed(event) {
			playerAudio().playbackRate = Number(event.target.value) || 1;
		},
		onPlay() {
			showPlaying(getContext(), true);
		},
		onPause() {
			showPlaying(getContext(), false);
		},
		onTime() {
			showTime(getContext(), getElement().ref.currentTime);
		},
		onMetadata() {
			const context = getContext();
			const duration = getElement().ref.duration;
			// The file knows its length better than the estimate stored on the server.
			if (Number.isFinite(duration) && duration > 0) {
				context.duration = Math.floor(duration);
				context.totalText = formatClock(duration);
			}
		},
	},
});

function playerAudio() {
	return getElement().ref.closest('.bs-read-page').querySelector('audio');
}

function showPlaying(context, isPlaying) {
	context.isPlaying = isPlaying;
	context.playLabel = isPlaying ? state.labels.pause : state.labels.play;
}

function showTime(context, seconds) {
	context.current = Math.floor(seconds);
	context.currentText = formatClock(seconds);
}
