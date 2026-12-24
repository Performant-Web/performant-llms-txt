import type { Page } from '@playwright/test';
import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import { forgetOurOptions, runJobQueue, wpCli } from './utils/debug-log';
import { lab } from './utils/lab';
import { setPluginStatus } from './utils/main-flow';

// The live check of llms.txt (F6, F8): the run after the switch, and the Check live files button.
const SCREEN = 'options-general.php?page=performant-llms-txt';

test.describe( 'Live check', () => {
	test.beforeEach( async ( { requestUtils } ) => {
		await setPluginStatus( requestUtils, 'inactive' );
		forgetOurOptions();
		await setPluginStatus( requestUtils, 'active' );
		lab( 'on' );
	} );

	test.afterEach( () => {
		wpCli( 'option delete perfllms_file' );
		lab( 'off' );
	} );

	async function buildPreview( admin: { visitAdminPage: ( path: string ) => Promise< void > }, page: Page ) {
		await admin.visitAdminPage( SCREEN );
		await page.getByRole( 'button', { name: 'Build preview' } ).click();
		await expect
			.poll( async () => {
				runJobQueue();
				return page.getByRole( 'textbox', { name: 'llms.txt' } ).isVisible();
			}, { timeout: 60_000, intervals: [ 2_000 ] } )
			.toBe( true );
	}

	test( 'a status call that keeps failing ends the wait: the page reloads and no check is sent', async ( { admin, page } ) => {
		test.setTimeout( 240_000 );
		await buildPreview( admin, page );

		// Every status call is refused (session expired, server down). The screen must stop waiting.
		await page.route(
			( url ) => url.pathname.endsWith( '/performant-llms/v1/status' ) || url.searchParams.get( 'rest_route' ) === '/performant-llms/v1/status',
			( route ) => route.fulfill( { status: 403, contentType: 'application/json', body: '{"code":"rest_forbidden"}' } )
		);
		const checks: string[] = [];
		page.on( 'request', ( request ) => {
			if ( request.method() === 'POST' && decodeURIComponent( request.url() ).includes( 'performant-llms/v1/check' ) ) {
				checks.push( request.url() );
			}
		} );

		const reloaded = page.waitForEvent( 'load', { timeout: 30_000 } );
		await page.getByLabel( 'Publish llms.txt at' ).check();
		await reloaded;

		await expect( page.getByRole( 'button', { name: 'Check live files' } ) ).toBeEnabled();
		expect( checks ).toEqual( [] );
	} );

	test( 'checks once after the switch, and the button shows a state with its fix', async ( { admin, page } ) => {
		test.setTimeout( 240_000 );
		await buildPreview( admin, page );

		wpCli( 'option update perfllms_lab_live live' );
		await page.getByLabel( 'Publish llms.txt at' ).check();
		const header = page.locator( '[data-perfllms-notice]' ).first();
		await expect
			.poll( async () => {
				runJobQueue();
				return ( await header.textContent() ) ?? '';
			}, { timeout: 120_000, intervals: [ 3_000 ] } )
			.toContain( 'llms.txt is live with' );

		wpCli( 'option update perfllms_lab_live 404' );
		await page.getByRole( 'button', { name: 'Check live files' } ).click();
		await expect( header ).toContainText( 'llms.txt is not live: Not reachable.' );
		await expect( header ).toContainText( 'The request did not reach WordPress' );
	} );
} );
