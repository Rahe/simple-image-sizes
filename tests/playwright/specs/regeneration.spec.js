import { test, expect } from '../utils/fixtures';

test( 'regenerates only the selected size from media settings', async ( {
	admin,
	page,
	sis,
} ) => {
	await sis.seed( { [ sis.slug ]: { w: 160, h: 90, c: true, custom: 1 } } );
	const media = await sis.upload();
	const before = ( await sis.media( media.id ) ).media_details.sizes;
	expect( before[ sis.slug ] ).toMatchObject( { width: 160, height: 90 } );
	await sis.seed( {
		[ sis.slug ]: { w: 220, h: 110, c: 'left_top', custom: 1 },
	} );
	await admin.visitAdminPage( 'options-media.php' );
	for ( const checkbox of await page
		.locator( '#sis_sizes input.thumbnails' )
		.all() ) {
		await checkbox.uncheck();
	}
	await page
		.locator( `#sis_sizes input.thumbnails[value="${ sis.slug }"]` )
		.check();
	await page.locator( '#ajax_thumbnail_rebuild' ).click();
	await expect( page.locator( '.regenerate_message' ) ).toContainText(
		'Done.'
	);
	const after = ( await sis.media( media.id ) ).media_details.sizes;
	expect( after[ sis.slug ] ).toMatchObject( { width: 220, height: 110 } );
	expect( after.thumbnail ).toEqual( before.thumbnail );
} );

test( 'regenerates an image from the media library row action', async ( {
	admin,
	page,
	sis,
} ) => {
	const media = await sis.upload();
	await sis.seed( {
		[ sis.slug ]: { w: 240, h: 120, c: 'right_bottom', custom: 1 },
	} );
	await admin.visitAdminPage( 'upload.php?mode=list' );
	const row = page.locator( `#post-${ media.id }` );
	await row.hover();
	const regenerated = sis.ajax( 'sis_rebuild_image' );
	await row.getByRole( 'link', { name: 'Regenerate thumbnails' } ).click();
	expect( await ( await regenerated ).json() ).not.toHaveProperty( 'error' );
	await expect( row.locator( '.title em' ) ).toContainText( 'regenerated' );
	expect(
		( await sis.media( media.id ) ).media_details.sizes[ sis.slug ]
	).toMatchObject( { width: 240, height: 120 } );
} );

test( 'regenerates selected media through the bulk action', async ( {
	admin,
	page,
	sis,
} ) => {
	const media = await sis.upload();
	await sis.seed( { [ sis.slug ]: { w: 200, h: 100, c: true, custom: 1 } } );
	await admin.visitAdminPage( 'upload.php?mode=list' );
	await page.locator( `#cb-select-${ media.id }` ).check();
	await page
		.locator( '#bulk-action-selector-top' )
		.selectOption( 'sis-regenerate' );
	const regenerated = sis.ajax( 'sis_rebuild_image' );
	await page.locator( '#doaction' ).click();
	expect( await ( await regenerated ).json() ).not.toHaveProperty( 'error' );
	expect(
		( await sis.media( media.id ) ).media_details.sizes[ sis.slug ]
	).toMatchObject( { width: 200, height: 100 } );
} );
