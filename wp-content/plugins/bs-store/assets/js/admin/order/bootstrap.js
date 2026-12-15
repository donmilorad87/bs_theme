// Order screens (add new order, order page): every product or customer picker on the page.
// Loaded as an ES module; the picker is the product editor's class.
import ProductPicker from '../product/classes/ProductPicker.js';

document.querySelectorAll('[data-bs-store-picker]').forEach((element) => new ProductPicker(element).init());
