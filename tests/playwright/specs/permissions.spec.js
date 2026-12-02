import { randomUUID } from 'node:crypto';
import { test, expect } from '../utils/fixtures';

test( 'an editor cannot access the media settings', async ( {
	admin,
	browser,
	baseURL,
	requestUtils,
} ) => {
	// The WordPress helper completes any pending database upgrade after core switches.
	await admin.visitAdminPage( 'index.php' );
	const username = `sis-editor-${ randomUUID().slice( 0, 8 ) }`;
	const password = randomUUID();
	const administrator = await requestUtils.rest( {
		path: '/wp/v2/users/me',
	} );
	const user = await requestUtils.createUser( {
		username,
		password,
		email: `${ username }@example.test`,
		roles: [ 'editor' ],
	} );
	const context = await browser.newContext( {
		baseURL,
		storageState: { cookies: [], origins: [] },
	} );
	try {
		const page = await context.newPage();
		await page.goto( '/wp-login.php' );
		await page.locator( '#user_login' ).fill( username );
		await page.locator( '#user_pass' ).fill( password );
		await page.locator( '#wp-submit' ).click();
		await expect( page ).toHaveURL( /\/wp-admin\// );
		await page.goto( '/wp-admin/options-media.php' );
		await expect( page.locator( '.wp-die-message' ) ).toContainText(
			'not allowed'
		);
		await expect( page.locator( '#add_size' ) ).toHaveCount( 0 );
		const nonce = await page.request.get( '/wp-admin/admin-ajax.php', {
			params: { action: 'rest-nonce' },
		} );
		expect( nonce.ok() ).toBeTruthy();
		const settings = await page.request.get(
			`${ requestUtils.storageState.rootURL }wp/v2/settings`,
			{ headers: { 'X-WP-Nonce': await nonce.text() } }
		);
		expect( settings.status() ).toBe( 403 );
	} finally {
		await context.close();
		await requestUtils.rest( {
			path: `/wp/v2/users/${ user.id }`,
			method: 'DELETE',
			params: { force: true, reassign: administrator.id },
		} );
	}
} );
