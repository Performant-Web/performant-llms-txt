import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import { forgetOurOptions, runDueCron, runJobQueue, wpCli } from './utils/debug-log';
import { lab } from './utils/lab';
import { setPluginStatus } from './utils/main-flow';

// The Markdown copies tab's main flow (F4, F2, F8): the switch, the check after it, the copy, llms.txt's links.
const SCREEN = 'options-general.php?page=performant-llms-txt';

test.describe( 'Markdown copies', () => {
	test.beforeEach( async ( { requestUtils } ) => {
		await setPluginStatus( requestUtils, 'inactive' );
		forgetOurOptions();
		await setPluginStatus( requestUtils, 'active' );
		lab( 'on' );
	} );

	test.afterEach( () => {
		wpCli( 'option delete perfllms_file perfllms_lab_live perfllms_lab_live_md' );
		lab( 'off' );
	} );

	test( 'the switch publishes the copies, links llms.txt to them, and unpublishes them', async ( { admin, page, playwright, baseURL } ) => {
		test.setTimeout( 240_000 );
		const visitor = await playwright.request.newContext( { baseURL, storageState: { cookies: [], origins: [] } } );

		// llms.txt first, so ticking the switch rebuilds it with the copies' addresses.
		await admin.visitAdminPage( SCREEN );
		await page.getByRole( 'button', { name: 'Build preview' } ).click();
		await expect
			.poll( async () => {
				// The lab blocks WP-Cron's loopback spawn, so run a WP-Cron fallback build here as well.
				runJobQueue();
				runDueCron();
				return page.getByRole( 'textbox', { name: 'llms.txt' } ).isVisible();
			}, { timeout: 60_000, intervals: [ 2_000 ] } )
			.toBe( true );
		// The lab answers the site's own requests only once the preview is built (live-check.spec does the same).
		wpCli( 'option update perfllms_lab_live live' );
		wpCli( 'option update perfllms_lab_live_md live' );
		await page.getByLabel( 'Publish llms.txt at' ).check();
		const header = page.locator( '[data-perfllms-notice]' ).first();
		await expect
			.poll( async () => {
				// The lab blocks WP-Cron's loopback spawn, so run a WP-Cron fallback build here as well.
				runJobQueue();
				runDueCron();
				return ( await header.textContent() ) ?? '';
			}, { timeout: 120_000, intervals: [ 3_000 ] } )
			.toContain( 'llms.txt is live with' );

		await admin.visitAdminPage( SCREEN + '&tab=markdown' );
		const example = await page.locator( '[data-perfllms-empty="markdown"] a' ).getAttribute( 'href' );
		expect( example ).toMatch( /\.md$/ );
		await page.getByLabel( 'Publish a Markdown copy of every listed page' ).check();
		await expect
			.poll( async () => {
				// The lab blocks WP-Cron's loopback spawn, so run a WP-Cron fallback build here as well.
				runJobQueue();
				runDueCron();
				return ( await header.textContent() ) ?? '';
			}, { timeout: 120_000, intervals: [ 3_000 ] } )
			.toContain( 'Markdown copies are live.' );
		await expect( page.locator( '[data-perfllms-live="md"]' ) ).toContainText( 'Live state: Live' );

		const copy = await visitor.get( example as string );
		expect( copy.status() ).toBe( 200 );
		expect( copy.headers()[ 'content-type' ] ).toContain( 'text/markdown' );
		expect( await copy.text() ).toMatch( /^# / );

		const file = await visitor.get( '/llms.txt' );
		expect( file.status() ).toBe( 200 );
		expect( await file.text() ).toContain( `(${ example })` );

		await page.getByLabel( 'Publish a Markdown copy of every listed page' ).uncheck();
		await expect( page.locator( '[data-perfllms-empty="markdown"]' ) ).toBeVisible();
		expect( ( await visitor.get( example as string ) ).status() ).toBe( 404 );
		await visitor.dispose();
	} );
} );
