/**
 * PressWOW Social Image regenerate page E2E tests.
 *
 * @package
 */

const {
	test,
	expect,
	createSocialTemplate,
	defaultTemplateConfig,
	uploadTestImage,
} = require( './helpers' );

test.describe( 'PressWOW Social Image regenerate page', () => {
	test( 'processes skipped and generated posts through batch regeneration', async ( {
		admin,
		page,
		requestUtils,
	} ) => {
		// Switch Posts to manual-only so fixture posts do not auto-generate before visiting Regenerate.
		await admin.visitAdminPage(
			'options-general.php?page=pwsocimg-settings'
		);
		await page
			.locator( 'input[data-pwsocimg-auto-generate][value="post"]' )
			.uncheck();
		await page.locator( '#submit' ).click();
		await expect( page.locator( '.notice-success' ).first() ).toBeVisible();

		const media = await uploadTestImage( requestUtils );
		const template = await createSocialTemplate( requestUtils, {
			title: 'E2E Regenerate Template',
			config: defaultTemplateConfig(),
		} );

		const noTemplate = await requestUtils.createPost( {
			title: 'E2E No Template',
			status: 'publish',
			content: 'No assigned social image template.',
		} );
		const noFeatured = await requestUtils.createPost( {
			title: 'E2E No Featured Image',
			status: 'publish',
			content: 'Template requires a featured image.',
			meta: {
				_pwsocimg_template_id: template.id,
			},
		} );
		const validPost = await requestUtils.createPost( {
			title: 'E2E Generated Image',
			status: 'publish',
			content: 'Template and featured image are available.',
			featured_media: media.id,
			meta: {
				_pwsocimg_template_id: template.id,
				_pwsocimg_headline: 'Generated from E2E',
			},
		} );

		await admin.visitAdminPage( 'admin.php?page=pwsocimg-regenerate' );

		await page
			.locator( '#pwsocimg-regen-post-types input[value="post"]' )
			.check();
		await expect( page.locator( '#pwsocimg-regen-start' ) ).toBeEnabled();
		await page.locator( '#pwsocimg-regen-start' ).click();

		const regenLog = page.locator( '#pwsocimg-regen-log' );
		await expect( regenLog ).toBeVisible();
		await expect( page.locator( '#pwsocimg-regen-done' ) ).toBeVisible();

		const rows = page.locator( '#pwsocimg-regen-log-body tr' );
		await expect( rows ).toHaveCount( 3 );
		await expect(
			rows
				.filter( { hasText: 'E2E No Template' } )
				.locator( '.pwsocimg-regen-status--skipped' )
		).toBeVisible();
		await expect(
			rows
				.filter( { hasText: 'E2E No Featured Image' } )
				.locator( '.pwsocimg-regen-status--skipped' )
		).toBeVisible();
		await expect(
			rows
				.filter( { hasText: 'E2E Generated Image' } )
				.locator( '.pwsocimg-regen-status--generated' )
		).toBeVisible();

		const [ afterNoTemplate, afterNoFeatured, afterValid ] =
			await Promise.all(
				[ noTemplate.id, noFeatured.id, validPost.id ].map( ( id ) =>
					requestUtils.rest( {
						path: `/wp/v2/posts/${ id }`,
						params: { context: 'edit' },
					} )
				)
			);

		expect( afterNoTemplate.meta._pwsocimg_generated_id ).toBe( 0 );
		expect( afterNoFeatured.meta._pwsocimg_generated_id ).toBe( 0 );
		expect( afterValid.meta._pwsocimg_generated_id ).toBeGreaterThan( 0 );
	} );
} );
