/**
 * PressWOW Social Image regenerate page E2E tests.
 *
 * @package
 */

const { test, expect } = require( '@wordpress/e2e-test-utils-playwright' );
const {
	createSocialTemplate,
	defaultTemplateConfig,
	resetSocialImageFixtures,
	uploadTestImage,
} = require( './helpers' );

test.describe( 'PressWOW Social Image regenerate page', () => {
	test.beforeEach( async ( { requestUtils } ) => {
		await resetSocialImageFixtures( requestUtils );
	} );

	test( 'renders skipped and generated result rows from batch regeneration', async ( {
		admin,
		page,
		requestUtils,
	} ) => {
		const media = await uploadTestImage( requestUtils );
		const template = await createSocialTemplate( requestUtils, {
			title: 'E2E Regenerate Template',
			config: defaultTemplateConfig(),
		} );

		await requestUtils.createPost( {
			title: 'E2E No Template',
			status: 'publish',
			content: 'No assigned social image template.',
		} );
		await requestUtils.createPost( {
			title: 'E2E No Featured Image',
			status: 'publish',
			content: 'Template requires a featured image.',
			meta: {
				_pwsocimg_template_id: template.id,
			},
		} );
		await requestUtils.createPost( {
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

		await page.getByLabel( /Posts/ ).check();
		await expect(
			page.getByRole( 'button', { name: 'Regenerate' } )
		).toBeEnabled();
		await page.getByRole( 'button', { name: 'Regenerate' } ).click();

		const regenLog = page.locator( '#pwsocimg-regen-log' );
		await expect( regenLog ).toBeVisible();
		await expect( page.locator( '#pwsocimg-regen-done' ) ).toBeVisible();

		await expect( regenLog.getByText( 'E2E No Template' ) ).toBeVisible();
		await expect(
			regenLog.getByText( 'No template assigned' )
		).toBeVisible();
		await expect(
			regenLog.getByText( 'E2E No Featured Image' )
		).toBeVisible();
		await expect(
			regenLog.getByRole( 'cell', {
				name: 'No featured image',
				exact: true,
			} )
		).toBeVisible();
		await expect(
			regenLog.getByText( 'E2E Generated Image' )
		).toBeVisible();
		await expect(
			regenLog.getByRole( 'cell', { name: 'Generated', exact: true } )
		).toBeVisible();
		await expect( page.getByText( '3 / 3 posts processed' ) ).toBeVisible();
	} );
} );
