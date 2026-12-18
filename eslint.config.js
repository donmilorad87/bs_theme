import js from '@eslint/js';
import globals from 'globals';

// Lints the browser code that is not part of a Vite build (block editor/view scripts of the theme, the bs-* plugins'
// assets) and the repo's Node scripts and tests. Each Vite build under assets/*/vite has its own stricter TypeScript
// config (assets/eslint.config.mjs), run by its own `npm run lint` in the CI JS jobs.
export default [
	{
		ignores: [
			'**/node_modules/',
			'**/vendor/',
			'release/',
			'.graphify/',
			'docker/phpmyadmin/',
			'wp-content/themes/ipsum/',
			'wp-content/uploads/',
			'wp-content/themes/blazing-sun/assets/',
			'**/*.min.js',
		],
	},
	js.configs.recommended,
	// `const { key, ...rest } = obj` drops `key` on purpose.
	{ rules: { 'no-unused-vars': [ 'error', { ignoreRestSiblings: true } ] } },
	{
		files: [ 'wp-content/themes/blazing-sun/includes/**/*.js', 'wp-content/plugins/bs-*/**/*.js' ],
		languageOptions: {
			ecmaVersion: 'latest',
			sourceType: 'module',
			globals: { ...globals.browser, wp: 'readonly', jQuery: 'readonly' },
		},
		rules: { eqeqeq: 'error', 'prefer-const': 'error', 'no-var': 'error' },
	},
	{
		files: [ 'wp-content/plugins/bs-store/assets/js/notify/sw.js' ],
		languageOptions: { globals: { ...globals.serviceworker } },
	},
	{
		files: [ 'tests/**', 'scripts/**', '*.config.js' ],
		languageOptions: { sourceType: 'module', globals: { ...globals.node } },
	},
	{
		// Vitest + jsdom specs of the plugins.
		files: [ 'wp-content/plugins/bs-*/tests/**/*.js' ],
		languageOptions: { sourceType: 'module', globals: { ...globals.browser, ...globals.node } },
	},
];
