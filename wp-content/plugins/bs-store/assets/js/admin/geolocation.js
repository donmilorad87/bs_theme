// Preferences → Geolocation: "Select all" / "Select none" for the country checkboxes.
document.addEventListener('click', (event) => {
	const button = event.target instanceof Element ? event.target.closest('[data-bs-store-geo-check]') : null;
	const list = document.querySelector('[data-bs-store-geo-countries]');
	if (!button || !list) {
		return;
	}
	const checked = button.getAttribute('data-bs-store-geo-check') === 'all';
	list.querySelectorAll('input[type="checkbox"]').forEach((box) => {
		box.checked = checked;
	});
});

// MaxMind Geolocation: "Upload database" stays disabled until a file is chosen (as in thirty bees).
document.addEventListener('change', (event) => {
	const input = event.target instanceof HTMLInputElement && event.target.matches('[data-bs-store-geo-file]') ? event.target : null;
	const button = input ? input.form.querySelector('[data-bs-store-geo-upload]') : null;
	if (button) {
		button.disabled = !input.files || input.files.length === 0;
	}
});
