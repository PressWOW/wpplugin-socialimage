/**
 * PressWOW Social Image frontend output E2E tests.
 *
 * @package
 */

const { test, expect } = require( '@wordpress/e2e-test-utils-playwright' );
const {
	createSocialTemplate,
	resetSocialImageFixtures,
	uploadTestImage,
} = require( './helpers' );

test.describe( 'PressWOW Social Image frontend output', () => {
	test.beforeEach( async ( { requestUtils } ) => {
		await resetSocialImageFixtures( requestUtils );
	} );

	test( 'prints generated social image meta tags on a public post page', async ( {
		page,
		requestUtils,
	} ) => {
		const media = await uploadTestImage( requestUtils );
		const template = await createSocialTemplate( requestUtils, {
			title: 'E2E Frontend Template',
		} );
		const post = await requestUtils.createPost( {
			title: 'E2E Frontend Meta Post',
			status: 'publish',
			content: 'Frontend meta output content.',
			featured_media: media.id,
			meta: {
				_pwsocimg_template_id: template.id,
				_pwsocimg_headline: 'Frontend generated headline',
			},
		} );

		const generated = await requestUtils.rest( {
			method: 'POST',
			path: `/pwsocimg/v1/regenerate/${ post.id }`,
		} );

		expect( generated.success ).toBe( true );
		expect( generated.image_url ).toContain( '/uploads/pwsocimg/' );

		await page.goto( post.link );

		await expect(
			page.locator( 'meta[property="og:image"]' )
		).toHaveAttribute( 'content', generated.image_url );
		await expect(
			page.locator( 'meta[name="twitter:image"]' )
		).toHaveAttribute( 'content', generated.image_url );
		await expect(
			page.locator( 'meta[name="twitter:card"]' )
		).toHaveAttribute( 'content', 'summary_large_image' );
	} );
} );
