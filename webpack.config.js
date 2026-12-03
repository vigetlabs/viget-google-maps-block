/**
 * External dependencies
 */
const path = require( 'path' );
const RemoveEmptyScriptsPlugin = require( 'webpack-remove-empty-scripts' );
const [
	scriptConfig,
	moduleConfig,
] = require( '@wordpress/scripts/config/webpack.config' );

// Blocks are discovered from src/blocks/**/block.json. The editor sidebar is the only extra entry.
module.exports = [
	{
		...scriptConfig,
		entry: async () => ( {
			...( await scriptConfig.entry() ),
			'editor/index': path.resolve(
				process.cwd(),
				'src/editor/index.js'
			),
		} ),
		plugins: [ ...scriptConfig.plugins, new RemoveEmptyScriptsPlugin() ],
	},
	moduleConfig,
];
