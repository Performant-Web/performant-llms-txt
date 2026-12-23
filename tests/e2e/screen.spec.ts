import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import { forgetOurOptions, runJobQueue, wpCli } from './utils/debug-log';
import { setPluginStatus } from './utils/main-flow';

// The screen's main flow (F2, F8): the empty state, Build preview, Rebuild now, Keep data.
const SCREEN = 'options-general.php?page=performant-llms-txt';

// Runs the queued build, then reports whether `done` holds. Polled, so a build queued a moment later still runs.
async function untilBuilt( done: () => Promise< boolean > ): Promise< void > {
	await expect
		.poll( async () => {
			runJobQueue();
			return done();
		}, { timeout: 60_000, intervals: [ 2_000 ] } )
		.toBe( true );
}

test.describe( 'Screen', () => {
	test.beforeEach( async ( { requestUtils } ) => {
		await setPluginStatus( requestUtils, 'inactive' );
		forgetOurOptions();
		await setPluginStatus( requestUtils, 'active' );
	} );

	test( 'builds a preview, rebuilds it and keeps the Keep data choice', async ( { admin, page } ) => {
		await admin.visitAdminPage( SCREEN );
		await expect( page.locator( '[data-perfllms-notice]' ) ).toContainText( 'Nothing is published yet.' );
		await expect( page.getByText( 'No llms.txt yet. Build a preview to see exactly what would be public.' ) ).toBeVisible();

		await page.getByRole( 'button', { name: 'Build preview' } ).click();
		const file = page.getByRole( 'textbox', { name: 'llms.txt' } );
		await untilBuilt( () => file.isVisible() );
		await expect( file ).toHaveValue( /^# / );
		await expect( page.getByText( /^Built .*, \d+ pages?$/ ) ).toBeVisible();

		await page.getByRole( 'button', { name: 'Rebuild now' } ).click();
		await untilBuilt( () => page.getByRole( 'button', { name: 'Rebuild now' } ).isEnabled() );
		await expect( file ).toHaveValue( /^# / );

		const keep = page.getByLabel( 'Keep data when the plugin is deleted' );
		await expect( keep ).not.toBeChecked();
		await keep.check();
		await page.waitForLoadState( 'load' );
		await page.reload();
		await expect( keep ).toBeChecked();
		wpCli( 'option delete perfllms_file' );
	} );

	test( 'saves post types and leaves a page out and puts it back', async ( { admin, page, requestUtils } ) => {
		test.setTimeout( 240_000 );
		const title = `Secret nook ${ Date.now() }`;
		const created = await requestUtils.createPage( { title, content: 'Hidden.', status: 'publish' } );
		await admin.visitAdminPage( SCREEN );
		await page.getByRole( 'button', { name: 'Build preview' } ).click();
		const file = page.getByRole( 'textbox', { name: 'llms.txt' } );
		await untilBuilt( () => file.isVisible() );
		await expect( file ).toHaveValue( new RegExp( title ) );

		await page.getByLabel( 'Page address or ID' ).fill( created.link );
		await page.getByRole( 'button', { name: 'Leave out' } ).click();
		await expect( page.getByText( 'ID ' + created.id ) ).toBeVisible( { timeout: 60_000 } );
		await expect
			.poll( async () => {
				runJobQueue();
				await page.reload();
				return ( await file.inputValue() ).includes( title );
			}, { timeout: 90_000, intervals: [ 3_000 ] } )
			.toBe( false );

		await page.getByRole( 'button', { name: 'Put back' } ).click();
		await expect( page.getByText( 'No page is left out.' ) ).toBeVisible( { timeout: 60_000 } );

		await page.getByLabel( 'Page address or ID' ).fill( 'http://localhost:8888/not-a-page-here' );
		await page.getByRole( 'button', { name: 'Leave out' } ).click();
		await expect( page.getByText( 'No page was found for that address or ID.' ) ).toBeVisible();

		const posts = page.getByLabel( 'Posts', { exact: true } );
		await posts.uncheck();
		await page.getByRole( 'button', { name: 'Save changes' } ).click();
		await expect( page.getByLabel( 'Posts', { exact: true } ) ).not.toBeChecked( { timeout: 60_000 } );
		wpCli( 'option delete perfllms_file' );
	} );
} );
