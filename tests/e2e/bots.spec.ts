import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import { forgetOurOptions } from './utils/debug-log';
import { setPluginStatus } from './utils/main-flow';
import { lab } from './utils/lab';
import { testsCli } from './utils/debug-log';

// The AI bots tab's main flow (F5, F8): tick two bots, save, see the block in robots.txt, then untick.
const BOTS = 'options-general.php?page=performant-llms-txt&tab=bots';

test.describe( 'AI bots tab', () => {
	test.beforeEach( async ( { requestUtils } ) => {
		await setPluginStatus( requestUtils, 'inactive' );
		forgetOurOptions();
		await setPluginStatus( requestUtils, 'active' );
	} );

	test( 'ticks two bots into robots.txt and takes them out again', async ( { admin, page, browser } ) => {
		await admin.visitAdminPage( BOTS );
		await expect( page.getByText( 'No AI bot is asked to stay away. This plugin leaves robots.txt as it is.' ) ).toBeVisible();
		await page.getByLabel( 'Ask GPTBot to stay away' ).check();
		await page.getByLabel( 'Ask ClaudeBot to stay away' ).check();
		await page.getByRole( 'button', { name: 'Save changes' } ).click();
		await expect( page.locator( '[data-perfllms-bots-count]' ).getByText( '2 AI bots are asked to stay away.' ) ).toBeVisible();
		await expect( page.getByLabel( 'Ask GPTBot to stay away' ) ).toBeChecked();
		await expect( page.getByLabel( 'Ask ClaudeBot to stay away' ) ).toBeChecked();

		const visitor = await browser.newContext( { baseURL: page.url().split( '/wp-admin' )[ 0 ] } );
		const robots = await ( await visitor.request.get( '/robots.txt' ) ).text();
		expect( robots.trimEnd() ).toMatch( /User-agent: GPTBot\nUser-agent: ClaudeBot\nDisallow: \/\n# END Performant LLMs\.txt$/ );

		await page.getByRole( 'button', { name: 'Untick all' } ).first().click();
		await page.getByRole( 'button', { name: 'Save changes' } ).click();
		await expect( page.getByText( 'No AI bot is asked to stay away. This plugin leaves robots.txt as it is.' ) ).toBeVisible();
		const after = await ( await visitor.request.get( '/robots.txt' ) ).text();
		expect( after ).not.toContain( 'GPTBot' );
		await visitor.close();
	} );

	test( 'shows the block with Copy when the rules are not found, and green when live', async ( { admin, page, context } ) => {
		lab( 'on' );
		try {
			testsCli( 'wp option update perfllms_lab_live_robots no-block' );
			await context.grantPermissions( [ 'clipboard-read', 'clipboard-write' ] ).catch( () => {} );
			await admin.visitAdminPage( BOTS );
			await page.getByLabel( 'Ask GPTBot to stay away' ).check();
			await page.getByRole( 'button', { name: 'Save changes' } ).click();
			await expect( page.getByText( 'robots.txt: Rules not found' ) ).toBeVisible();
			await expect( page.locator( '#perfllms-robots-block' ) ).toContainText( 'User-agent: GPTBot' );
			await expect( page.locator( '[data-perfllms-notice]' ).first() ).toContainText( 'The AI bot rules is not live: Rules not found.' );
			await page.getByRole( 'button', { name: 'Copy', exact: true } ).click();
			await expect( page.getByText( /Copied\.|Selected\. Press Ctrl\+C/ ) ).toBeVisible();

			testsCli( 'wp option update perfllms_lab_live_robots live' );
			await page.getByRole( 'button', { name: 'Check live files' } ).click();
			await expect( page.locator( '[data-perfllms-bots-count]' ).getByText( '1 AI bot is asked to stay away.' ) ).toBeVisible();
			await expect( page.locator( '[data-perfllms-notice]' ).first() ).toContainText( '1 AI bot is asked to stay away.' );
		} finally {
			lab( 'off' );
			testsCli( 'wp option delete perfllms_lab_live_robots' );
		}
	} );
} );

test.describe( 'AI bots tab on a phone', () => {
	test( 'does not scroll the page sideways at 390 px', async ( { admin, page } ) => {
		await page.setViewportSize( { width: 390, height: 800 } );
		await admin.visitAdminPage( BOTS );
		await expect( page.locator( '#perfllms-bots-training' ) ).toBeVisible();
		const fits = await page.evaluate( () => document.documentElement.scrollWidth <= window.innerWidth );
		expect( fits ).toBe( true );
	} );
} );
