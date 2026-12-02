import { test, expect } from '../utils/fixtures';

test( 'ability changes are reflected in media settings', async ( {
	admin,
	page,
	sis,
	requestUtils,
} ) => {
	const index = await requestUtils.rest( { path: '/' } );
	test.skip(
		! index.namespaces.includes( 'wp-abilities/v1' ),
		'WordPress Abilities API is not available.'
	);
	const endpoint = '/wp-abilities/v1/abilities/simple-image-sizes';
	await requestUtils.rest( {
		path: `${ endpoint }/create-size/run`,
		method: 'POST',
		data: {
			input: {
				name: sis.slug,
				width: 320,
				height: 180,
				crop: 'left_top',
			},
		},
	} );
	await admin.visitAdminPage( 'options-media.php' );
	await expect( sis.row().locator( 'input.w' ) ).toHaveValue( '320' );
	await requestUtils.rest( {
		path: `${ endpoint }/update-size/run`,
		method: 'POST',
		data: { input: { name: sis.slug, width: 400 } },
	} );
	await page.reload();
	await expect( sis.row().locator( 'input.w' ) ).toHaveValue( '400' );
	await expect( sis.row().locator( 'select.crop' ) ).toHaveValue(
		'left_top'
	);
	await requestUtils.rest( {
		path: `${ endpoint }/delete-size/run`,
		method: 'DELETE',
		params: { 'input[name]': sis.slug },
	} );
	await page.reload();
	await expect( sis.row() ).toHaveCount( 0 );
} );
