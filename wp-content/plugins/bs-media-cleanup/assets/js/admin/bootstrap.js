/**
 * BS Media Cleanup — admin entry point: starts the "select all" box of the unused files table.
 */
import { SelectAll } from 'bs-media-cleanup/admin-select-all';

function start() {
	const master = document.getElementById('bs-media-cleanup-all');
	if (master) {
		new SelectAll(master, Array.from(document.querySelectorAll('.bs-media-cleanup-id'))).init();
	}
}

if (document.readyState === 'loading') {
	document.addEventListener('DOMContentLoaded', start);
} else {
	start();
}
