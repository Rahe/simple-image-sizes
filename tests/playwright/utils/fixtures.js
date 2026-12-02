import path from 'node:path';
import { randomUUID } from 'node:crypto';
import { test as base, expect } from '@wordpress/e2e-test-utils-playwright';

export const test = base.extend( {
	sis: [
		async ( { requestUtils, page }, runTest ) => {
			const original = ( await requestUtils.getSiteSettings() )
				.custom_image_sizes;
			const mediaIds = [];
			const slug = `sis-e2e-${ randomUUID().slice( 0, 8 ) }`;
			const helpers = {
				slug,
				async seed( sizes ) {
					await requestUtils.updateSiteSettings( {
						custom_image_sizes: { ...original, ...sizes },
					} );
				},
				async sizes() {
					return ( await requestUtils.getSiteSettings() )
						.custom_image_sizes;
				},
				row( name = slug ) {
					return page.locator( '.form-table tr' ).filter( {
						has: page.locator(
							`input[name="image_name"][value="${ name }"]`
						),
					} );
				},
				async saveRow( row ) {
					const response = helpers.ajax( 'sis_add_size' );
					await row.locator( '.add_size' ).click();
					expect( await ( await response ).json() ).toBe( 1 );
				},
				ajax( action ) {
					return page.waitForResponse( ( response ) => {
						const request = response.request();
						return (
							response.url().includes( '/admin-ajax.php' ) &&
							new URLSearchParams( request.postData() || '' ).get(
								'action'
							) === action
						);
					} );
				},
				async upload() {
					const media = await requestUtils.uploadMedia(
						path.join(
							process.cwd(),
							'tests/playwright/fixtures/image.png'
						)
					);
					mediaIds.push( media.id );
					return media;
				},
				async media( id ) {
					return requestUtils.rest( {
						path: `/wp/v2/media/${ id }?context=edit`,
					} );
				},
			};
			try {
				await runTest( helpers );
			} finally {
				for ( const id of mediaIds ) {
					await requestUtils.deleteMedia( id );
				}
				await requestUtils.updateSiteSettings( {
					custom_image_sizes: original,
				} );
			}
		},
		{ auto: true },
	],
} );

export { expect };
