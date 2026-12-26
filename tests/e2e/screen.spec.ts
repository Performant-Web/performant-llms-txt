import type { Page } from '@playwright/test';
import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import { forgetOurOptions, runDueCron, runJobQueue, wpCli } from './utils/debug-log';
import { lab } from './utils/lab';
import { setPluginStatus } from './utils/main-flow';

// The screen's main flow (F2, F8): the empty state, Build preview, Rebuild now, Keep data.
const SCREEN = 'options-general.php?page=performant-llms-txt';

// Runs the queued build, then reports whether `done` holds. Polled, so a build queued a moment later still runs.
// The lab blocks WP-Cron's loopback spawn, so a build dispatched on WP-Cron runs only through runDueCron().
// No reload here: after the publish switch the screen itself waits for the build, checks once, then reloads.
async function untilBuilt( done: () => Promise< boolean > ): Promise< void > {
	await expect
		.poll( async () => {
			runJobQueue();
			runDueCron();
			return done();
		}, { timeout: 60_000, intervals: [ 2_000 ] } )
		.toBe( true );
}

// The screen reloads itself when a build ends, which can abort ours; the poll simply tries again.
async function reloadQuietly( page: Page ): Promise< void > {
	await page.reload().catch( () => undefined );
	await page.waitForLoadState( 'load' );
}

async function buildAndRebuild( page: Page ): Promise< void > {
	await page.getByRole( 'button', { name: 'Build preview' } ).click();
	await expect( page.locator( '[data-perfllms-progress]' ) ).toContainText( 'Building llms.txt:' );
	const file = page.getByRole( 'textbox', { name: 'llms.txt' } );
	await untilBuilt( () => file.isVisible() );
	const blogname = wpCli( 'option get blogname' ).trim();
	expect( ( await file.inputValue() ).startsWith( `# ${ blogname }` ) ).toBe( true );
	const builtLine = page.getByText( /^Built .*, \d+ pages?$/ );
	await expect( builtLine ).toBeVisible();
	const before = await builtLine.textContent();

	// Built lines carry the time, so a click that does nothing leaves the line as it was.
	// Waits are awaited with the click, so a failed assertion below never leaves one pending.
	const [ queued ] = await Promise.all( [
		page.waitForResponse( ( r ) => r.url().includes( '/performant-llms/v1/build' ) && r.request().method() === 'POST' ),
		page.waitForEvent( 'load' ), // The screen reloads itself after the click.
		page.getByRole( 'button', { name: 'Rebuild now' } ).click(),
	] );
	expect( queued.status() ).toBe( 202 );
	await expect
		.poll( async () => {
			runJobQueue();
			await reloadQuietly( page );
			return ( await builtLine.count() ) > 0 && ( await builtLine.textContent() ) !== before;
		}, { timeout: 90_000, intervals: [ 3_000 ] } )
		.toBe( true );
}

