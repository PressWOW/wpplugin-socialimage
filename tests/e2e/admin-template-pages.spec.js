/**
 * PressWOW Social Image admin template actions, settings, and Media Library isolation E2E tests.
 *
 * @package
 */

const { test, expect, createSocialTemplate } = require( './helpers' );

test.describe( 'PressWOW Social Image admin pages', () => {
	test( 'creates, clones, and deletes templates through nonce-backed admin actions', async ( {
		admin,
		page,
		requestUtils,
	} ) => {
		const seeded = await createSocialTemplate( requestUtils, {
			title: 'E2E Clone Source',
			config: {
				backgroundColor: '#224466',
				layers: [
					{
						id: 'box',
						type: 'shape',
						shapeType: 'rectangle',
						visible: true,
						x: 10,
						y: 10,
						width: 200,
						height: 100,
					},
				],
			},
			postTypes: [ 'post', 'page' ],
		} );

		await admin.visitAdminPage(
			'options-general.php?page=pwsocimg-templates'
		);
		await expect( page.locator( '.nav-tab-active' ) ).toBeVisible();

		// Create new template via Add New action.
		await page.locator( 'a[href*="pwsocimg_create=1"]' ).click();
		await expect( page ).toHaveURL(
			/pwsocimg-template-editor&template_id=\d+/
		);
		const createdId = new URL( page.url() ).searchParams.get(
			'template_id'
		);
		expect( createdId ).toMatch( /^\d+$/ );

		// Clone seeded template via real row hover + click and verify copied config/post_types.
		await admin.visitAdminPage(
			'options-general.php?page=pwsocimg-templates'
		);
		const sourceRow = page.locator( 'tbody tr', {
			has: page.locator( `a[href*="pwsocimg_clone=${ seeded.id }"]` ),
		} );
		await sourceRow.hover();
		await sourceRow
			.locator( `a[href*="pwsocimg_clone=${ seeded.id }"]` )
			.click();

		await expect( page ).toHaveURL(
			/pwsocimg-template-editor&template_id=\d+/
		);
		const clonedId = new URL( page.url() ).searchParams.get(
			'template_id'
		);
		expect( clonedId ).toMatch( /^\d+$/ );
		expect( Number( clonedId ) ).not.toBe( seeded.id );

		const cloned = await requestUtils.rest( {
			path: `/pwsocimg/v1/templates/${ clonedId }`,
		} );
		expect( cloned.config.backgroundColor ).toBe( '#224466' );
		expect( cloned.config.layers ).toHaveLength( 1 );
		expect( cloned.post_types ).toEqual( [ 'post', 'page' ] );

		// Delete created template via real row hover + confirm dialog click.
		await admin.visitAdminPage(
			'options-general.php?page=pwsocimg-templates'
		);
		const createdRow = page.locator( 'tbody tr', {
			has: page.locator( `a[href*="pwsocimg_delete=${ createdId }"]` ),
		} );
		await createdRow.hover();
		page.once( 'dialog', async ( dialog ) => {
			await dialog.accept();
		} );
		await createdRow
			.locator( `a[href*="pwsocimg_delete=${ createdId }"]` )
			.click();

		await expect( page.locator( '.notice-success' ).first() ).toBeVisible();
		await expect(
			page.locator( `a[href*="pwsocimg_delete=${ createdId }"]` )
		).toHaveCount( 0 );

		let deletedError = null;
		try {
			await requestUtils.rest( {
				path: `/pwsocimg/v1/templates/${ createdId }`,
			} );
		} catch ( error ) {
			deletedError = error;
		}
		expect( deletedError ).toMatchObject( { code: 'not_found' } );
	} );

	test( 'saves native settings, custom font persistence, and empty active post types', async ( {
		admin,
		page,
		requestUtils,
	} ) => {
		const template = await createSocialTemplate( requestUtils, {
			title: 'Settings Default Template',
		} );

		await admin.visitAdminPage(
			'options-general.php?page=pwsocimg-settings'
		);

		await page.locator( '#pwsocimg-jpeg-quality' ).fill( '75' );
		await page
			.locator( '#pwsocimg-twitter-card' )
			.selectOption( 'summary' );

		const postsActive = page.locator(
			'input[data-pwsocimg-active-toggle][value="post"]'
		);
		const postsAuto = page.locator(
			'input[data-pwsocimg-auto-generate][value="post"]'
		);
		const pagesActive = page.locator(
			'input[data-pwsocimg-active-toggle][value="page"]'
		);
		const pagesAuto = page.locator(
			'input[data-pwsocimg-auto-generate][value="page"]'
		);
		const defaultTemplateSelect = page.locator(
			'select[name="pwsocimg_settings[default_templates][post]"]'
		);

		await expect( postsActive ).toBeChecked();
		await expect( postsAuto ).toBeChecked();
		await expect( pagesActive ).not.toBeChecked();
		await expect( pagesAuto ).toBeDisabled();

		// Activate Pages in manual mode and verify unchecking Active resets Auto-generate.
		await pagesActive.check();
		await expect( pagesAuto ).toBeEnabled();
		await pagesAuto.check();
		await pagesActive.uncheck();
		await expect( pagesAuto ).not.toBeChecked();
		await expect( pagesAuto ).toBeDisabled();
		await pagesActive.check();
		await expect( pagesAuto ).toBeEnabled();
		await expect( pagesAuto ).not.toBeChecked();

		await defaultTemplateSelect.selectOption( String( template.id ) );

		// Add custom font family with a valid URL so it survives sanitization & persists across save.
		await page.locator( '[data-pwsocimg-add-family]' ).click();
		const fontFamily = page.locator( '.pwsocimg-font-family' ).last();
		await fontFamily.locator( 'input[type="text"]' ).fill( 'E2E Sans' );
		await fontFamily
			.locator( '.pwsocimg-font-file' )
			.first()
			.fill( 'https://example.org/e2e-sans.ttf' );

		await fontFamily.locator( '[data-pwsocimg-add-variant]' ).click();
		await expect( fontFamily.locator( 'tbody tr' ) ).toHaveCount( 2 );
		await fontFamily
			.locator( '[data-pwsocimg-remove-variant]' )
			.last()
			.click();
		await expect( fontFamily.locator( 'tbody tr' ) ).toHaveCount( 1 );

		await page.locator( '#submit' ).click();
		await expect( page.locator( '.notice-success' ).first() ).toBeVisible();
		await expect( page.locator( '#pwsocimg-jpeg-quality' ) ).toHaveValue(
			'75'
		);
		await expect( page.locator( '#pwsocimg-twitter-card' ) ).toHaveValue(
			'summary'
		);
		await expect( postsActive ).toBeChecked();
		await expect( postsAuto ).toBeChecked();
		await expect( pagesActive ).toBeChecked();
		await expect( pagesAuto ).not.toBeChecked();
		await expect( defaultTemplateSelect ).toHaveValue(
			String( template.id )
		);
		await expect(
			page.locator( '.pwsocimg-font-family input[type="text"]' ).first()
		).toHaveValue( 'E2E Sans' );
		await expect(
			page.locator( '.pwsocimg-font-file' ).first()
		).toHaveValue( 'https://example.org/e2e-sans.ttf' );

		// Unchecking all active post types persists empty active_post_types across reload.
		await postsActive.uncheck();
		await pagesActive.uncheck();
		await page.locator( '#submit' ).click();
		await expect( page.locator( '.notice-success' ).first() ).toBeVisible();
		await expect( postsActive ).not.toBeChecked();
		await expect( pagesActive ).not.toBeChecked();
	} );
} );
