import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import { forgetOurOptions, runDueCron, runJobQueue } from './utils/debug-log';
import { setPluginStatus } from './utils/main-flow';

// The Titles and notes section's main flow (F10): save a title, see it in the file, remove it.
const SCREEN = 'options-general.php?page=performant-llms-txt';

test.describe( 'Titles and notes', () => {
	test.afterEach( () => {
		forgetOurOptions();
	} );

	test.beforeEach( async ( { requestUtils } ) => {
		await setPluginStatus( requestUtils, 'inactive' );
		forgetOurOptions();
		await setPluginStatus( requestUtils, 'active' );
	} );

	test( 'a saved title shows in the file and Remove puts the page\'s own back', async ( { admin, page, requestUtils } ) => {
		test.setTimeout( 240_000 );
		const own = 'Entries spec own page';
		const mine = 'Entries spec my title';
		const created = await requestUtils.createPage( { title: own, content: 'Body.', status: 'publish' } );
		try {
			await admin.visitAdminPage( SCREEN );
			await page.getByRole( 'button', { name: 'Build preview' } ).click();
			const file = page.getByRole( 'textbox', { name: 'llms.txt' } );
			const fileUntil = ( holds: ( text: string ) => boolean ) =>
				expect
					.poll( async () => {
						runJobQueue();
						runDueCron();
						await page.reload().catch( () => undefined );
						await page.waitForLoadState( 'load' );
						return ( await file.count() ) > 0 && holds( await file.inputValue() );
					}, { timeout: 90_000, intervals: [ 3_000 ] } )
					.toBe( true );
			await fileUntil( ( text ) => text.includes( `[${ own }]` ) );

			await page.getByLabel( 'Page address or ID' ).last().fill( String( created.id ) );
			await page.getByLabel( 'Title', { exact: true } ).fill( mine );
			await page.getByRole( 'button', { name: 'Save', exact: true } ).first().click();
			await expect( page.getByText( 'ID ' + created.id ) ).toBeVisible( { timeout: 60_000 } );
			await fileUntil( ( text ) => text.includes( `[${ mine }]` ) && ! text.includes( `[${ own }]` ) );

			await page.getByRole( 'button', { name: 'Remove' } ).click();
			await expect( page.getByText( 'No titles or notes changed.' ) ).toBeVisible( { timeout: 60_000 } );
			await fileUntil( ( text ) => text.includes( `[${ own }]` ) );
		} finally {
			await requestUtils.rest( { method: 'DELETE', path: `/wp/v2/pages/${ created.id }`, params: { force: true } } );
		}
	} );
} );
