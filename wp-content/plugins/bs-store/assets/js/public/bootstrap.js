// Store pages and the mini-cart: loaded as an ES module wherever the store or the mini-cart is shown.
// Settings (API address, nonce, texts) come from WordPress as JSON next to the module.
import CartClient from './classes/CartClient.js';
import Announcer from './classes/Announcer.js';
import MiniCart from './classes/MiniCart.js';
import AddToCart from './classes/AddToCart.js';
import CartPage from './classes/CartPage.js';
import CombinationPicker from './classes/CombinationPicker.js';
import Gallery from './classes/Gallery.js';
import StoreForms from './classes/StoreForms.js';
import Tabs from './classes/Tabs.js';
import StoreSearch from './classes/StoreSearch.js';

const dataBlock = document.getElementById('wp-script-module-data-bs-store-public');
const config = dataBlock ? JSON.parse(dataBlock.textContent) : null;

if (config) {
	const client = new CartClient(config);
	const announcer = new Announcer(document);
	new MiniCart(document, config.i18n).init();
	new AddToCart(document, client, announcer, config.i18n, config.goToCart ? config.cart : '').init();

	const cartPage = document.querySelector('[data-bs-store-cart-page]');
	if (cartPage) {
		new CartPage(cartPage, client, announcer, config.i18n).init();
	}

	if (document.querySelector('form[data-bs-store-form], [data-bs-store-address], [data-bs-store-focus-on-load]')) {
		new StoreForms(document, config, announcer).init();
	}

	const product = document.querySelector('[data-bs-store-product]');
	const gallery = product && product.querySelector('[data-bs-store-gallery]');
	if (gallery) {
		new Gallery(gallery, product).init();
	}
	if (product && product.querySelector('[data-bs-store-combinations]')) {
		new CombinationPicker(product, config.i18n).init();
	}
	document.querySelectorAll('[data-bs-store-tabs]').forEach((details) => new Tabs(details).init());
	document.querySelectorAll('form.bs-store-search').forEach((form) => new StoreSearch(form, config).init());

	// One read of the cart fills the mini-cart count and the cart page. Outside the store it is skipped while this
	// browser last saw an empty cart, so the header's mini-cart does not cost every visitor a request on every page.
	const known = MiniCart.stored();
	const storePage = document.body.classList.contains('bs-store-page');
	const read = storePage || known === null || known > 0 ? client.get() : Promise.resolve();
	read.catch(() => {
		const status = document.querySelector('[data-bs-store-cart-status]');
		if (status) {
			status.textContent = config.i18n.failed;
		}
	});
}
