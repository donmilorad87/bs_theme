/**
 * BS Exit Popup — public entry point: opens the page's popup when the visitor is about to leave.
 */
import { ExitIntent } from 'bs-exit-popup/exit-intent';

/** localStorage or sessionStorage; a stand-in that remembers nothing when the browser blocks storage. */
function storage(name) {
	try {
		return window[name];
	} catch (error) {
		console.warn('[bs-exit-popup] storage is blocked; the popup may show on every page:', error);
		return { getItem: () => null, setItem: () => {} };
	}
}

function start() {
	const dialog = document.getElementById('bs-exit-popup');
	if (!dialog || typeof dialog.showModal !== 'function') {
		return;
	}
	// A click on the dimmed area around the popup closes it.
	dialog.addEventListener('click', (event) => {
		if (event.target === dialog) {
			dialog.close();
		}
	});
	if ('preview' in dialog.dataset) {
		dialog.showModal();
		return;
	}

	const repeatDays = Number(dialog.dataset.repeatDays);
	const intent = new ExitIntent({
		// 0 days = once per browser session.
		storage: storage(repeatDays === 0 ? 'sessionStorage' : 'localStorage'),
		delaySeconds: Number(dialog.dataset.delaySeconds),
		repeatDays: repeatDays === 0 ? Infinity : repeatDays,
		loadedAt: Date.now(),
	});
	const listeners = new AbortController();

	function show() {
		if (dialog.open || !intent.mayShow(Date.now())) {
			return;
		}
		dialog.showModal();
		intent.markShown(Date.now());
		listeners.abort();
	}

	document.addEventListener(
		'mouseout',
		(event) => {
			if (intent.isLeavingByMouse(event)) {
				show();
			}
		},
		{ signal: listeners.signal }
	);
	if (window.matchMedia('(hover: none)').matches) {
		window.addEventListener(
			'scroll',
			() => {
				if (intent.isLeavingByScroll(window.scrollY, window.innerHeight)) {
					show();
				}
			},
			{ passive: true, signal: listeners.signal }
		);
	}
}

if (document.readyState === 'loading') {
	document.addEventListener('DOMContentLoaded', start);
} else {
	start();
}
