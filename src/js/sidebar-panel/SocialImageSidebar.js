/**
 * Social Image Sidebar panel for Gutenberg.
 *
 * @package
 */

import { useState, useEffect, useCallback } from '@wordpress/element';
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
import './styles/sidebar.scss';

const { pwsocimgSidebar } = window;
const i18n = pwsocimgSidebar?.i18n || {};

const PwaiFieldButton = window.pwai?.FieldButton || null;

export default function SocialImageSidebar() {
	const postType = useSelect(
		( select ) => select( 'core/editor' ).getCurrentPostType(),
		[]
	);

	if ( postType !== pwsocimgSidebar?.postType ) {
		return null;
	}

	return <SocialImageSidebarPanel postType={ postType } />;
}

function SocialImageSidebarPanel( { postType } ) {
	const postId = useSelect(
		( select ) => select( 'core/editor' ).getCurrentPostId(),
		[]
	);
	const hasFeaturedImage = useSelect(
		( select ) =>
			!! select( 'core/editor' ).getEditedPostAttribute(
				'featured_media'
			),
		[]
	);

	const [ meta, setMeta ] = useEntityProp( 'postType', postType, 'meta' );

	const updateMeta = useCallback(
		( key, value ) => {
			setMeta( { [ key ]: value } );
		},
		[ setMeta ]
	);

	const templateId = meta?._pwsocimg_template_id || 0;
	const headline = meta?._pwsocimg_headline || '';
	const generatedId = meta?._pwsocimg_generated_id || 0;

	const [ templates, setTemplates ] = useState( [] );
	const [ imageUrl, setImageUrl ] = useState( '' );
	const [ regenerating, setRegenerating ] = useState( false );
	const [ loading, setLoading ] = useState( true );

	// Resolve the effective template: explicit selection or post-type default.
	const defaultTemplateId =
		parseInt( pwsocimgSidebar?.defaultTemplateId, 10 ) || 0;
	const autoGenerate = pwsocimgSidebar?.autoGenerate !== false;
	const noImageMessage = autoGenerate
		? i18n.noImage ||
			__(
				'Social image will be generated on publish.',
				'presswow-socialimage'
			)
		: i18n.noImageManual ||
			__(
				'Automatic generation is disabled for this post type. Click Generate to create a social image.',
				'presswow-socialimage'
			);
	const effectiveTemplateId = templateId || defaultTemplateId;
	const effectiveTemplate = templates.find(
		( t ) => t.id === effectiveTemplateId
	);

	// Check if effective template uses image_headline.
	const hasHeadlinePlaceholder =
		effectiveTemplate?.config?.layers?.some(
			( layer ) =>
				'text' === layer.type && 'image_headline' === layer.textType
		) || false;

	// Load templates for this post type.
	useEffect( () => {
		if ( ! postType ) {
			return;
		}
		const loadData = async () => {
			try {
				const data = await apiFetch( {
					path: `/pwsocimg/v1/templates/post-type/${ postType }`,
				} );
				setTemplates( data );
			} catch {
				// Silently fail.
			}
			setLoading( false );
		};
		loadData();
	}, [ postType ] );

	// Load generated image URL.
	useEffect( () => {
		if ( ! generatedId ) {
			setImageUrl( '' );
			return;
		}
		const loadImage = async () => {
			try {
				const info = await apiFetch( {
					path: `/pwsocimg/v1/image-info/${ postId }`,
				} );
				setImageUrl( info.image_url || '' );
			} catch {
				setImageUrl( '' );
			}
		};
		loadImage();
	}, [ generatedId, postId ] );

	// Regenerate handler — saves current meta before generating.
	const handleRegenerate = useCallback( async () => {
		setRegenerating( true );
		try {
			const result = await apiFetch( {
				path: `/pwsocimg/v1/regenerate/${ postId }`,
				method: 'POST',
				data: {
					template_id: templateId,
					headline,
				},
			} );
			if ( result.image_url ) {
				setImageUrl( result.image_url + '?t=' + Date.now() );
			}
		} catch {
			// Keep the current preview in place if regeneration fails.
		}
		setRegenerating( false );
	}, [ postId, templateId, headline ] );

	// Wait until post type is resolved and templates are loaded.
	if ( loading || ! postType ) {
		return (
			<PluginDocumentSettingPanel
				name="pwsocimg-sidebar"
				title={
					i18n.panelTitle ||
					__( 'Social Image', 'presswow-socialimage' )
				}
				icon="format-image"
			>
				<Spinner />
			</PluginDocumentSettingPanel>
		);
	}

	// No featured image — show info message instead of controls.
	if ( ! hasFeaturedImage ) {
		return (
			<PluginDocumentSettingPanel
				name="pwsocimg-sidebar"
				title={
					i18n.panelTitle ||
					__( 'Social Image', 'presswow-socialimage' )
				}
				icon="format-image"
			>
				<p className="pwsocimg-sidebar__no-image">
					{ i18n.noFeaturedImage ||
						__(
							'The default social image will be used. To generate a post-specific image, set a featured image.',
							'presswow-socialimage'
						) }
				</p>
			</PluginDocumentSettingPanel>
		);
	}

	// No templates assigned to this post type — show info.
	if ( ! templates.length ) {
		return (
			<PluginDocumentSettingPanel
				name="pwsocimg-sidebar"
				title={
					i18n.panelTitle ||
					__( 'Social Image', 'presswow-socialimage' )
				}
				icon="format-image"
			>
				<p className="pwsocimg-sidebar__no-image">
					{ i18n.noTemplates ||
						__(
							'No templates assigned to this post type. Configure templates in Settings > Social Image.',
							'presswow-socialimage'
						) }
				</p>
			</PluginDocumentSettingPanel>
		);
	}

	const templateOptions = [
		{
			label:
				i18n.noTemplate || __( 'Use default', 'presswow-socialimage' ),
			value: 0,
		},
		...templates.map( ( t ) => ( {
			label: t.title,
			value: t.id,
		} ) ),
	];

	return (
		<PluginDocumentSettingPanel
			name="pwsocimg-sidebar"
			title={
				i18n.panelTitle || __( 'Social Image', 'presswow-socialimage' )
			}
			icon="format-image"
		>
			<Flex direction="column" gap={ 4 } align="stretch">
				<SelectControl
					label={
						i18n.template ||
						__( 'Template', 'presswow-socialimage' )
					}
					value={ templateId }
					options={ templateOptions }
					onChange={ ( value ) =>
						updateMeta(
							'_pwsocimg_template_id',
							parseInt( value, 10 )
						)
					}
				/>

				{ hasHeadlinePlaceholder && (
					<div className="pwsocimg-sidebar__headline-row">
						<div className="pwsocimg-sidebar__headline-input">
							<TextControl
								label={
									i18n.headline ||
									__(
										'Image Headline',
										'presswow-socialimage'
									)
								}
								value={ headline }
								onChange={ ( value ) =>
									updateMeta( '_pwsocimg_headline', value )
								}
								help={ __(
									'This text appears on the social image.',
									'presswow-socialimage'
								) }
							/>
						</div>
						{ pwsocimgSidebar?.aiAvailable && PwaiFieldButton && (
							<div className="pwsocimg-sidebar__ai-button">
								<PwaiFieldButton
									postId={ postId }
									templatePath={
										pwsocimgSidebar?.aiTemplatePath
									}
									onGenerated={ ( value ) =>
										updateMeta(
											'_pwsocimg_headline',
											value
										)
									}
								/>
							</div>
						) }
					</div>
				) }

				<div className="pwsocimg-sidebar__preview">
					<div className="pwsocimg-sidebar__preview-header">
						<strong>
							{ i18n.preview ||
								__( 'Preview', 'presswow-socialimage' ) }
						</strong>
						{ ( imageUrl || autoGenerate ) && (
							<Button
								icon="image-rotate"
								label={
									i18n.regenerate ||
									__( 'Regenerate', 'presswow-socialimage' )
								}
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
								{ noImageMessage }
							</p>
							{ ! autoGenerate && (
								<Button
									variant="secondary"
									onClick={ handleRegenerate }
									isBusy={ regenerating }
									disabled={ regenerating }
									className="pwsocimg-sidebar__generate"
								>
									{ i18n.generate ||
										__(
											'Generate',
											'presswow-socialimage'
										) }
								</Button>
							) }
						</>
					) }
				</div>
			</Flex>
		</PluginDocumentSettingPanel>
	);
}