test.describe( 'Screen', () => {
	// A failure mid-test must leave nothing for the specs after it.
	test.afterEach( () => {
		forgetOurOptions();
	} );

	test.beforeEach( async ( { requestUtils } ) => {
		await setPluginStatus( requestUtils, 'inactive' );
		forgetOurOptions();
		await setPluginStatus( requestUtils, 'active' );
	} );

	test( 'builds a preview, rebuilds it and keeps the Keep data choice', async ( { admin, page } ) => {
		await admin.visitAdminPage( SCREEN );
		await expect( page.locator( '[data-perfllms-notice]' ) ).toContainText( 'Nothing is published yet.' );
		await expect( page.getByText( 'No llms.txt yet. Build a preview to see exactly what would be public.' ) ).toBeVisible();

		// Seconds in the time format, so a rebuild in the same minute still changes the "Built" line.
		const timeFormat = wpCli( 'option get time_format' ).trim();
		wpCli( "option update time_format 'g:i:s a'" );
		try {
			await buildAndRebuild( page );
		} finally {
			wpCli( `option update time_format '${ timeFormat }'` );
		}

		const keep = page.getByLabel( 'Keep data when the plugin is deleted' );
		await expect( keep ).not.toBeChecked();
		const [ saved ] = await Promise.all( [
			page.waitForResponse( ( r ) => r.url().includes( '/performant-llms/v1/settings' ) && r.request().method() === 'POST' ),
			page.waitForEvent( 'load' ), // The screen reloads itself after a save.
			keep.check(),
		] );
		expect( saved.ok() ).toBe( true );
		await expect( keep ).toBeChecked();
	} );

	test( 'saves post types and leaves a page out and puts it back', async ( { admin, page, requestUtils } ) => {
		test.setTimeout( 240_000 );
		const title = 'Secret nook screen-spec';
		const created = await requestUtils.createPage( { title, content: 'Hidden.', status: 'publish' } );
		try {
			await admin.visitAdminPage( SCREEN );
			await page.getByRole( 'button', { name: 'Build preview' } ).click();
			const file = page.getByRole( 'textbox', { name: 'llms.txt' } );
			await untilBuilt( () => file.isVisible() );
			await expect( file ).toHaveValue( new RegExp( title ) );

			// Polls with reloads, running the queue, until the file box's text satisfies `holds`.
			const fileUntil = ( holds: ( text: string ) => boolean ) =>
				expect
					.poll( async () => {
						runJobQueue();
						await reloadQuietly( page );
						return holds( await file.inputValue() );
					}, { timeout: 90_000, intervals: [ 3_000 ] } )
					.toBe( true );

			await page.locator( '#perfllms-left-out-page' ).fill( created.link );
			await page.getByRole( 'button', { name: 'Leave out' } ).click();
			await expect( page.getByText( 'ID ' + created.id ) ).toBeVisible( { timeout: 60_000 } );
			await fileUntil( ( text ) => ! text.includes( title ) );

			await page.getByRole( 'button', { name: 'Put back' } ).click();
			await expect( page.getByText( 'No page is left out.' ) ).toBeVisible( { timeout: 60_000 } );

			await page.locator( '#perfllms-left-out-page' ).fill( 'http://localhost:8888/not-a-page-here' );
			await page.getByRole( 'button', { name: 'Leave out' } ).click();
			await expect( page.getByText( 'No page was found for that address or ID.' ) ).toBeVisible();

			// Untick Posts: the rebuilt file loses its section. Tick it again: the section and the setting return.
			await fileUntil( ( text ) => text.includes( '## Posts' ) );
			const posts = page.getByLabel( 'Posts', { exact: true } );
			await posts.uncheck();
			await page.getByRole( 'button', { name: 'Save changes' } ).click();
			await expect( page.getByLabel( 'Posts', { exact: true } ) ).not.toBeChecked( { timeout: 60_000 } );
			await fileUntil( ( text ) => ! text.includes( '## Posts' ) );

			await page.getByLabel( 'Posts', { exact: true } ).check();
			await page.getByRole( 'button', { name: 'Save changes' } ).click();
			await expect( page.getByLabel( 'Posts', { exact: true } ) ).toBeChecked( { timeout: 60_000 } );
			await fileUntil( ( text ) => text.includes( '## Posts' ) );
		} finally {
			await requestUtils.rest( { method: 'DELETE', path: `/wp/v2/pages/${ created.id }`, params: { force: true } } );
		}
	} );

	test( 'publishes llms.txt with the switch and unpublishes it', async ( { admin, page, request } ) => {
		test.setTimeout( 240_000 );
		// The check that follows the switch asks the site for its own llms.txt; the lab answers it.
		lab( 'on' );
		await admin.visitAdminPage( SCREEN );
		await page.getByRole( 'button', { name: 'Build preview' } ).click();
		await untilBuilt( () => page.getByRole( 'textbox', { name: 'llms.txt' } ).isVisible() );
		const body = await page.getByRole( 'textbox', { name: 'llms.txt' } ).inputValue();

		wpCli( 'option update perfllms_lab_live live' );
		const publish = page.getByLabel( 'Publish llms.txt at' );
		await expect( publish ).not.toBeChecked();
		const [ saved ] = await Promise.all( [
			page.waitForResponse( ( r ) => r.url().includes( '/performant-llms/v1/llms' ) && r.request().method() === 'POST' ),
			publish.check(), // The screen reloads once the build it starts has ended; the poll below runs it.
		] );
		expect( saved.ok() ).toBe( true );
		let seen = '';
		await untilBuilt( async () => {
			seen = ( await page.locator( '[data-perfllms-notice]' ).first().textContent() ) ?? '';
			return seen.includes( 'llms.txt is live with' );
		} ).catch( ( e ) => {
			const jobs = wpCli( 'action-scheduler list --group=performant-llms-txt --fields=hook,status,claim_id --format=csv' ).trim();
			throw new Error( `Last notice: "${ seen.trim() }" / on=${ wpCli( 'option get perfllms_llms_on' ).trim() } / jobs: ${ jobs } / ${ e.message }`, { cause: e } );
		} );
		await expect( page.locator( '[data-perfllms-notice]' ).first() ).toHaveAttribute( 'data-perfllms-notice', 'green' );

		// The file is held until the build that the switch started ends.
		await expect
			.poll( async () => {
				runJobQueue();
				return ( await request.get( '/llms.txt', { headers: { Cookie: '' } } ) ).status();
			}, { timeout: 90_000, intervals: [ 3_000 ] } )
			.toBe( 200 );
		const live = await request.get( '/llms.txt', { headers: { Cookie: '' } } );
		expect( live.headers()[ 'x-performant-llms' ] ).toBe( 'llms' );
		expect( await live.text() ).toContain( body.split( '\n' )[ 0 ] );

		await page.getByLabel( 'Publish llms.txt at' ).uncheck();
		await expect
			.poll( async () => ( await request.get( '/llms.txt', { headers: { Cookie: '' } } ) ).status(), { timeout: 60_000, intervals: [ 2_000 ] } )
			.toBe( 404 );
		lab( 'off' );
	} );
} );
