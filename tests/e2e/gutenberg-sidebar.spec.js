/**
 * PressWOW Social Image Gutenberg sidebar E2E tests.
 *
 * @package
 */

const {
	test,
	expect,
	closeEditorWelcomeGuide,
	createSocialTemplate,
	openSocialImagePanel,
	saveEditedPost,
	uploadTestImage,
} = require( './helpers' );

test.describe( 'PressWOW Social Image Gutenberg sidebar', () => {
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

		const templateSelect = panel.locator( 'select' ).first();
		await expect( templateSelect ).toBeVisible();
		await templateSelect.selectOption( String( template.id ) );

		const headlineInput = panel.locator(
			'.pwsocimg-sidebar__headline-input input'
		);
		await expect( headlineInput ).toBeVisible();
		await headlineInput.fill( 'Browser sidebar headline' );

		await panel.locator( '.pwsocimg-sidebar__regenerate' ).click();

		const previewImg = panel.locator( '.pwsocimg-sidebar__preview-image' );
		await expect( previewImg ).toBeVisible();
		await expect
			.poll( () =>
				previewImg.evaluate( ( img ) =>
					img.complete ? img.naturalWidth : 0
				)
			)
			.toBeGreaterThan( 0 );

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
		const template = await createSocialTemplate( requestUtils, {
			title: 'E2E Manual Page Template',
			postTypes: [ 'page' ],
		} );

		await admin.visitAdminPage(
			'options-general.php?page=pwsocimg-settings'
		);
		await page
			.locator( 'input[data-pwsocimg-active-toggle][value="page"]' )
			.check();
		await page
			.locator(
				'select[name="pwsocimg_settings[default_templates][page]"]'
			)
			.selectOption( String( template.id ) );
		await page.locator( '#submit' ).click();
		await expect( page.locator( '.notice-success' ).first() ).toBeVisible();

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
			panel.locator( '.pwsocimg-sidebar__regenerate' )
		).toHaveCount( 0 );
		await panel.locator( '.pwsocimg-sidebar__generate' ).click();

		const previewImg = panel.locator( '.pwsocimg-sidebar__preview-image' );
		await expect( previewImg ).toBeVisible();
		await expect
			.poll( () =>
				previewImg.evaluate( ( img ) =>
					img.complete ? img.naturalWidth : 0
				)
			)
			.toBeGreaterThan( 0 );
		await expect(
			panel.locator( '.pwsocimg-sidebar__regenerate' )
		).toBeVisible();

		const afterManual = await requestUtils.rest( {
			path: `/wp/v2/pages/${ pagePost.id }`,
			params: { context: 'edit' },
		} );
		expect( afterManual.meta._pwsocimg_generated_id ).toBeGreaterThan( 0 );
	} );

	test( 'auto-generates on Gutenberg save, survives re-save, and hides generated media from Media Library', async ( {
		admin,
		page,
		requestUtils,
	} ) => {
		const media = await uploadTestImage( requestUtils );
		const template = await createSocialTemplate( requestUtils, {
			title: 'E2E Auto Save Template',
		} );
		const post = await requestUtils.createPost( {
			title: 'E2E Auto Save Post',
			status: 'publish',
			content: 'Auto-generation on save content.',
			featured_media: media.id,
		} );

		// Post starts without a generated social image (no default template assigned yet).
		const initial = await requestUtils.rest( {
			path: `/wp/v2/posts/${ post.id }`,
			params: { context: 'edit' },
		} );
		expect( initial.meta._pwsocimg_generated_id ).toBe( 0 );

		// Select template + headline in Gutenberg and Save WITHOUT clicking Regenerate.
		await admin.editPost( post.id );
		await closeEditorWelcomeGuide( page );
		await openSocialImagePanel( page );

		const panel = page
			.getByRole( 'region', { name: 'Editor settings' } )
			.locator( '.components-panel__body', {
				has: page.getByRole( 'button', { name: 'Social Image' } ),
			} );

		await panel
			.locator( 'select' )
			.first()
			.selectOption( String( template.id ) );
		await panel
			.locator( '.pwsocimg-sidebar__headline-input input' )
			.fill( 'Auto-generated on save' );
		await saveEditedPost( page );

		const afterSave = await requestUtils.rest( {
			path: `/wp/v2/posts/${ post.id }`,
			params: { context: 'edit' },
		} );
		const generatedId = afterSave.meta._pwsocimg_generated_id;
		expect( generatedId ).toBeGreaterThan( 0 );

		// Reload editor with populated readonly _pwsocimg_generated_id and re-save cleanly.
		await page.reload();
		await closeEditorWelcomeGuide( page );
		await openSocialImagePanel( page );
		await panel
			.locator( '.pwsocimg-sidebar__headline-input input' )
			.fill( 'Re-saved headline' );
		await saveEditedPost( page );

		const afterResave = await requestUtils.rest( {
			path: `/wp/v2/posts/${ post.id }`,
			params: { context: 'edit' },
		} );
		expect( afterResave.meta._pwsocimg_headline ).toBe(
			'Re-saved headline'
		);
		expect( afterResave.meta._pwsocimg_generated_id ).toBeGreaterThan( 0 );

		// Media Library list view shows the user upload and hides the generated attachment.
		await admin.visitAdminPage( 'upload.php?mode=list' );
		await expect( page.locator( `#post-${ media.id }` ) ).toBeVisible();
		await expect(
			page.locator( `#post-${ afterResave.meta._pwsocimg_generated_id }` )
		).toHaveCount( 0 );
	} );
} );
