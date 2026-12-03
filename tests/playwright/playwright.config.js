import path from 'node:path';
import { defineConfig } from '@playwright/test';
import baseConfig from '@wordpress/scripts/config/playwright.config.js';

process.env.WP_BASE_URL ??= 'http://localhost:8889';

export default defineConfig( {
	...baseConfig,
	workers: 1,
	retries: 0,
	timeout: 60_000,
	globalSetup: path.resolve(
		process.cwd(),
		'tests/playwright/global-setup.js'
	),
	use: {
		...baseConfig.use,
		baseURL: process.env.WP_BASE_URL,
	},
	webServer: undefined,
} );
