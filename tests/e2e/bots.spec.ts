import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import { forgetOurOptions } from './utils/debug-log';
import { setPluginStatus } from './utils/main-flow';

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
		await expect( page.getByText( '2 AI bots are asked to stay away.' ) ).toBeVisible();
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
} );
