import shared from '../../eslint.config.mjs';

/**
 * Customizer build extends the shared config but relaxes `no-this-alias`.
 * The customizer code uses WP's classic prototype-pattern controls where
 * `const self = this` inside callbacks is the documented idiom; converting
 * to arrow functions can change the surrounding `this` in subtle ways.
 */
export default [
	...shared,
	{
		files: ['**/*.js', '**/*.ts'],
		rules: {
			'@typescript-eslint/no-this-alias': 'off',
		},
	},
];
