// Order page: the product picker of the "Add a product" form and its combination list (the cart rule editor's gift
// combinations class). Loaded as an ES module on the order page only.
import ProductPicker from './product/classes/ProductPicker.js';
import GiftCombinations from './cart-rule/classes/GiftCombinations.js';

document.querySelectorAll('[data-bs-store-picker]').forEach((element) => new ProductPicker(element).init());
document.querySelectorAll('[data-bs-store-gift]').forEach((element) => new GiftCombinations(element).init());
