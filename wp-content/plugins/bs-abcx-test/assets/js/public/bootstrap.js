/**
 * BS A/B/X Test — front-end entry point: starts the tracker with the settings WordPress printed for this page.
 */
import { Tracker } from 'bs-abcx-test/tracker-class';

const settings = document.getElementById('wp-script-module-data-bs-abcx-test/tracker');
if (settings) {
	try {
		new Tracker(JSON.parse(settings.textContent)).start();
	} catch (error) {
		console.error('bs-abcx-test:', error);
	}
}
