/**
 * PressWOW Social Image admin E2E tests.
 *
 * @package
 */

const { test, expect } = require( '@wordpress/e2e-test-utils-playwright' );
const {
	createSocialTemplate,
	resetSocialImageFixtures,
} = require( './helpers' );

test.describe( 'PressWOW Social Image admin pages', () => {
	test.beforeEach( async ( { requestUtils } ) => {
		await resetSocialImageFixtures( requestUtils );
	} );

	test( 'loads template, settings, regenerate, and editor admin surfaces', async ( {
		admin,
		page,
		requestUtils,
	} ) => {
		const template = await createSocialTemplate( requestUtils, {
			title: 'E2E Social Template',
		} );

		await admin.visitAdminPage(
			'options-general.php?page=pwsocimg-templates'
		);
		await expect(
			page.getByRole( 'heading', { name: 'Social Image' } )
		).toBeVisible();
		await expect(
			page.getByRole( 'link', { name: 'Templates' } )
		).toHaveClass( /nav-tab-active/ );
		await expect(
			page.getByRole( 'link', { name: 'Add New' } )
		).toBeVisible();
		await expect(
			page.getByRole( 'link', { name: 'E2E Social Template' } )
		).toBeVisible();

		await admin.visitAdminPage(
			'options-general.php?page=pwsocimg-settings'
		);
		await expect( page.getByLabel( 'JPEG quality' ) ).toBeVisible();
		await expect( page.getByLabel( 'Twitter card' ) ).toBeVisible();

		await admin.visitAdminPage( 'admin.php?page=pwsocimg-regenerate' );
		await expect(
			page.getByRole( 'heading', { name: 'Regenerate Social Images' } )
		).toBeVisible();
		await expect(
			page.getByRole( 'button', { name: 'Regenerate' } )
		).toBeDisabled();

		await admin.visitAdminPage(
			`admin.php?page=pwsocimg-template-editor&template_id=${ template.id }`
		);
		await expect(
			page.locator( '#pwsocimg-template-editor' )
		).toBeVisible();
		await expect( page.locator( '.pwsocimg-editor__title' ) ).toHaveValue(
			'E2E Social Template'
		);
		await expect(
			page.getByRole( 'button', { name: 'Save Template' } )
		).toBeVisible();
	} );

	test( 'updates an existing template through the React editor', async ( {
		admin,
		page,
		requestUtils,
	} ) => {
		const template = await createSocialTemplate( requestUtils, {
			title: 'E2E Editable Template',
			config: {
				backgroundColor: '#112233',
				layers: [],
			},
			postTypes: [],
		} );

		await admin.visitAdminPage(
			`admin.php?page=pwsocimg-template-editor&template_id=${ template.id }`
		);

		await page
			.locator( '.pwsocimg-editor__title' )
			.fill( 'E2E Updated Template' );
		await page
			.locator( '.pwsocimg-editor__add-layer-select' )
			.selectOption( 'shape:circle' );
		await page.getByRole( 'button', { name: 'Add Layer' } ).click();
		await page.getByLabel( 'Posts' ).check();
		await page.getByRole( 'button', { name: 'Save Template' } ).click();

		await expect(
			page
				.locator(
					'#pwsocimg-template-editor .components-notice__content'
				)
				.filter( { hasText: 'Template saved.' } )
		).toBeVisible();

		const updated = await requestUtils.rest( {
			path: `/pwsocimg/v1/templates/${ template.id }`,
		} );

		expect( updated.title ).toBe( 'E2E Updated Template' );
		expect( updated.post_types ).toContain( 'post' );
		expect( updated.config.layers ).toEqual(
			expect.arrayContaining( [
				expect.objectContaining( {
					type: 'shape',
					shapeType: 'circle',
				} ),
			] )
		);
	} );

	test( 'creates and deletes templates through nonce-backed admin actions', async ( {
		admin,
		page,
		requestUtils,
	} ) => {
		await admin.visitAdminPage(
			'options-general.php?page=pwsocimg-templates'
		);
		await page.getByRole( 'link', { name: 'Add New' } ).click();

		await expect( page ).toHaveURL(
			/pwsocimg-template-editor&template_id=\d+/
		);
		await expect( page.locator( '.pwsocimg-editor__title' ) ).toHaveValue(
			'Untitled Template'
		);

		const templateId = new URL( page.url() ).searchParams.get(
			'template_id'
		);
		expect( templateId ).toMatch( /^\d+$/ );

		await admin.visitAdminPage(
			'options-general.php?page=pwsocimg-templates'
		);
		await expect(
			page.getByRole( 'link', { name: 'Untitled Template' } )
		).toBeVisible();

		page.once( 'dialog', async ( dialog ) => {
			expect( dialog.message() ).toContain( 'Delete this template?' );
			await dialog.accept();
		} );

		const deleteLink = page
			.locator( 'tr', { hasText: 'Untitled Template' } )
			.getByRole( 'link', { name: 'Delete' } );
		await deleteLink.evaluate( ( link ) => link.click() );
		await expect(
			page
				.locator( '.notice-success' )
				.getByText( 'Template deleted.' )
				.first()
		).toBeVisible();

		let deletedError = null;
		try {
			await requestUtils.rest( {
				path: `/pwsocimg/v1/templates/${ templateId }`,
			} );
		} catch ( error ) {
			deletedError = error;
		}

		expect( deletedError ).toMatchObject( { code: 'not_found' } );
	} );

	test( 'saves native settings and exercises unified post types and custom font controls', async ( {
		admin,
		page,
		requestUtils,
	} ) => {
		await createSocialTemplate( requestUtils, {
			title: 'Settings Default Template',
		} );

		await admin.visitAdminPage(
			'options-general.php?page=pwsocimg-settings'
		);

		await expect(
			page.getByRole( 'heading', { name: 'Post Types' } )
		).toBeVisible();
		await expect(
			page.getByRole( 'heading', { name: 'Default Templates' } )
		).toHaveCount( 0 );
		await expect( page.getByText( 'Enabled post types' ) ).toHaveCount( 0 );

		await page.getByLabel( 'JPEG quality' ).fill( '75' );
		await page.getByLabel( 'Twitter card' ).selectOption( 'summary' );

		const postsRow = page.locator( '.pwsocimg-settings-table tbody tr', {
			hasText: 'Posts',
		} );
		const pagesRow = page.locator( '.pwsocimg-settings-table tbody tr', {
			hasText: 'Pages',
		} );

		const postsActive = postsRow.getByRole( 'checkbox', {
			name: 'Activate social images for Posts',
		} );
		const postsAuto = postsRow.getByRole( 'checkbox', {
			name: 'Generate social images automatically for Posts',
		} );
		const pagesActive = pagesRow.getByRole( 'checkbox', {
			name: 'Activate social images for Pages',
		} );
		const pagesAuto = pagesRow.getByRole( 'checkbox', {
			name: 'Generate social images automatically for Pages',
		} );
		const defaultTemplateSelect = postsRow.getByRole( 'combobox', {
			name: 'Default template for Posts',
		} );

		await expect( postsActive ).toBeChecked();
		await expect( postsAuto ).toBeChecked();
		await expect( postsAuto ).toBeEnabled();
		await expect( pagesActive ).not.toBeChecked();
		await expect( pagesAuto ).not.toBeChecked();
		await expect( pagesAuto ).toBeDisabled();

		const rowCenters = await postsRow.evaluate( ( row ) => {
			const labelCell = row.querySelector( 'td:first-child' );
			const range = document.createRange();
			range.selectNodeContents( labelCell );
			const textRect = range.getBoundingClientRect();
			const activeRect = row
				.querySelector( '[data-pwsocimg-active-toggle]' )
				.getBoundingClientRect();
			const autoRect = row
				.querySelector( '[data-pwsocimg-auto-generate]' )
				.getBoundingClientRect();
			const selectRect = row
				.querySelector( 'select' )
				.getBoundingClientRect();
			const center = ( rect ) => rect.top + rect.height / 2;

			return {
				text: center( textRect ),
				active: center( activeRect ),
				auto: center( autoRect ),
				select: center( selectRect ),
			};
		} );

		expect(
			Math.abs( rowCenters.text - rowCenters.select )
		).toBeLessThanOrEqual( 4 );
		expect(
			Math.abs( rowCenters.active - rowCenters.select )
		).toBeLessThanOrEqual( 4 );
		expect(
			Math.abs( rowCenters.auto - rowCenters.select )
		).toBeLessThanOrEqual( 4 );

		// Activate Pages in manual mode and verify toggling Active resets Auto-generate.
		await pagesActive.check();
		await expect( pagesAuto ).toBeEnabled();
		await expect( pagesAuto ).not.toBeChecked();
		await pagesAuto.check();
		await expect( pagesAuto ).toBeChecked();
		await pagesActive.uncheck();
		await expect( pagesAuto ).not.toBeChecked();
		await expect( pagesAuto ).toBeDisabled();
		await pagesActive.check();
		await expect( pagesAuto ).toBeEnabled();
		await expect( pagesAuto ).not.toBeChecked();

		await defaultTemplateSelect.selectOption( {
			label: 'Settings Default Template',
		} );

		await page.getByRole( 'button', { name: 'Add Font Family' } ).click();
		const fontFamily = page.locator( '.pwsocimg-font-family' ).last();

		await expect( fontFamily.getByText( 'Family name' ) ).toBeVisible();
		await fontFamily.getByLabel( 'Family name' ).fill( 'E2E Sans' );

		await fontFamily.getByRole( 'button', { name: 'Add Variant' } ).click();
		await expect( fontFamily.locator( 'tbody tr' ) ).toHaveCount( 2 );

		await fontFamily
			.getByRole( 'button', { name: 'Remove' } )
			.last()
			.click();
		await expect( fontFamily.locator( 'tbody tr' ) ).toHaveCount( 1 );

		await page.getByRole( 'button', { name: 'Save Settings' } ).click();
		await expect( page.getByText( 'Settings saved.' ) ).toBeVisible();
		await expect( page.getByLabel( 'JPEG quality' ) ).toHaveValue( '75' );
		await expect( page.getByLabel( 'Twitter card' ) ).toHaveValue(
			'summary'
		);
		await expect( postsActive ).toBeChecked();
		await expect( postsAuto ).toBeChecked();
		await expect( pagesActive ).toBeChecked();
		await expect( pagesAuto ).not.toBeChecked();
		await expect( pagesAuto ).toBeEnabled();
		await expect( defaultTemplateSelect ).toHaveValue( /[1-9]\d*/ );
	} );

	test( 'runs the regenerate page and renders skipped posts from the REST response', async ( {
		admin,
		page,
		requestUtils,
	} ) => {
		await requestUtils.rest( {
			method: 'POST',
			path: '/wp/v2/posts',
			data: {
				title: 'E2E Regenerate Without Template',
				status: 'publish',
				content:
					'Published fixture used by the social image regenerate page.',
			},
		} );

		await admin.visitAdminPage( 'admin.php?page=pwsocimg-regenerate' );

		await page.getByLabel( /Posts/ ).check();
		await expect(
			page.getByRole( 'button', { name: 'Regenerate' } )
		).toBeEnabled();
		await page.getByRole( 'button', { name: 'Regenerate' } ).click();

		const regenLog = page.locator( '#pwsocimg-regen-log' );

		await expect( regenLog ).toBeVisible();
		await expect( page.locator( '#pwsocimg-regen-done' ) ).toBeVisible();
		await expect(
			regenLog.getByRole( 'cell', { name: 'Skipped' } ).first()
		).toBeVisible();
		await expect(
			regenLog.getByText( 'No template assigned' ).first()
		).toBeVisible();
		await expect( page.getByText( 'posts processed' ) ).toBeVisible();
	} );
} );
