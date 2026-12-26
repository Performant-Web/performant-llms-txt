import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import { forgetOurOptions, runDueCron, runJobQueue } from './utils/debug-log';
import { setPluginStatus } from './utils/main-flow';

// The Extra sections editor's main flow (F11): add a section, save, see it in the file; a bad address is refused.
const SCREEN = 'options-general.php?page=performant-llms-txt';

test.describe( 'Extra sections', () => {
	test.afterEach( () => {
		forgetOurOptions();
	} );

	test.beforeEach( async ( { requestUtils } ) => {
		await setPluginStatus( requestUtils, 'inactive' );
		forgetOurOptions();
		await setPluginStatus( requestUtils, 'active' );
	} );

	test( 'a saved section shows in the file and a javascript: address is refused', async ( { admin, page } ) => {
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

		await page.getByRole( 'button', { name: 'Add a section' } ).click();
		const form = page.locator( 'form[data-perfllms-kind="sections"]' );
		await form.getByLabel( 'Heading' ).fill( 'Elsewhere' );
		await form.getByLabel( 'Title' ).fill( 'Docs' );
		await form.getByLabel( 'Address' ).fill( 'javascript:alert(1)' );
		await form.getByRole( 'button', { name: 'Save' } ).click();
		await expect( page.getByText( 'the address must start with http:// or https://' ) ).toBeVisible();

		await form.getByLabel( 'Address' ).fill( 'https://docs.example.org/' );
		await form.getByRole( 'button', { name: 'Save' } ).click();
		await expect( page.locator( 'form[data-perfllms-kind="sections"]' ).getByLabel( 'Heading' ) ).toHaveValue( 'Elsewhere', { timeout: 60_000 } );
		await fileUntil( ( text ) => text.includes( '## Elsewhere' ) && text.includes( '- [Docs](https://docs.example.org/)' ) );
	} );
} );
