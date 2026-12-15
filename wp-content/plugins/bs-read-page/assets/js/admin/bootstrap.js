/**
 * BS Read Page — admin entry point: starts the meta box on the post edit screen.
 */
import { AjaxClient } from 'bs-read-page/admin-ajax-client';
import { MetaBox } from 'bs-read-page/admin-meta-box';

function start() {
	document.querySelectorAll('.bs-read-page-box').forEach((root) => {
		const client = new AjaxClient({ url: root.dataset.ajaxUrl, nonce: root.dataset.nonce, postId: root.dataset.postId });
		new MetaBox(root, client).init();
	});
}

if (document.readyState === 'loading') {
	document.addEventListener('DOMContentLoaded', start);
} else {
	start();
}
