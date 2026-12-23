/**
 * ESLint flat config: reuse the official WordPress rules from @wordpress/scripts.
 *
 * Note the path ends in .cjs: @wordpress/scripts ships no eslint.config.js,
 * so requiring ".js" would fail the first time `npm run lint:js` runs.
 */
const wordpress = require( '@wordpress/scripts/config/eslint.config.cjs' );

module.exports = [
	...wordpress,
	{
		// view.js is a script module: WordPress' import map supplies
		// @wordpress/interactivity at runtime, so it is not an npm dependency.
		settings: {
			'import/core-modules': [ '@wordpress/interactivity' ],
		},
	},
];
