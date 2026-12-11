// @ts-check
const { test, expect } = require( '@playwright/test' );
const { uploadSvg, deleteMedia, collectPageErrors, expectNoPhpErrors } = require( '../utils' );

/**
 * The admin screens SVG Support touches, with a strict later
 * admin_footer_text callback in place (tests/e2e/mu-plugins). 2.6.4 shipped a
 * footer filter that echoed instead of returning, which fataled with such a
 * callback and left the Media Library grid empty. Each page must finish
 * rendering with no PHP notice from the plugin and no JS error.
 */
test.describe( 'SVG Support admin screens', () => {
	/** @type {{ id: number, source_url: string }} */
	let media;

	test.beforeAll( async ( { request } ) => {
		media = await uploadSvg( request, 'benign/gradient.svg', 'e2e-media-library.svg' );
	} );

	test.afterAll( async ( { request } ) => {
		if ( media ) {
			await deleteMedia( request, media.id );
		}
	} );

	test( 'Media Library grid shows the SVG and opens its details', async ( { page } ) => {
		const errors = collectPageErrors( page );
		await page.goto( '/wp-admin/upload.php?mode=grid' );

		const tile = page.locator( `.attachments-browser .attachment[data-id="${ media.id }"]` );
		await expect( tile ).toBeVisible( { timeout: 15000 } );
		await expect( tile.locator( 'img' ) ).toHaveAttribute( 'src', /\.svg$/ );

		await expect( page.locator( '#footer-left a.svgs-rating-link' ) ).toHaveCount( 1 );
		await expectNoPhpErrors( page );

		await tile.click();
		const details = page.locator( '.media-modal .attachment-details' );
		await expect( details ).toBeVisible();
		await expect( details.locator( 'img' ).first() ).toHaveAttribute( 'src', /\.svg$/ );
		await page.keyboard.press( 'Escape' );

		expect( errors ).toEqual( [] );
	} );

	test( 'Media Library list shows the SVG thumbnail', async ( { page } ) => {
		const errors = collectPageErrors( page );
		await page.goto( '/wp-admin/upload.php?mode=list' );

		await expect( page.locator( `#post-${ media.id } img` ) ).toHaveAttribute( 'src', /\.svg$/ );
		await expect( page.locator( '#footer-left a.svgs-rating-link' ) ).toHaveCount( 1 );
		await expectNoPhpErrors( page );
		expect( errors ).toEqual( [] );
	} );

	test( 'settings page renders the footer rating and no PHP errors', async ( { page } ) => {
		const errors = collectPageErrors( page );
		await page.goto( '/wp-admin/options-general.php?page=svg-support' );

		await expect( page.locator( '#footer-left a.svgs-rating-link' ) ).toHaveCount( 1 );
		await expectNoPhpErrors( page );
		expect( errors ).toEqual( [] );
	} );

	test( 'plugins screen shows the Settings and support links', async ( { page } ) => {
		const errors = collectPageErrors( page );
		await page.goto( '/wp-admin/plugins.php' );

		const row = page.locator( 'tr[data-plugin="svg-support/svg-support.php"]' );
		await expect( row.locator( 'a[href$="options-general.php?page=svg-support"]' ) ).toHaveCount( 1 );
		await expect( row.locator( 'a[href*="wordpress.org/support/plugin/svg-support"]' ).first() ).toBeVisible();
		await expectNoPhpErrors( page );
		expect( errors ).toEqual( [] );
	} );

	test( 'block editor loads with an SVG in the content', async ( { page } ) => {
		const errors = collectPageErrors( page );
		await page.goto( '/wp-admin/post-new.php' );

		// Dismiss the welcome guide if it opens.
		const guide = page.getByRole( 'dialog', { name: /welcome/i } );
		if ( await guide.isVisible( { timeout: 3000 } ).catch( () => false ) ) {
			await page.keyboard.press( 'Escape' );
		}
		await expect( page.locator( '.edit-post-layout, .editor-editor-interface' ).first() ).toBeVisible( { timeout: 20000 } );

		await page.evaluate( ( url ) => {
			const { dispatch } = window.wp.data;
			const { createBlock } = window.wp.blocks;
			dispatch( 'core/block-editor' ).insertBlocks( createBlock( 'core/image', { url } ) );
		}, media.source_url );

		const canvas = page.frameLocator( 'iframe[name="editor-canvas"]' );
		await expect( canvas.locator( `img[src="${ media.source_url }"]` ) ).toBeVisible( { timeout: 15000 } );
		expect( errors ).toEqual( [] );
	} );
} );
