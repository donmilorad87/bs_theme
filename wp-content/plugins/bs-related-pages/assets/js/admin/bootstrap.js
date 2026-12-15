/**
 * BS Related Pages — admin entry point: starts the search field of the box on the post edit screen.
 */
import { PageFilter } from 'bs-related-pages/admin-page-filter';

function start() {
	document.querySelectorAll('.bs-related-pages-box').forEach((box) => {
		const search = box.querySelector('.bs-related-pages-box__search');
		if (search) {
			new PageFilter(search, Array.from(box.querySelectorAll('.bs-related-pages-box__item'))).init();
		}
	});
}

if (document.readyState === 'loading') {
	document.addEventListener('DOMContentLoaded', start);
} else {
	start();
}
