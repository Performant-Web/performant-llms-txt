import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import { securityProbe } from '../utils/debug-log';
import { setPluginStatus } from '../utils/main-flow';

// Org pain suite, security (QUALITY §3, SPEC §13): every entry point of ours refuses anonymous users,
// subscribers and requests without a valid nonce, and nothing changes. An empty plugin has none. The
// PR that adds one (a REST route, an admin-ajax or admin-post action) lists it here and adds its
// refusals: anonymous, a subscriber with their own valid nonce, and the administrator with a missing
// or wrong one. tests/e2e/fixtures/security-probe.php lists our hooks and routes, and gives a user's
// own nonce for an action (`nonce_for`).
const REST: string[] = [
	'/performant-llms/v1/archives',
	'/performant-llms/v1/bots',
	'/performant-llms/v1/build',
	'/performant-llms/v1/build/cancel',
	'/performant-llms/v1/check',
	'/performant-llms/v1/entries',
	'/performant-llms/v1/entries/(?P<id>\\d+)',
	'/performant-llms/v1/full',
	'/performant-llms/v1/left-out',
	'/performant-llms/v1/left-out/(?P<id>\\d+)',
	'/performant-llms/v1/llms',
	'/performant-llms/v1/markdown',
	'/performant-llms/v1/sections',
	'/performant-llms/v1/settings',
	'/performant-llms/v1/status',
];
const AJAX: string[] = [];
const ADMIN_POST: string[] = [];

type Probe = { ajax: string[]; admin_post: string[]; rest: string[]; nonce: string };

test.describe( 'Org pain suite: our entry points', () => {
	test.beforeAll( async ( { requestUtils } ) => {
		await setPluginStatus( requestUtils, 'active' );
		securityProbe( 'on' );
	} );

	test.afterAll( () => securityProbe( 'off' ) );

	const calls: Array< [ string, string, object ] > = [
		[ 'POST', 'build', {} ],
		[ 'POST', 'build/cancel', {} ],
		[ 'GET', 'status', {} ],
		[ 'POST', 'llms', { per_section: 7 } ],
		[ 'POST', 'markdown', { on: true } ],
		[ 'POST', 'left-out', { page: '1' } ],
		[ 'DELETE', 'left-out/1', {} ],
		[ 'POST', 'entries', { page: '1', title: 'T' } ],
		[ 'DELETE', 'entries/1', {} ],
		[ 'POST', 'sections', { sections: [] } ],
		[ 'POST', 'settings', { keep_data: true } ],
		[ 'POST', 'bots', { blocked: [ 'gptbot' ] } ],
	];

	test( 'refuse a logged-out visitor, and the administrator without a valid nonce', async ( { playwright, baseURL } ) => {
		const visitor = await playwright.request.newContext( { baseURL, storageState: { cookies: [], origins: [] } } );
		const admin = await playwright.request.newContext( { baseURL, storageState: process.env.STORAGE_STATE_PATH } );
		for ( const [ method, route, data ] of calls ) {
			const url = `/index.php?rest_route=/performant-llms/v1/${ route }`;
			const anonymous = await visitor.fetch( url, { method, data } );
			expect( anonymous.status(), `${ method } ${ route } logged out` ).toBe( 401 );
			// No nonce: WordPress treats the cookie request as logged out (401). A wrong one is its own 403.
			const missing = await admin.fetch( url, { method, data } );
			expect( missing.status(), `${ method } ${ route } without a nonce` ).toBe( 401 );
			const wrong = await admin.fetch( url, { method, data, headers: { 'X-WP-Nonce': 'wrong' } } );
			expect( wrong.status(), `${ method } ${ route } with a wrong nonce` ).toBe( 403 );
		}
		await visitor.dispose();
		await admin.dispose();
	} );

	test( 'are the ones this spec checks', async ( { page } ) => {
		const response = await page.request.get( '/wp-admin/admin-ajax.php?action=e2e_security_probe' );
		expect( response.status(), 'the security probe answers' ).toBe( 200 );
		const found = ( await response.json() ) as Probe;
		// WordPress adds the namespace's index route itself; it lists routes and does nothing.
		const ours = found.rest.filter( ( route ) => route !== '/performant-llms/v1' ).sort();
		expect( ours, 'REST routes of ours (add them to this spec)' ).toEqual( [ ...REST ].sort() );
		expect( found.ajax, 'admin-ajax actions of ours (add them to this spec)' ).toEqual( AJAX );
		expect( found.admin_post, 'admin-post actions of ours (add them to this spec)' ).toEqual( ADMIN_POST );
	} );
} );
