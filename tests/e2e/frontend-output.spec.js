/**
 * PressWOW Social Image frontend meta, JPEG delivery, and RSS2 feed E2E tests.
 *
 * @package
 */

const {
	test,
	expect,
	createSocialTemplate,
	uploadTestImage,
} = require( './helpers' );

test.describe( 'PressWOW Social Image frontend output', () => {
	test( 'prints meta tags, serves a real JPEG asset, and emits RSS2 media/enclosure tags', async ( {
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

		// Real HTTP JPEG delivery check.
		const imageResponse = await page.request.get( generated.image_url );
		expect( imageResponse.status() ).toBe( 200 );
		expect( imageResponse.headers()[ 'content-type' ] ).toContain(
			'image/jpeg'
		);
		expect( ( await imageResponse.body() ).byteLength ).toBeGreaterThan(
			1000
		);

		// Public post OG / Twitter meta tags.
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

		// Live RSS2 feed emits Media RSS + enclosure pointing to the generated image.
		const feedResponse = await page.request.get( '/?feed=rss2' );
		expect( feedResponse.status() ).toBe( 200 );
		const feedXml = await feedResponse.text();
		expect( feedXml ).toContain( '<media:content ' );
		expect( feedXml ).toContain( '<enclosure ' );
		expect( feedXml ).toContain( generated.image_url );
	} );
} );
