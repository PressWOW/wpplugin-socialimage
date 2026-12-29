/**
 * Social Image Sidebar panel for Gutenberg.
 *
 * @package
 */

import { useState, useEffect } from '@wordpress/element';
import { PluginDocumentSettingPanel } from '@wordpress/editor';
import { useSelect } from '@wordpress/data';
import { useEntityProp } from '@wordpress/core-data';
import {
	SelectControl,
	TextControl,
	Button,
	Flex,
	Spinner,
} from '@wordpress/components';
import { __ } from '@wordpress/i18n';
import apiFetch from '@wordpress/api-fetch';
import { iconImage, iconRotateCw } from '../shared/icons';
import './styles/sidebar.css';

const PwaiFieldButton = window.pwai?.FieldButton || null;

export default function SocialImageSidebar() {
	const postType = useSelect(
		( select ) => select( 'core/editor' ).getCurrentPostType(),
		[]
	);
	return postType === window.pwsocimgSidebar?.postType ? (
		<SocialImageSidebarPanel postType={ postType } />
	) : null;
}

function SocialImageSidebarPanel( { postType } ) {
	const sidebar = window.pwsocimgSidebar || {};
	const { postId, hasFeaturedImage } = useSelect( ( select ) => {
		const editor = select( 'core/editor' );
		return {
			postId: editor.getCurrentPostId(),
			hasFeaturedImage:
				!! editor.getEditedPostAttribute( 'featured_media' ),
		};
	}, [] );

	const [ meta, setMeta ] = useEntityProp( 'postType', postType, 'meta' );
	const updateMeta = ( key, value ) => setMeta( { [ key ]: value } );

	const templateId = meta?._pwsocimg_template_id || 0;
	const headline = meta?._pwsocimg_headline || '';
	const generatedId = meta?._pwsocimg_generated_id || 0;

	const [ templates, setTemplates ] = useState( [] );
	const [ imageUrl, setImageUrl ] = useState( '' );
	const [ loading, setLoading ] = useState( true );
	const [ regenerating, setRegenerating ] = useState( false );

	useEffect( () => {
		if ( ! postType ) {
			return;
		}
		let cancelled = false;
		apiFetch( { path: `/pwsocimg/v1/templates/post-type/${ postType }` } )
			.then( ( data ) => ! cancelled && setTemplates( data ) )
			.catch( () => {} )
			.finally( () => ! cancelled && setLoading( false ) );
		return () => {
			cancelled = true;
		};
	}, [ postType ] );

	useEffect( () => {
		if ( ! generatedId ) {
			setImageUrl( '' );
			return;
		}
		let cancelled = false;
		apiFetch( { path: `/pwsocimg/v1/image-info/${ postId }` } )
			.then(
				( info ) => ! cancelled && setImageUrl( info.image_url || '' )
			)
			.catch( () => ! cancelled && setImageUrl( '' ) );
		return () => {
			cancelled = true;
		};
	}, [ generatedId, postId ] );

	const autoGenerate = sidebar.autoGenerate !== false;
	const effectiveTemplate = templates.find(
		( t ) =>
			t.id === ( templateId || Number( sidebar.defaultTemplateId ) || 0 )
	);
	const hasHeadline = !! effectiveTemplate?.config?.layers?.some(
		( l ) => 'text' === l.type && 'image_headline' === l.textType
	);

	const handleRegenerate = async () => {
		setRegenerating( true );
		try {
			const res = await apiFetch( {
				path: `/pwsocimg/v1/regenerate/${ postId }`,
				method: 'POST',
				data: { template_id: templateId, headline },
			} );
			if ( res.image_url ) {
				setImageUrl( `${ res.image_url }?t=${ Date.now() }` );
			}
		} catch {
			// Keep the current preview in place if regeneration fails.
		}
		setRegenerating( false );
	};

	const renderBody = () => {
		if ( loading || ! postType ) {
			return <Spinner />;
		}
		if ( ! hasFeaturedImage ) {
			return (
				<p className="pwsocimg-sidebar__no-image">
					{ __(
						'The default social image will be used. To generate a post-specific image, set a featured image.',
						'presswow-socialimage'
					) }
				</p>
			);
		}
		if ( ! templates.length ) {
			return (
				<p className="pwsocimg-sidebar__no-image">
					{ __(
						'No templates assigned to this post type. Configure templates in Settings > Social Image.',
						'presswow-socialimage'
					) }
				</p>
			);
		}

		return (
			<Flex direction="column" gap={ 4 } align="stretch">
				<SelectControl
					label={ __( 'Template', 'presswow-socialimage' ) }
					value={ templateId }
					options={ [
						{
							label: __( 'Use default', 'presswow-socialimage' ),
							value: 0,
						},
						...templates.map( ( t ) => ( {
							label: t.title,
							value: t.id,
						} ) ),
					] }
					onChange={ ( v ) =>
						updateMeta( '_pwsocimg_template_id', parseInt( v, 10 ) )
					}
				/>

				{ hasHeadline && (
					<div className="pwsocimg-sidebar__headline-row">
						<div className="pwsocimg-sidebar__headline-input">
							<TextControl
								label={ __(
									'Image Headline',
									'presswow-socialimage'
								) }
								value={ headline }
								onChange={ ( v ) =>
									updateMeta( '_pwsocimg_headline', v )
								}
								help={ __(
									'This text appears on the social image.',
									'presswow-socialimage'
								) }
							/>
						</div>
						{ sidebar.aiAvailable && PwaiFieldButton && (
							<div className="pwsocimg-sidebar__ai-button">
								<PwaiFieldButton
									postId={ postId }
									templatePath={ sidebar.aiTemplatePath }
									onGenerated={ ( v ) =>
										updateMeta( '_pwsocimg_headline', v )
									}
								/>
							</div>
						) }
					</div>
				) }

				<div className="pwsocimg-sidebar__preview">
					<div className="pwsocimg-sidebar__preview-header">
						<strong>
							{ __( 'Preview', 'presswow-socialimage' ) }
						</strong>
						{ ( imageUrl || autoGenerate ) && (
							<Button
								icon={ iconRotateCw }
								label={ __(
									'Regenerate',
									'presswow-socialimage'
								) }
								onClick={ handleRegenerate }
								isBusy={ regenerating }
								disabled={ regenerating }
								size="small"
								className="pwsocimg-sidebar__regenerate"
							/>
						) }
					</div>
					{ imageUrl ? (
						<a
							href={ imageUrl }
							target="_blank"
							rel="noopener noreferrer"
						>
							<img
								src={ imageUrl }
								alt={ __(
									'Generated social preview',
									'presswow-socialimage'
								) }
								className="pwsocimg-sidebar__preview-image"
							/>
						</a>
					) : (
						<>
							<p className="pwsocimg-sidebar__no-image">
								{ autoGenerate
									? __(
											'Social image will be generated on publish.',
											'presswow-socialimage'
										)
									: __(
											'Automatic generation is disabled for this post type. Click Generate to create a social image.',
											'presswow-socialimage'
										) }
							</p>
							{ ! autoGenerate && (
								<Button
									variant="secondary"
									onClick={ handleRegenerate }
									isBusy={ regenerating }
									disabled={ regenerating }
									className="pwsocimg-sidebar__generate"
								>
									{ __( 'Generate', 'presswow-socialimage' ) }
								</Button>
							) }
						</>
					) }
				</div>
			</Flex>
		);
	};

	return (
		<PluginDocumentSettingPanel
			name="pwsocimg-sidebar"
			title={ __( 'Social Image', 'presswow-socialimage' ) }
			icon={ iconImage }
		>
			{ renderBody() }
		</PluginDocumentSettingPanel>
	);
}
