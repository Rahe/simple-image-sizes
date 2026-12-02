import { test, expect } from '../utils/fixtures';

test( 'creates, updates and deletes a custom size through the media settings', async ( {
	admin,
	page,
	sis,
} ) => {
	await admin.visitAdminPage( 'options-media.php' );
	await page.locator( '#add_size' ).click();
	await page.locator( '.new_size input[type="text"]' ).fill( sis.slug );
	await page.locator( '.new_size .add_size_name' ).click();
	const row = sis.row();
	await row.locator( 'input.w' ).fill( '320' );
	await row.locator( 'input.h' ).fill( '180' );
	await row.locator( 'input.n' ).fill( 'E2E card' );
	await row.locator( 'select.crop' ).selectOption( 'left_top' );
	await row.locator( 'input.show' ).check();
	await sis.saveRow( row );
	await page.reload();
	await expect( sis.row().locator( 'input.w' ) ).toHaveValue( '320' );
	await expect( sis.row().locator( 'select.crop' ) ).toHaveValue(
		'left_top'
	);
	await expect( sis.row().locator( 'input.show' ) ).toBeChecked();

	await sis.row().locator( 'input.w' ).fill( '400' );
	await sis.row().locator( 'input.show' ).uncheck();
	await sis.saveRow( sis.row() );
	await page.reload();
	await expect( sis.row().locator( 'input.w' ) ).toHaveValue( '400' );
	await expect( sis.row().locator( 'input.show' ) ).not.toBeChecked();
	expect( ( await sis.sizes() )[ sis.slug ] ).toMatchObject( {
		w: 400,
		h: 180,
		c: 'left_top',
		n: 'E2E card',
		s: 0,
	} );

	page.once( 'dialog', ( dialog ) => dialog.accept() );
	const deleted = sis.ajax( 'sis_remove_size' );
	await sis.row().locator( '.delete_size' ).click();
	expect( await ( await deleted ).text() ).toBe( '1' );
	await page.reload();
	await expect( sis.row() ).toHaveCount( 0 );
	expect( await sis.sizes() ).not.toHaveProperty( sis.slug );
} );

test( 'exports copyable PHP with the configured crop position', async ( {
	admin,
	page,
	sis,
} ) => {
	await sis.seed( {
		[ sis.slug ]: {
			w: 320,
			h: 180,
			c: 'right_bottom',
			n: 'Card',
			custom: 1,
		},
	} );
	await admin.visitAdminPage( 'options-media.php' );
	await page.locator( '#get_php' ).click();
	await expect( page.locator( '#sis_get_php' ) ).toContainText(
		`add_image_size( '${ sis.slug }', 320, 180, ["right","bottom"] );`
	);
} );

test( 'saves visibility changes without changing dimensions or cropping', async ( {
	admin,
	page,
	sis,
} ) => {
	await sis.seed( {
		[ sis.slug ]: { w: 320, h: 180, c: false, s: 0, n: 'Card', custom: 1 },
	} );
	await admin.visitAdminPage( 'options-media.php' );
	await sis.row().locator( 'input.show' ).check();
	await expect( sis.row().locator( '.add_size' ) ).toBeVisible();
	await sis.saveRow( sis.row() );
	await page.reload();
	await expect( sis.row().locator( 'input.show' ) ).toBeChecked();
	await sis.row().locator( 'input.show' ).uncheck();
	await expect( sis.row().locator( '.add_size' ) ).toBeVisible();
	await sis.saveRow( sis.row() );
	await page.reload();
	await expect( sis.row().locator( 'input.show' ) ).not.toBeChecked();
} );

test( 'refuses duplicate custom names without overwriting the existing size', async ( {
	admin,
	page,
	sis,
} ) => {
	await sis.seed( { [ sis.slug ]: { w: 320, h: 180, custom: 1 } } );
	await admin.visitAdminPage( 'options-media.php' );
	await page.locator( '#add_size' ).click();
	await page.locator( '.new_size input[type="text"]' ).fill( sis.slug );
	const dialog = page.waitForEvent( 'dialog' );
	const click = page.locator( '.new_size .add_size_name' ).click();
	const alert = await dialog;
	expect( alert.message() ).toContain( 'already registered' );
	await alert.accept();
	await click;
	await expect( sis.row() ).toHaveCount( 1 );
	expect( ( await sis.sizes() )[ sis.slug ] ).toMatchObject( {
		w: 320,
		h: 180,
	} );
} );

test( 'refuses native size names before creating a row', async ( {
	admin,
	page,
} ) => {
	await admin.visitAdminPage( 'options-media.php' );
	await page.locator( '#add_size' ).click();
	await page.locator( '.new_size input[type="text"]' ).fill( 'thumbnail' );
	const dialog = page.waitForEvent( 'dialog' );
	const click = page.locator( '.new_size .add_size_name' ).click();
	const alert = await dialog;
	expect( alert.message() ).toContain( "Don't use the basic WordPress" );
	await alert.accept();
	await click;
	await expect( page.locator( '.new_size' ) ).toBeVisible();
} );

test( 'persists a disabled crop through the standard Save Changes form', async ( {
	admin,
	page,
	sis,
} ) => {
	await sis.seed( { [ sis.slug ]: { w: 300, h: 200, c: true, custom: 1 } } );
	await admin.visitAdminPage( 'options-media.php' );
	await sis.row().locator( 'select.crop' ).selectOption( '0' );
	await page
		.getByRole( 'button', { name: 'Save Changes', exact: true } )
		.click();
	await expect(
		page.locator( '#setting-error-settings_updated' )
	).toBeVisible();
	await page.reload();
	await expect( sis.row().locator( 'select.crop' ) ).toHaveValue( '0' );
	expect( ( await sis.sizes() )[ sis.slug ].c ).toBe( false );
} );
