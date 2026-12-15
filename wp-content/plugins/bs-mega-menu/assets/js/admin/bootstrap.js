/**
 * BS Mega Menu — admin entry point: starts the builder on the Mega Menu page.
 */
import { TreeStore } from 'bs-mega-menu/admin-tree-store';
import { AjaxClient } from 'bs-mega-menu/admin-ajax-client';
import { Builder } from 'bs-mega-menu/admin-builder';

function start() {
	document.querySelectorAll('.bs-mega-menu-builder').forEach((root) => {
		const client = new AjaxClient({ url: root.dataset.ajaxUrl, nonce: root.dataset.nonce });
		const createStore = (tree) => new TreeStore(tree);
		new Builder(root, createStore(JSON.parse(root.dataset.tree || '[]')), client, createStore).init();
	});
}

if (document.readyState === 'loading') {
	document.addEventListener('DOMContentLoaded', start);
} else {
	start();
}
