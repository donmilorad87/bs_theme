/**
 * Shared ESLint flat-config for every Vite build under
 * wp-content/themes/blazing-sun/assets/*.
 *
 * Each build's local eslint.config.mjs imports + re-exports this base.
 * One source of truth for the "no `any`, no implicit any, no unsafe
 * casts" policy.
 *
 * Type-aware rules apply only to .ts/.tsx files (post-migration).
 * Legacy .js files are linted with the un-typed strict ruleset until
 * they're renamed to .ts.
 */

import js from '@eslint/js';
import tseslint from 'typescript-eslint';
import importPlugin from 'eslint-plugin-import';
import unicorn from 'eslint-plugin-unicorn';

const sharedGlobals = {
	window: 'readonly',
	document: 'readonly',
	navigator: 'readonly',
	console: 'readonly',
	fetch: 'readonly',
	URL: 'readonly',
	URLSearchParams: 'readonly',
	HTMLElement: 'readonly',
	HTMLInputElement: 'readonly',
	HTMLButtonElement: 'readonly',
	HTMLFormElement: 'readonly',
	HTMLImageElement: 'readonly',
	FormData: 'readonly',
	Event: 'readonly',
	CustomEvent: 'readonly',
	MutationObserver: 'readonly',
	IntersectionObserver: 'readonly',
	localStorage: 'readonly',
	sessionStorage: 'readonly',
	wp: 'readonly',
};

const sharedPlugins = {
	import: importPlugin,
	unicorn,
};

const sharedRules = {
	'@typescript-eslint/no-explicit-any': 'error',
	'@typescript-eslint/no-non-null-assertion': 'error',
	'@typescript-eslint/no-unused-vars': [
		'error',
		{ argsIgnorePattern: '^_', varsIgnorePattern: '^_', caughtErrorsIgnorePattern: '^_' },
	],
	// Project codebase intentionally uses explicit bounded for-loops (NASA-style).
	'@typescript-eslint/prefer-for-of': 'off',
	// Constructor-only classes are valid here — they capture init side-effects.
	'@typescript-eslint/no-extraneous-class': 'off',
	'import/no-default-export': 'off',
	'import/order': [
		'error',
		{
			groups: [['builtin', 'external'], 'internal', ['parent', 'sibling', 'index']],
			'newlines-between': 'always',
			alphabetize: { order: 'asc', caseInsensitive: true },
		},
	],
	'unicorn/prefer-node-protocol': 'error',
	'unicorn/no-useless-undefined': 'error',
	'unicorn/prefer-string-replace-all': 'error',
	'unicorn/prefer-array-some': 'error',
};

const typedRules = {
	...sharedRules,
	// Strict no-unsafe family — TypeScript-only.
	'@typescript-eslint/no-unsafe-assignment': 'error',
	'@typescript-eslint/no-unsafe-call': 'error',
	'@typescript-eslint/no-unsafe-member-access': 'error',
	'@typescript-eslint/no-unsafe-return': 'error',
	'@typescript-eslint/no-unsafe-argument': 'error',
	// Type imports / consistency
	'@typescript-eslint/consistent-type-imports': [
		'error',
		{ prefer: 'type-imports', fixStyle: 'separate-type-imports' },
	],
	'@typescript-eslint/consistent-type-exports': 'error',
	'@typescript-eslint/no-import-type-side-effects': 'error',
	// OOP preferences
	'@typescript-eslint/explicit-member-accessibility': [
		'error',
		{ accessibility: 'explicit', overrides: { constructors: 'no-public' } },
	],
	'@typescript-eslint/prefer-readonly': 'error',
	'@typescript-eslint/method-signature-style': ['error', 'property'],
	// Modern syntax
	'@typescript-eslint/prefer-nullish-coalescing': 'error',
	'@typescript-eslint/prefer-optional-chain': 'error',
	'@typescript-eslint/prefer-reduce-type-parameter': 'error',
	'@typescript-eslint/prefer-string-starts-ends-with': 'error',
	'@typescript-eslint/switch-exhaustiveness-check': 'error',
};

export default tseslint.config(
	{
		ignores: ['**/dist/**', '**/node_modules/**', '**/*.cjs', '**/vite.config.js'],
	},
	js.configs.recommended,
	{
		files: ['**/*.ts', '**/*.tsx', '**/*.mts'],
		extends: [...tseslint.configs.strictTypeChecked, ...tseslint.configs.stylisticTypeChecked],
		plugins: sharedPlugins,
		languageOptions: {
			ecmaVersion: 2023,
			sourceType: 'module',
			parserOptions: { projectService: true },
			globals: sharedGlobals,
		},
		rules: typedRules,
	},
	{
		files: ['**/*.js', '**/*.mjs'],
		extends: [...tseslint.configs.strict, ...tseslint.configs.stylistic],
		plugins: sharedPlugins,
		languageOptions: {
			ecmaVersion: 2023,
			sourceType: 'module',
			globals: sharedGlobals,
		},
		rules: sharedRules,
	},
	{
		files: ['**/*.test.ts', '**/*.spec.ts', '**/*.test.js'],
		rules: {
			'@typescript-eslint/no-non-null-assertion': 'off',
			'@typescript-eslint/explicit-member-accessibility': 'off',
			// Tests routinely instantiate classes for constructor side effects
			// (DOM event binding); the variable itself is unused but the
			// construction call is the test fixture.
			'@typescript-eslint/no-unused-vars': 'off',
		},
	},
);
