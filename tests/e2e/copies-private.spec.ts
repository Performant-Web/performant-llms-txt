import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import { forgetOurOptions, testsCli, wpCli } from './utils/debug-log';
import { lab } from './utils/lab';
import { setPluginStatus } from './utils/main-flow';

// F14: a product hidden from the shop and search has no copy, for a logged-in administrator too.
test.describe( 'Copies of private pages (F14)', () => {
	test.beforeEach( async ( { requestUtils } ) => {
		await setPluginStatus( requestUtils, 'inactive' );
		forgetOurOptions();
		await setPluginStatus( requestUtils, 'active' );
		lab( 'on' );
	} );

	test.afterEach( () => {
		wpCli( 'perfllms-lab woo off' );
		wpCli( 'rewrite flush' );
		wpCli( 'option delete perfllms_md_on' );
		lab( 'off' );
	} );

	test( 'a product hidden in the catalog answers 404 for the administrator, the other answers 200', async ( { requestUtils } ) => {
		const ids = JSON.parse( testsCli( 'wp perfllms-lab woo on' ).trim().split( '\n' ).pop() as string );
		// The lab's product type needs its rewrite rules before url_to_postid() can find a product.
		testsCli( 'wp rewrite flush' );
		testsCli( `wp eval '\\Performant\\LlmsTxt\\Core\\Settings::update( array( "types" => array( "product" ) ) );'` );
		testsCli( 'wp option update perfllms_md_on 1' );
		const copy = ( id: number ) => testsCli( `wp eval 'echo \\Performant\\LlmsTxt\\Router::copy_url( get_post( ${ id } ) );'` ).trim();
		const hidden = copy( ids[ 'lab-product-hidden' ] );
		const shown = copy( ids[ 'lab-product-shown' ] );

		// The request context carries the administrator's cookies.
		const hiddenResponse = await requestUtils.request.get( hidden, { failOnStatusCode: false } );
		expect( hiddenResponse.status() ).toBe( 404 );
		const shownResponse = await requestUtils.request.get( shown, { failOnStatusCode: false } );
		expect( shownResponse.status() ).toBe( 200 );
	} );
} );
