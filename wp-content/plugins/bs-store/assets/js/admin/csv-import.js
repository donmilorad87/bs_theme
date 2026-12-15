// CSV import: sends the next chunk as soon as the progress page has loaded. Without JavaScript the Continue button does the same.
window.addEventListener('load', () => {
	const form = document.querySelector('[data-bs-store-import-continue]');
	if (form instanceof HTMLFormElement) {
		form.submit();
	}
});
