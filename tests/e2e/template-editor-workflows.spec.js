/**
 * PressWOW Social Image template editor E2E workflow.
 *
 * @package
 */

const {
	test,
	expect,
	createSocialTemplate,
	uploadTestImage,
} = require( './helpers' );

test.describe( 'PressWOW Social Image template editor workflows', () => {
	test( 'edits title, post types, layers, properties, visibility, deletion, and image layers', async ( {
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
			postTypes: [],
		} );

		await admin.visitAdminPage(
			`admin.php?page=pwsocimg-template-editor&template_id=${ template.id }`
		);

		await page
			.locator( '.pwsocimg-editor__title' )
			.fill( 'E2E Updated Template' );

		const addSelect = page.locator( '.pwsocimg-editor__add-layer-select' );
		const addButton = page.locator( '.pwsocimg-editor__add-layer-btn' );

		await addSelect.selectOption( 'shape:circle' );
		await addButton.click();

		await addSelect.selectOption( 'text:title' );
		await addButton.click();

		const textLayerItem = page
			.locator( '.pwsocimg-editor__layer-item' )
			.nth( 0 );
		await textLayerItem.click();

		const propertyPanel = page.locator( '.pwsocimg-editor__panel' );
		const geometryInputs = propertyPanel.locator(
			'.pwsocimg-editor__panel-position input'
		);
		await geometryInputs.nth( 0 ).fill( '140' );
		await geometryInputs.nth( 1 ).fill( '155' );
		await geometryInputs.nth( 2 ).fill( '620' );
		await geometryInputs.nth( 3 ).fill( '95' );
		await propertyPanel
			.locator( 'select', {
				has: page.locator( 'option[value="black"]' ),
			} )
			.selectOption( 'black' );
		const alignGroups = propertyPanel.locator(
			'.pwsocimg-editor__panel-align'
		);
		await alignGroups.nth( 0 ).getByRole( 'button' ).nth( 1 ).click();
		await alignGroups.nth( 1 ).getByRole( 'button' ).nth( 2 ).click();
		await propertyPanel.locator( 'input[type="checkbox"]' ).last().check();

		await textLayerItem
			.locator( '.pwsocimg-editor__layer-visibility' )
			.click();

		await addSelect.selectOption( 'featured_image' );
		await addButton.click();

		await page
			.locator( '.pwsocimg-editor__layer-item' )
			.first()
			.locator( '.pwsocimg-editor__layer-delete' )
			.click();
		await page
			.locator( '.pwsocimg-editor__modal-actions button' )
			.last()
			.click();

		await addSelect.selectOption( 'image' );
		await addButton.click();
		await chooseFirstMediaAttachment( page );

		await page
			.locator( '.pwsocimg-editor__post-types input[type="checkbox"]' )
			.first()
			.check();
		await page
			.locator(
				'.pwsocimg-editor__bg-color .pwsocimg-editor__color-input'
			)
			.fill( '#334455' );
		await page.locator( '.pwsocimg-editor__save-btn' ).click();

		await expect(
			page.locator( '#pwsocimg-template-editor .components-notice' )
		).toBeVisible();

		const updated = await requestUtils.rest( {
			path: `/pwsocimg/v1/templates/${ template.id }`,
		} );

		expect( updated.title ).toBe( 'E2E Updated Template' );
		expect( updated.post_types ).toContain( 'post' );
		expect( updated.config.backgroundColor ).toBe( '#334455' );
		expect( updated.config.layers ).toEqual(
			expect.arrayContaining( [
				expect.objectContaining( {
					type: 'shape',
					shapeType: 'circle',
				} ),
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

		// Reload editor and confirm saved title, background color, and layers hydrate back into the UI.
		await page.reload();
		await expect( page.locator( '.pwsocimg-editor__title' ) ).toHaveValue(
			'E2E Updated Template'
		);
		await expect(
			page.locator(
				'.pwsocimg-editor__bg-color .pwsocimg-editor__color-input'
			)
		).toHaveValue( '#334455' );
		await expect(
			page.locator( '.pwsocimg-editor__layer-item' )
		).toHaveCount( 3 );
	} );
} );

async function chooseFirstMediaAttachment( page ) {
	const modal = page.locator( '.media-modal' );
	await expect( modal ).toBeVisible();

	await modal.locator( '#menu-item-browse' ).click();
	await modal.locator( '.attachment' ).first().click();
	await expect( modal.locator( '.attachment.selected' ) ).toHaveCount( 1 );
	await modal.locator( '.media-button-select' ).click();
	await expect( modal ).toBeHidden();
}
