/**
 * BS A/B/X Test — admin entry point: starts the pages table on the edit form,
 * the "Copy" buttons next to test addresses, and asks before a test is deleted.
 */
import { VariantList } from 'bs-abcx-test/admin-variant-list';
import { CopyButton } from 'bs-abcx-test/admin-copy-button';

function start() {
	document.querySelectorAll('.bs-abcx-variants').forEach((table) => new VariantList(table.closest('form')).init());

	document.querySelectorAll('[data-bs-abcx-copy]').forEach((button) => new CopyButton(button).init());

	document.querySelectorAll('form[data-bs-abcx-confirm]').forEach((form) => {
		form.addEventListener('submit', (event) => {
			if (!window.confirm(form.dataset.bsAbcxConfirm)) {
				event.preventDefault();
			}
		});
	});
}

if (document.readyState === 'loading') {
	document.addEventListener('DOMContentLoaded', start);
} else {
	start();
}
