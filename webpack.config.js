const defaultConfig = require( '@wordpress/scripts/config/webpack.config' );
const path = require( 'path' );

module.exports = {
	...defaultConfig,
	entry: {
		'template-editor/index': path.resolve(
			__dirname,
			'src/js/template-editor/index.js'
		),
		'sidebar-panel/index': path.resolve(
			__dirname,
			'src/js/sidebar-panel/index.js'
		),
	},
	output: {
		...defaultConfig.output,
		path: path.resolve( __dirname, 'build' ),
		clean: false, // SAFETY: never auto-delete files
	},
};
