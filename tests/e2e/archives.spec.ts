import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import { forgetOurOptions, runDueCron, runJobQueue } from './utils/debug-log';
import { setPluginStatus } from './utils/main-flow';

// The Archives part's main flow (F13): tick "List archives", keep category, Save, the file ends with ## Archives.
const SCREEN = 'options-general.php?page=performant-llms-txt';

test.describe( 'Archives', () => {
	test.afterEach( () => {
		forgetOurOptions();
	} );

	test.beforeEach( async ( { requestUtils } ) => {
		await setPluginStatus( requestUtils, 'inactive' );
		forgetOurOptions();
		await setPluginStatus( requestUtils, 'active' );
	} );

	test( 'a saved archives choice shows in the file', async ( { admin, page } ) => {
		test.setTimeout( 240_000 );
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
		await fileUntil( ( text ) => text.startsWith( '# ' ) );

		const form = page.locator( 'form[data-perfllms-kind="archives"]' );
		await form.getByLabel( 'List archives in llms.txt' ).check();
		await expect( form.getByLabel( /Categories/ ) ).toBeChecked();
		await form.getByRole( 'button', { name: 'Save' } ).click();
		await fileUntil( ( text ) => /## Archives\n\n- \[/.test( text ) );
	} );
} );
