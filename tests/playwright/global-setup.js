import { execFile } from 'node:child_process';
import { promisify } from 'node:util';
import wordpressSetup from '@wordpress/scripts/config/playwright/global-setup.js';

const run = promisify( execFile );

export default async function globalSetup( config ) {
	// Finish installation and account preparation before WordPress authentication.
	// An HTTP readiness probe can succeed while wp-env is still preparing the site.
	process.stdout.write(
		'Preparing the dedicated WordPress e2e environment...\n'
	);
	await run( 'npm', [ 'run', 'env:start-e2e' ], { timeout: 180_000 } );
	await wordpressSetup( config );
}
