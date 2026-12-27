/**
 * PressWOW Social Image Gutenberg sidebar E2E tests.
 *
 * @package
 */

const { test, expect } = require( '@wordpress/e2e-test-utils-playwright' );
const {
	createSocialTemplate,
	resetSocialImageFixtures,
	uploadTestImage,
} = require( './helpers' );

test.describe( 'PressWOW Social Image Gutenberg sidebar', () => {
	test.beforeEach( async ( { requestUtils } ) => {
		await resetSocialImageFixtures( requestUtils );
	} );

	test( 'selects a template, saves headline meta, and regenerates a preview', async ( {
		admin,
		page,
		requestUtils,
	} ) => {
		const media = await uploadTestImage( requestUtils );
		const template = await createSocialTemplate( requestUtils, {
			title: 'E2E Sidebar Template',
		} );
		const post = await requestUtils.createPost( {
			title: 'E2E Sidebar Post',
			status: 'publish',
			content: 'Sidebar workflow content.',
			featured_media: media.id,
		} );

		await admin.editPost( post.id );
		await closeEditorWelcomeGuide( page );
		await openSocialImagePanel( page );

		const panel = page
			.getByRole( 'region', { name: 'Editor settings' } )
			.locator( '.components-panel__body', {
				has: page.getByRole( 'button', { name: 'Social Image' } ),
			} );

		await expect( panel.getByLabel( 'Template' ) ).toBeVisible();
		await panel.getByLabel( 'Template' ).selectOption( {
			label: 'E2E Sidebar Template',
		} );

		await expect( panel.getByLabel( 'Image Headline' ) ).toBeVisible();
		await panel
			.getByLabel( 'Image Headline' )
			.fill( 'Browser sidebar headline' );

		await panel.getByRole( 'button', { name: 'Regenerate' } ).click();
		await expect(
			panel.getByAltText( 'Generated social preview' )
		).toBeVisible();

		await saveEditedPost( page );

		const updated = await requestUtils.rest( {
			path: `/wp/v2/posts/${ post.id }`,
			params: { context: 'edit' },
		} );

		expect( updated.meta._pwsocimg_template_id ).toBe( template.id );
		expect( updated.meta._pwsocimg_headline ).toBe(
			'Browser sidebar headline'
		);
		expect( updated.meta._pwsocimg_generated_id ).toBeGreaterThan( 0 );
	} );

	test( 'hides the Social Image sidebar panel for deactivated post types', async ( {
		admin,
		page,
		requestUtils,
	} ) => {
		const media = await uploadTestImage( requestUtils );
		await createSocialTemplate( requestUtils, {
			title: 'E2E Page Template',
			postTypes: [ 'page' ],
		} );
		const pagePost = await requestUtils.rest( {
			method: 'POST',
			path: '/wp/v2/pages',
			data: {
				title: 'E2E Inactive Page',
				status: 'publish',
				content: 'Page with social images deactivated.',
				featured_media: media.id,
			},
		} );

		await admin.editPost( pagePost.id );
		await closeEditorWelcomeGuide( page );
		await expect(
			page.getByRole( 'region', { name: 'Editor settings' } )
		).toBeVisible();
		await expect(
			page.getByRole( 'button', { name: 'Social Image' } )
		).toHaveCount( 0 );
	} );

	test( 'supports manual-only generation when a post type is active without automatic generation', async ( {
		admin,
		page,
		requestUtils,
	} ) => {
		const media = await uploadTestImage( requestUtils );
		await createSocialTemplate( requestUtils, {
			title: 'E2E Manual Page Template',
			postTypes: [ 'page' ],
		} );

		await admin.visitAdminPage(
			'options-general.php?page=pwsocimg-settings'
		);
		const pagesRow = page.locator( '.pwsocimg-settings-table tbody tr', {
			hasText: 'Pages',
		} );
		await pagesRow
			.getByRole( 'checkbox', {
				name: 'Activate social images for Pages',
			} )
			.check();
		await pagesRow
			.getByRole( 'combobox', {
				name: 'Default template for Pages',
			} )
			.selectOption( { label: 'E2E Manual Page Template' } );
		await page.getByRole( 'button', { name: 'Save Settings' } ).click();
		await expect( page.getByText( 'Settings saved.' ) ).toBeVisible();

		const pagePost = await requestUtils.rest( {
			method: 'POST',
			path: '/wp/v2/pages',
			data: {
				title: 'E2E Manual Page',
				status: 'publish',
				content: 'Manual social image generation test.',
				featured_media: media.id,
			},
		} );

		const beforeManual = await requestUtils.rest( {
			path: `/wp/v2/pages/${ pagePost.id }`,
			params: { context: 'edit' },
		} );
		expect( beforeManual.meta._pwsocimg_generated_id ).toBe( 0 );

		await admin.editPost( pagePost.id );
		await closeEditorWelcomeGuide( page );
		await openSocialImagePanel( page );

		const panel = page
			.getByRole( 'region', { name: 'Editor settings' } )
			.locator( '.components-panel__body', {
				has: page.getByRole( 'button', { name: 'Social Image' } ),
			} );

		await expect(
			panel.getByText(
				'Automatic generation is disabled for this post type. Click Generate to create a social image.'
			)
		).toBeVisible();
		await expect(
			panel.getByRole( 'button', { name: 'Regenerate' } )
		).toHaveCount( 0 );

		await panel.getByRole( 'button', { name: 'Generate' } ).click();
		await expect(
			panel.getByAltText( 'Generated social preview' )
		).toBeVisible();
		await expect(
			panel.getByRole( 'button', { name: 'Regenerate' } )
		).toBeVisible();

		const afterManual = await requestUtils.rest( {
			path: `/wp/v2/pages/${ pagePost.id }`,
			params: { context: 'edit' },
		} );
		expect( afterManual.meta._pwsocimg_generated_id ).toBeGreaterThan( 0 );
	} );
} );

async function closeEditorWelcomeGuide( page ) {
	const welcomeDialog = page.getByRole( 'dialog', {
		name: /Welcome to the editor/,
	} );

	if ( await welcomeDialog.isVisible() ) {
		await welcomeDialog.getByRole( 'button', { name: 'Close' } ).click();
	}
}

async function openSocialImagePanel( page ) {
	const panelButton = page.getByRole( 'button', { name: 'Social Image' } );
	await expect( panelButton ).toBeVisible();

	if ( 'false' === ( await panelButton.getAttribute( 'aria-expanded' ) ) ) {
		await panelButton.click();
	}
}

async function saveEditedPost( page ) {
	const topBar = page.getByRole( 'region', { name: 'Editor top bar' } );
	const saveButton = topBar
		.getByRole( 'button', { name: /Save|Update/, exact: false } )
		.first();

	await expect( saveButton ).toBeEnabled();
	await saveButton.click();
	await expect(
		page
			.getByRole( 'button', { name: 'Dismiss this notice' } )
			.filter( { hasText: /saved|updated|published/i } )
	).toBeVisible();
}
