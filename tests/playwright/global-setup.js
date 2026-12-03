import { execFile } from 'node:child_process';
import { promisify } from 'node:util';
import wordpressSetup from '@wordpress/scripts/config/playwright/global-setup.js';

const run = promisify( execFile );

export default async function globalSetup( config ) {
	// Finish installation and account preparation before WordPress authentication.
	// An HTTP readiness probe can succeed while wp-env is still preparing the site.
	process.stdout.write( 'Preparing the WordPress test environment...\n' );
	await run( 'npm', [ 'run', 'env:start-tests' ], { timeout: 180_000 } );
	// PHPUnit reinstalls this shared database without the plugin: reset the site.
	await run(
		'npx',
		[ 'wp-env', 'clean', 'development', '--config=./.wp-env.test.json' ],
		{ timeout: 180_000 }
	);
	await wordpressSetup( config );
}
