// Booking form on the page of a bookable product. Uses the store's API address and nonce (the settings block of
// BS Store's public script, printed on every store page).
import BookingForm from './classes/BookingForm.js';

const dataBlock = document.getElementById('wp-script-module-data-bs-store-public');
const config = dataBlock ? JSON.parse(dataBlock.textContent) : null;

if (config) {
	document.querySelectorAll('form[data-bs-store-booking]').forEach((form) => {
		new BookingForm(form, config).init();
	});
}
