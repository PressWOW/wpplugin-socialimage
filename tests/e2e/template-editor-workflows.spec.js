/**
 * PressWOW Social Image template editor E2E workflows.
 *
 * @package
 */

const { test, expect } = require( '@wordpress/e2e-test-utils-playwright' );
const {
	createSocialTemplate,
	resetSocialImageFixtures,
	uploadTestImage,
} = require( './helpers' );

test.describe( 'PressWOW Social Image template editor workflows', () => {
	test.beforeEach( async ( { requestUtils } ) => {
		await resetSocialImageFixtures( requestUtils );
	} );

	test( 'edits layer properties, visibility, deletion, and image layers', async ( {
		admin,
		page,
		requestUtils,
	} ) => {
		const media = await uploadTestImage( requestUtils );
		const template = await createSocialTemplate( requestUtils, {
			title: 'E2E Layer Editor Template',
			config: {
				backgroundColor: '#112233',
				layers: [],
			},
		} );

		await admin.visitAdminPage(
			`admin.php?page=pwsocimg-template-editor&template_id=${ template.id }`
		);

		await page
			.locator( '.pwsocimg-editor__add-layer-select' )
			.selectOption( 'text:title' );
		await page.getByRole( 'button', { name: 'Add Layer' } ).click();

		const textLayerItem = page.locator( '.pwsocimg-editor__layer-item', {
			hasText: 'Title',
		} );
		await textLayerItem.click();

		const propertyPanel = page.locator( '.pwsocimg-editor__panel' );
		await propertyPanel
			.getByRole( 'spinbutton', { name: 'X', exact: true } )
			.fill( '140' );
		await propertyPanel
			.getByRole( 'spinbutton', { name: 'Y', exact: true } )
			.fill( '155' );
		await propertyPanel
			.getByRole( 'spinbutton', { name: 'W', exact: true } )
			.fill( '620' );
		await propertyPanel
			.getByRole( 'spinbutton', { name: 'H', exact: true } )
			.fill( '95' );
		await propertyPanel.getByLabel( 'Font Weight' ).selectOption( 'black' );
		await propertyPanel.getByRole( 'button', { name: 'Center' } ).click();
		await propertyPanel.getByRole( 'button', { name: 'Bottom' } ).click();
		await propertyPanel.getByLabel( 'Text Shadow' ).check();

		await textLayerItem.getByTitle( 'Hide' ).click();

		await page
			.locator( '.pwsocimg-editor__add-layer-select' )
			.selectOption( 'featured_image' );
		await page.getByRole( 'button', { name: 'Add Layer' } ).click();

		const featuredLayerItem = page.locator(
			'.pwsocimg-editor__layer-item',
			{
				hasText: 'Featured Image',
			}
		);
		await featuredLayerItem.getByTitle( 'Delete' ).click();
		await page
			.getByRole( 'dialog', { name: 'Delete Layer' } )
			.getByRole( 'button', { name: 'Delete' } )
			.click();

		await page
			.locator( '.pwsocimg-editor__add-layer-select' )
			.selectOption( 'image' );
		await page.getByRole( 'button', { name: 'Add Layer' } ).click();
		await chooseFirstMediaAttachment( page );

		await page
			.locator(
				'.pwsocimg-editor__bg-color .pwsocimg-editor__color-input'
			)
			.fill( '#334455' );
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

		expect( updated.config.backgroundColor ).toBe( '#334455' );
		expect( updated.config.layers ).toEqual(
			expect.arrayContaining( [
				expect.objectContaining( {
					type: 'text',
					textType: 'title',
					x: 140,
					y: 155,
					width: 620,
					height: 95,
					fontWeight: 'black',
					textAlign: 'center',
					verticalAlign: 'bottom',
					textShadow: true,
					visible: false,
				} ),
				expect.objectContaining( {
					type: 'image',
					imageId: media.id,
				} ),
			] )
		);
		expect(
			updated.config.layers.some(
				( layer ) => 'featured_image' === layer.type
			)
		).toBe( false );
	} );
} );

async function chooseFirstMediaAttachment( page ) {
	const modal = page.locator( '.media-modal' );
	await expect( modal ).toBeVisible();

	await modal.getByRole( 'tab', { name: 'Media Library' } ).click();
	await modal.locator( '.attachment' ).first().click();
	await expect( modal.locator( '.attachment.selected' ) ).toHaveCount( 1 );
	await modal
		.getByRole( 'button', { name: /Select|Add Image|Use this file/ } )
		.click();
	await expect( modal ).toBeHidden();
}
