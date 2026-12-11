// @ts-check
const { test, expect } = require( '@playwright/test' );
const { setToggles, collectPageErrors, expectNoPhpErrors } = require( '../utils' );

/**
 * Advanced Mode in the block editor: the featured image panel gets the
 * "Render this SVG inline" checkbox, with the plugin's script loading on its
 * own dependencies rather than the whole post editor package.
 */
test.describe( 'SVG Support block editor in Advanced Mode', () => {
	test.describe.configure( { mode: 'serial' } );

	test.afterAll( async ( { browser } ) => {
		const page = await browser.newPage();
		await setToggles( page, { advanced_mode: false } );
		await page.close();
	} );

	test( 'post editor shows the inline checkbox on the featured image panel', async ( { page } ) => {
		await setToggles( page, { advanced_mode: true } );

		const errors = collectPageErrors( page );
		await page.goto( '/wp-admin/post-new.php' );

		const guide = page.getByRole( 'dialog', { name: /welcome/i } );
		if ( await guide.isVisible( { timeout: 3000 } ).catch( () => false ) ) {
			await page.keyboard.press( 'Escape' );
		}
		await expect( page.locator( '.edit-post-layout, .editor-editor-interface' ).first() ).toBeVisible( { timeout: 20000 } );

		expect(
			await page.evaluate( () =>
				window.wp.hooks.hasFilter( 'editor.PostFeaturedImage', 'bodhi-svgs-featured-image/render-inline-image-checkbox' )
			)
		).toBe( true );

		// The settings sidebar opens on the Post tab, under the featured image control.
		await expect( page.getByLabel( 'Render this SVG inline (Advanced)' ) ).toBeVisible( { timeout: 15000 } );

		await expectNoPhpErrors( page );
		expect( errors ).toEqual( [] );
	} );
} );
