// Cart rule editor: its tabs, the product and customer pickers, the code generator and the gift's combinations.
// Loaded as an ES module on the cart rule editor only; tabs and pickers are the product editor's classes.
import ProductTabs from '../product/classes/ProductTabs.js';
import ProductPicker from '../product/classes/ProductPicker.js';
import CodeGenerator from './classes/CodeGenerator.js';
import GiftCombinations from './classes/GiftCombinations.js';

const form = document.querySelector('[data-bs-store-cart-rule-form]');
if (form) {
	new ProductTabs(form).init();
}
document.querySelectorAll('[data-bs-store-picker]').forEach((element) => new ProductPicker(element).init());
document.querySelectorAll('[data-bs-store-generate-code]').forEach((button) => new CodeGenerator(button).init());
document.querySelectorAll('[data-bs-store-gift]').forEach((element) => new GiftCombinations(element).init());
