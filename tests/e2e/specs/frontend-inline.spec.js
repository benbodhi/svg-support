// @ts-check
const fs = require( 'fs' );
const path = require( 'path' );
const { test, expect } = require( '@playwright/test' );
const { rest, uploadSvg, deleteMedia, setToggles, collectPageErrors, expectNoPhpErrors } = require( '../utils' );

const BUNDLED_DOMPURIFY = fs
	.readFileSync( path.join( __dirname, '..', '..', '..', 'vendor', 'DOMPurify', 'DOMPurify.min.js' ), 'utf8' )
	.match( /@license DOMPurify (\d+\.\d+\.\d+)/ )[ 1 ];

/**
 * Inline rendering on the front end: an <img class="style-svg"> is replaced by
 * the SVG's markup, run through the bundled DOMPurify, with both the jQuery
 * and the vanilla renderer.
 */
test.describe( 'SVG Support front-end inline rendering', () => {
	test.describe.configure( { mode: 'serial' } );

	let media;
	let post;

	test.beforeAll( async ( { request } ) => {
		media = await uploadSvg( request, 'benign/gradient.svg', 'e2e-inline.svg' );
		post = await rest( request, 'POST', '/wp/v2/posts', {
			data: {
				title: 'SVG Support e2e inline',
				status: 'publish',
				content: `<!-- wp:html --><p><img id="e2e-inline" class="style-svg" src="${ media.source_url }" alt="" /></p><!-- /wp:html -->`,
			},
		} );
	} );

	test.afterAll( async ( { browser, request } ) => {
		const page = await browser.newPage();
		await setToggles( page, { use_vanilla_js: false, advanced_mode: false } );
		await page.close();
		if ( post ) {
			await rest( request, 'DELETE', `/wp/v2/posts/${ post.id }`, { data: { force: true } } );
		}
		if ( media ) {
			await deleteMedia( request, media.id );
		}
	} );

	for ( const vanilla of [ false, true ] ) {
		test( `${ vanilla ? 'vanilla' : 'jQuery' } renderer inlines the SVG through DOMPurify`, async ( { page } ) => {
			await setToggles( page, { advanced_mode: true, sanitize_svg_front_end: true, use_vanilla_js: vanilla } );

			const errors = collectPageErrors( page );
			await page.goto( post.link );

			const inline = page.locator( 'svg#e2e-inline' );
			await expect( inline ).toBeVisible( { timeout: 15000 } );
			await expect( inline ).toHaveClass( /replaced-svg/ );
			await expect( inline.locator( 'linearGradient' ) ).toHaveCount( 1 );
			await expect( page.locator( 'img.style-svg' ) ).toHaveCount( 0 );

			expect( await page.evaluate( () => window.DOMPurify && window.DOMPurify.version ) ).toBe( BUNDLED_DOMPURIFY );
			expect(
				await page.evaluate( () => [ ...document.scripts ].some( ( s ) => /svgs-inline-vanilla/.test( s.src ) ) )
			).toBe( vanilla );

			// The renderer must leave the browser's native endsWith() alone, so
			// other scripts' calls with a position argument keep working.
			expect(
				await page.evaluate( () => ( {
					native: /\[native code\]/.test( String.prototype.endsWith.toString() ),
					position: 'logo.svg?v=2'.endsWith( 'svg', 8 ),
				} ) )
			).toEqual( { native: true, position: true } );

			await expectNoPhpErrors( page );
			expect( errors ).toEqual( [] );
		} );
	}
} );
