import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import { forgetOurOptions, wpCli } from './utils/debug-log';
import { lab } from './utils/lab';
import { setPluginStatus } from './utils/main-flow';

// The Reads tab's main flow (F7, F8): seeded reads show per bot and per copy, then the empty state.
const READS = 'options-general.php?page=performant-llms-txt&tab=reads';

test.describe( 'Reads tab', () => {
	test.beforeEach( async ( { requestUtils } ) => {
		await setPluginStatus( requestUtils, 'inactive' );
		forgetOurOptions();
		await setPluginStatus( requestUtils, 'active' );
		lab( 'on' );
	} );

	test.afterEach( () => {
		wpCli( 'perfllms-lab reset' );
		lab( 'off' );
	} );

	test( 'shows the seeded reads, keeps them for 7 days and then the empty state', async ( { admin, page } ) => {
		wpCli( 'perfllms-lab reads' );
		await admin.visitAdminPage( READS );
		const byBot = page.locator( '#perfllms-reads-by-bot' );
		await expect( byBot.getByRole( 'row', { name: /^ClaudeBot Anthropic Training 0 3 / } ) ).toBeVisible();
		await expect( byBot.getByRole( 'row', { name: /^PerplexityBot Perplexity AI search 0 1 / } ) ).toBeVisible();
		await expect( page.getByRole( 'row', { name: /^Lab Post 1 4 2 / } ) ).toBeVisible();

		await page.getByRole( 'link', { name: 'Last 7 days' } ).click();
		await expect( page.getByRole( 'link', { name: 'Last 7 days' } ) ).toHaveAttribute( 'aria-current', 'page' );
		await expect( page.getByRole( 'row', { name: /^Lab Post 1 4 2 / } ) ).toBeVisible();

		wpCli( 'perfllms-lab reset' );
		await page.reload();
		await expect( page.getByText( 'No listed AI bot has read llms.txt or a copy in this period.' ) ).toBeVisible();
	} );

	test( 'does not scroll the page sideways at 390 px with seeded reads', async ( { admin, page } ) => {
		wpCli( 'perfllms-lab reads' );
		await page.setViewportSize( { width: 390, height: 800 } );
		await admin.visitAdminPage( READS );
		await expect( page.locator( '#perfllms-reads-by-bot' ) ).toBeVisible();
		await expect( page.locator( '#perfllms-reads-copies' ) ).toBeVisible();
		const fits = await page.evaluate( () => document.documentElement.scrollWidth <= window.innerWidth );
		expect( fits ).toBe( true );
	} );
} );
