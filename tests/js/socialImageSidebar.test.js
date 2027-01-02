/**
 * SocialImageSidebar PressWOW AI FieldButton integration tests.
 *
 * @package
 */

import { createElement } from '@wordpress/element';
import { act } from 'react';
import { createRoot } from 'react-dom/client';

const mockSetMeta = jest.fn();
const mockApiFetch = jest.fn();

jest.mock( '@wordpress/editor', () => ( {
	PluginDocumentSettingPanel: ( { children } ) => children,
} ) );

jest.mock( '@wordpress/data', () => ( {
	...jest.requireActual( '@wordpress/data' ),
	useSelect: ( selector ) =>
		selector( () => ( {
			getCurrentPostType: () => 'post',
			getCurrentPostId: () => 42,
			getEditedPostAttribute: ( attr ) =>
				attr === 'featured_media' ? 99 : null,
		} ) ),
} ) );

jest.mock( '@wordpress/core-data', () => ( {
	useEntityProp: () => [
		{
			_pwsocimg_template_id: 7,
			_pwsocimg_headline: '',
			_pwsocimg_generated_id: 0,
		},
		mockSetMeta,
	],
} ) );

jest.mock( '@wordpress/api-fetch', () => ( {
	__esModule: true,
	default: ( ...args ) => mockApiFetch( ...args ),
} ) );

import SocialImageSidebar from '../../src/js/sidebar-panel/SocialImageSidebar';

globalThis.IS_REACT_ACT_ENVIRONMENT = true;

describe( 'SocialImageSidebar AI integration', () => {
	afterEach( () => {
		document.body.innerHTML = '';
		delete window.pwsocimgSidebar;
		delete window.pwai;
		mockSetMeta.mockReset();
		mockApiFetch.mockReset();
	} );

	it( 'passes promptFile (and not templatePath) to window.pwai.FieldButton', async () => {
		const capturedProps = [];
		window.pwai = {
			FieldButton: ( props ) => {
				capturedProps.push( props );
				return createElement(
					'button',
					{
						type: 'button',
						'data-testid': 'pwai-field-button',
						onClick: () =>
							props.onGenerated( 'Generated Social Headline' ),
					},
					'AI'
				);
			},
		};
		window.pwsocimgSidebar = {
			postType: 'post',
			defaultTemplateId: 7,
			promptFile:
				'/plugins/presswow-socialimage/prompt-templates/field-image-headline.md',
			aiAvailable: true,
			autoGenerate: true,
		};

		mockApiFetch.mockResolvedValue( [
			{
				id: 7,
				title: 'Headline Banner',
				config: {
					layers: [
						{
							type: 'text',
							textType: 'image_headline',
							visible: true,
						},
					],
				},
			},
		] );

		const container = document.createElement( 'div' );
		document.body.appendChild( container );
		const root = createRoot( container );

		await act( async () => {
			root.render( createElement( SocialImageSidebar ) );
			await Promise.resolve();
		} );

		expect( capturedProps ).toHaveLength( 1 );
		expect( capturedProps[ 0 ] ).toMatchObject( {
			postId: 42,
			promptFile:
				'/plugins/presswow-socialimage/prompt-templates/field-image-headline.md',
		} );
		expect( capturedProps[ 0 ] ).not.toHaveProperty( 'templatePath' );

		const aiButton = container.querySelector(
			'[data-testid="pwai-field-button"]'
		);
		expect( aiButton ).not.toBeNull();
		act( () => {
			aiButton.click();
		} );
		expect( mockSetMeta ).toHaveBeenCalledWith( {
			_pwsocimg_headline: 'Generated Social Headline',
		} );

		act( () => root.unmount() );
	} );
} );
