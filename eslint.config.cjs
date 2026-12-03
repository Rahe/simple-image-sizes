const wpConfig = require( '@wordpress/scripts/config/eslint.config.cjs' );

module.exports = [
	...wpConfig,
	{
		files: [ 'assets/src/js/**/*.js' ],
		languageOptions: {
			globals: {
				jQuery: 'readonly',
				_: 'readonly',
				ajaxurl: 'readonly',
				sis: 'readonly',
				alert: 'readonly',
				confirm: 'readonly',
			},
		},
		settings: {
			// Provided by WordPress as an external script, not installed.
			'import/core-modules': [ 'jquery' ],
		},
	},
	{
		// Baseline the legacy jQuery files. New files stay fully enforced.
		files: [
			'assets/src/js/attachments.js',
			'assets/src/js/featured.js',
			'assets/src/js/sis.js',
		],
		rules: {
			camelcase: 'off',
			eqeqeq: 'off',
			'no-alert': 'off',
			'no-redeclare': 'off',
			'no-shadow': 'off',
			'no-unused-vars': 'off',
			'no-var': 'off',
			'object-shorthand': 'off',
			'@wordpress/no-unused-vars-before-return': 'off',
		},
	},
];
