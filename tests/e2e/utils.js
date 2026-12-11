// @ts-check
const fs = require( 'fs' );
const path = require( 'path' );
const { expect } = require( '@playwright/test' );

const FIXTURES = path.join( __dirname, '..', 'fixtures' );

/** A REST nonce for the logged-in admin (the spec's storage state). */
async function restNonce( request ) {
	const res = await request.get( '/wp-admin/admin-ajax.php?action=rest-nonce' );
	expect( res.ok() ).toBeTruthy();
	return ( await res.text() ).trim();
}

/** Call the REST API through ?rest_route=, which works with or without pretty permalinks. */
async function rest( request, method, route, { nonce, data, headers = {} } = {} ) {
	const res = await request.fetch( `/?rest_route=${ encodeURIComponent( route ) }`, {
		method,
		headers: { 'X-WP-Nonce': nonce || ( await restNonce( request ) ), ...headers },
		data,
	} );
	const body = await res.text();
	expect( res.ok(), `${ method } ${ route } → ${ res.status() } ${ body.slice( 0, 300 ) }` ).toBeTruthy();
	return JSON.parse( body );
}

/** Upload a fixture from tests/fixtures as a new Media Library item. */
async function uploadSvg( request, fixture, filename ) {
	return rest( request, 'POST', '/wp/v2/media', {
		data: fs.readFileSync( path.join( FIXTURES, fixture ) ),
		headers: {
			'Content-Type': 'image/svg+xml',
			'Content-Disposition': `attachment; filename="${ filename }"`,
		},
	} );
}

async function deleteMedia( request, id ) {
	await rest( request, 'DELETE', `/wp/v2/media/${ id }`, { data: { force: true } } );
}

const SETTINGS = '/wp-admin/options-general.php?page=svg-support';

/** Set checkbox settings (keyed by option name) through the settings screen's autosave. */
async function setToggles( page, toggles ) {
	await page.goto( SETTINGS );
	for ( const [ key, on ] of Object.entries( toggles ) ) {
		const input = page.locator( `input[name="bodhi_svgs_settings[${ key }]"]` );
		if ( ( await input.isChecked() ) === on ) {
			continue;
		}
		const saved = page.waitForResponse(
			( res ) => res.url().includes( 'admin-ajax.php' ) && ( res.request().postData() || '' ).includes( 'bodhi_svgs_autosave' ),
			{ timeout: 10000 }
		);
		await ( on ? input.check( { force: true } ) : input.uncheck( { force: true } ) );
		expect( ( await saved ).ok() ).toBeTruthy();
	}
}

/**
 * Collect uncaught page errors. Call before navigating; check with
 * expect( errors ).toEqual( [] ) at the end.
 */
function collectPageErrors( page ) {
	const errors = [];
	page.on( 'pageerror', ( e ) => errors.push( e.message ) );
	return errors;
}

/**
 * The PHP notices, warnings and deprecations SVG Support raised while
 * rendering the current page, from tests/e2e/mu-plugins/svgs-e2e-harness.php.
 * Fails if the page never finished rendering (the element is printed last).
 */
async function expectNoPhpErrors( page ) {
	const sentinel = page.locator( '#svgs-e2e-php-errors' );
	await expect( sentinel, 'the page did not finish rendering (fatal error?)' ).toHaveCount( 1 );
	expect( JSON.parse( ( await sentinel.textContent() ) || 'null' ) ).toEqual( [] );
}

module.exports = { FIXTURES, SETTINGS, restNonce, rest, uploadSvg, deleteMedia, setToggles, collectPageErrors, expectNoPhpErrors };
