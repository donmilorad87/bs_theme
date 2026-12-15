import { fileURLToPath } from 'node:url';

// The modules import each other by their WordPress script-module id (so WordPress
// can version the URLs); map those ids back to files for the tests.
const moduleFile = (name) => fileURLToPath(new URL(`./blocks/blackjack-calculator/${name}.js`, import.meta.url));

export default {
	resolve: {
		alias: {
			'bs-blackjack-calculator/engine': moduleFile('engine'),
			'bs-blackjack-calculator/view-model': moduleFile('view-model'),
		},
	},
};
