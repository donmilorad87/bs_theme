// Product page: the editor's tabs, the product pickers and the image list. Loaded as an ES module on the product page only.
import ProductTabs from './classes/ProductTabs.js';
import ProductPicker from './classes/ProductPicker.js';
import ProductImages from './classes/ProductImages.js';

const form = document.querySelector('[data-bs-store-product-form]');
if (form) {
	new ProductTabs(form).init();
}
document.querySelectorAll('[data-bs-store-picker]').forEach((element) => new ProductPicker(element).init());
document.querySelectorAll('[data-bs-store-images]').forEach((element) => new ProductImages(element).init());
