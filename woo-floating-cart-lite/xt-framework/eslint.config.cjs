/**
 * ESLint: the wp-scripts defaults, plus project choices.
 */
const wpConfig = require( '@wordpress/scripts/config/eslint.config.cjs' );

module.exports = [
	...wpConfig,
	// tests/demo-network: Node scripts for the local demo network (WP-CLI, Playwright), not shipped.
	{
		ignores: [
			'packages/admin/dev/build/**',
			'docs/**',
			'src/**',
			'includes/**',
			'examples/**',
			'tests/demo-network/**',
		],
	},
	{
		rules: {
			// Short JSX ternaries read better than extracted helpers here.
			'no-nested-ternary': 'off',
		},
	},
	{
		files: [ '**/*.test.ts', '**/*.test.tsx' ],
		rules: { 'jsdoc/check-tag-names': [ 'error', { definedTags: [ 'jest-environment' ] } ] },
	},
	{
		files: [ 'tests/e2e/**', 'packages/admin/dev/**' ],
		rules: { 'import/no-extraneous-dependencies': 'off' },
	},
];
