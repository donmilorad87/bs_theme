/**
 * HTML-safe string helpers used across admin bundles.
 *
 * Single responsibility: escape strings for HTML text / attribute
 * contexts. No DOM state, no I/O.
 */

export function escapeHtml(text: string): string {
	const div = document.createElement('div');
	div.appendChild(document.createTextNode(text));
	return div.innerHTML;
}

export function escapeAttr(value: string | number | null | undefined): string {
	if (value === null || value === undefined) {
		return '';
	}
	return String(value)
		.replaceAll('&', '&amp;')
		.replaceAll('"', '&quot;')
		.replaceAll("'", '&#39;')
		.replaceAll('<', '&lt;')
		.replaceAll('>', '&gt;');
}
