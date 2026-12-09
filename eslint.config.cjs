/**
 * ESLint config: WordPress defaults plus project exceptions.
 */
const wordpress = require( '@wordpress/scripts/config/eslint.config.cjs' );

module.exports = [
	...wordpress,
	{
		files: [ 'admin/src/**/*.js', 'admin/pro__premium_only/src/**/*.js' ],
		languageOptions: {
			globals: { window: 'readonly', document: 'readonly' },
		},
		rules: {
			// The stable names don't exist in WP 6.3 (our minimum); the experimental aliases do.
			'@wordpress/no-unsafe-wp-apis': [
				'error',
				{
					'@wordpress/components': [
						'__experimentalToggleGroupControl',
						'__experimentalToggleGroupControlOption',
						'__experimentalToggleGroupControlOptionIcon',
					],
				},
			],
		},
	},
	{
		ignores: [ 'build/**', 'vendor/**', 'node_modules/**' ],
	},
];
