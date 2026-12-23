/**
 * ESLint flat config: reuse the official WordPress rules from @wordpress/scripts.
 *
 * Note the path ends in .cjs: @wordpress/scripts ships no eslint.config.js,
 * so requiring ".js" would fail the first time `npm run lint:js` runs.
 */
module.exports = require( '@wordpress/scripts/config/eslint.config.cjs' );
