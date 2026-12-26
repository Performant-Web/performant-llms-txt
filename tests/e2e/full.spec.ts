import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import { forgetOurOptions, runDueCron, runJobQueue } from './utils/debug-log';
import { setPluginStatus } from './utils/main-flow';

// The llms-full.txt preview's main flow (F12): build the preview, see the text, and nothing is public.
const SCREEN = 'options-general.php?page=performant-llms-txt';

test.describe( 'llms-full.txt preview', () => {
	test.afterEach( () => {
		forgetOurOptions();
	} );

	test.beforeEach( async ( { requestUtils } ) => {
		await setPluginStatus( requestUtils, 'inactive' );
		forgetOurOptions();
		await setPluginStatus( requestUtils, 'active' );
	} );

	test( 'the preview shows the text and /llms-full.txt answers 404', async ( { admin, page, request } ) => {
		test.setTimeout( 240_000 );
		await admin.visitAdminPage( SCREEN );
		await expect( page.getByText( 'llms-full.txt is off.' ) ).toBeVisible();
		await page.getByRole( 'button', { name: 'Build llms-full.txt preview' } ).click();
		const box = page.getByRole( 'textbox', { name: 'llms-full.txt' } );
		await expect
			.poll( async () => {
				runJobQueue();
				runDueCron();
				await page.reload().catch( () => undefined );
				await page.waitForLoadState( 'load' );
				return ( await box.count() ) > 0 && ( await box.inputValue() ).startsWith( '# ' );
			}, { timeout: 120_000, intervals: [ 3_000 ] } )
			.toBe( true );
		await expect( page.getByText( /built .*, \d+ pages?/ ) ).toBeVisible();
		await expect( page.getByRole( 'button', { name: 'Switch off' } ) ).toBeVisible();
		const response = await request.get( '/llms-full.txt', { failOnStatusCode: false } );
		expect( response.status() ).toBe( 404 );

		// Tick the switch: the build runs again and the file answers.
		await page.getByRole( 'checkbox', { name: /Publish llms-full\.txt at/ } ).check();
		await expect
			.poll( async () => {
				runJobQueue();
				runDueCron();
				const answer = await request.get( '/llms-full.txt', { failOnStatusCode: false } );
				return answer.status() === 200 && ( await answer.text() ).startsWith( '# ' );
			}, { timeout: 120_000, intervals: [ 3_000 ] } )
			.toBe( true );
		const live = await request.get( '/llms-full.txt' );
		expect( live.headers()[ 'x-performant-llms' ] ).toBe( 'full' );
		expect( live.headers()[ 'content-type' ] ).toContain( 'text/plain' );
	} );
} );
