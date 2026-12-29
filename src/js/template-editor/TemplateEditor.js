/**
 * Main Template Editor component.
 *
 * @package
 */

import { useState, useEffect } from '@wordpress/element';
import {
	Button,
	CheckboxControl,
	Flex,
	Spinner,
	Notice,
} from '@wordpress/components';
import { __ } from '@wordpress/i18n';
import apiFetch from '@wordpress/api-fetch';
import Canvas from './components/Canvas';
import PropertyPanel from './components/PropertyPanel';
import AddLayerButtons from './components/AddLayerButtons';
import LayerPanel from './components/LayerPanel';
import ColorControl from './components/ColorControl';
import {
	CANVAS_WIDTH,
	CANVAS_HEIGHT,
	LAYER_DEFAULTS,
	createDefaultConfig,
	fitToCanvas,
	generateId,
	openMediaPicker,
} from './utils';
import './styles/editor.css';

const titleCase = ( slug ) =>
	slug
		.split( '_' )
		.map( ( w ) => w[ 0 ].toUpperCase() + w.slice( 1 ) )
		.join( ' ' );

export default function TemplateEditor( { templateId: initialId } ) {
	const [ templateId, setTemplateId ] = useState( initialId );
	const [ name, setName ] = useState( '' );
	const [ config, setConfig ] = useState( createDefaultConfig );
	const [ postTypes, setPostTypes ] = useState( [] );
	const [ availablePostTypes, setAvailablePostTypes ] = useState(
		() => window.pwsocimgSettings?.postTypes || []
	);
	const [ fonts, setFonts ] = useState(
		() => window.pwsocimgSettings?.fonts || []
	);
	const [ selectedLayer, setSelectedLayer ] = useState( null );
	const [ saving, setSaving ] = useState( false );
	const [ notice, setNotice ] = useState( null );
	const [ loading, setLoading ] = useState( true );

	useEffect( () => {
		let cancelled = false;
		const settings = window.pwsocimgSettings;

		( async () => {
			try {
				const [ ptData, fontData, template ] = await Promise.all( [
					settings?.postTypes ||
						apiFetch( { path: '/pwsocimg/v1/post-types' } ),
					settings?.fonts ||
						apiFetch( { path: '/pwsocimg/v1/fonts' } ),
					initialId
						? apiFetch( {
								path: `/pwsocimg/v1/templates/${ initialId }`,
							} )
						: null,
				] );
				if ( cancelled ) {
					return;
				}
				setAvailablePostTypes( ptData );
				setFonts( fontData );
				if ( template ) {
					setName( template.title );
					setConfig( template.config || createDefaultConfig() );
					setPostTypes( template.post_types || [] );
				}
			} catch ( err ) {
				if ( ! cancelled ) {
					setNotice( {
						type: 'error',
						message:
							err.message ||
							__( 'An error occurred.', 'presswow-socialimage' ),
					} );
				}
			} finally {
				if ( ! cancelled ) {
					setLoading( false );
				}
			}
		} )();

		return () => {
			cancelled = true;
		};
	}, [ initialId ] );

	const setLayers = ( fn ) =>
		setConfig( ( prev ) => ( { ...prev, layers: fn( prev.layers ) } ) );

	const appendLayer = ( layer ) => {
		setLayers( ( list ) => [ ...list, layer ] );
		setSelectedLayer( layer.id );
	};

	const updateLayer = ( id, updates ) =>
		setLayers( ( list ) =>
			list.map( ( l ) => ( l.id === id ? { ...l, ...updates } : l ) )
		);

	const deleteLayer = ( id ) => {
		setLayers( ( list ) => list.filter( ( l ) => l.id !== id ) );
		setSelectedLayer( ( prev ) => ( prev === id ? null : prev ) );
	};

	const moveLayer = ( from, to ) =>
		setLayers( ( list ) => {
			if (
				from < 0 ||
				to < 0 ||
				from >= list.length ||
				to >= list.length
			) {
				return list;
			}
			const next = [ ...list ];
			next.splice( to, 0, ...next.splice( from, 1 ) );
			return next;
		} );

	const handleAddLayer = ( selection ) => {
		if ( 'image' === selection ) {
			openMediaPicker(
				__( 'Add Image', 'presswow-socialimage' ),
				( attachment ) =>
					appendLayer( {
						...LAYER_DEFAULTS.image,
						id: generateId(),
						imageId: attachment.id,
						name:
							attachment.title ||
							__( 'Image', 'presswow-socialimage' ),
						...fitToCanvas(
							attachment.width || CANVAS_WIDTH,
							attachment.height || CANVAS_HEIGHT
						),
					} )
			);
			return;
		}

		const parts = selection.split( ':' );
		const base = LAYER_DEFAULTS[ parts[ 0 ] ];
		if ( ! base ) {
			return;
		}
		const subtypeKey = { text: 'textType', shape: 'shapeType' }[
			parts[ 0 ]
		];
		appendLayer( {
			...base,
			id: generateId(),
			...( subtypeKey
				? {
						[ subtypeKey ]: parts[ 1 ],
						name: titleCase( parts[ 1 ] ),
					}
				: {} ),
		} );
	};

	const handleSave = async () => {
		setSaving( true );
		setNotice( null );
		try {
			const saved = await apiFetch( {
				path: templateId
					? `/pwsocimg/v1/templates/${ templateId }`
					: '/pwsocimg/v1/templates',
				method: templateId ? 'PUT' : 'POST',
				data: { title: name, config, post_types: postTypes },
			} );
			if ( ! templateId && saved?.id ) {
				setTemplateId( saved.id );
			}
			setNotice( {
				type: 'success',
				message: __( 'Template saved.', 'presswow-socialimage' ),
			} );
		} catch ( err ) {
			setNotice( {
				type: 'error',
				message:
					err.message ||
					__( 'An error occurred.', 'presswow-socialimage' ),
			} );
		}
		setSaving( false );
	};

	if ( loading ) {
		return (
			<div className="pwsocimg-editor pwsocimg-editor--loading">
				<Spinner />
			</div>
		);
	}

	const selectedLayerData = config.layers.find(
		( l ) => l.id === selectedLayer
	);
	const templatesUrl =
		window.pwsocimgSettings?.templatesUrl ||
		`${ window.location.origin }/wp-admin/options-general.php?page=pwsocimg-templates`;

	return (
		<div className="pwsocimg-editor">
			{ notice && (
				<Notice
					className="pwsocimg-editor__notice"
					status={ notice.type }
					isDismissible
					onDismiss={ () => setNotice( null ) }
				>
					{ notice.message }
				</Notice>
			) }

			<div className="pwsocimg-editor__header">
				<a href={ templatesUrl } className="pwsocimg-editor__back-link">
					&larr; { __( 'Back to Templates', 'presswow-socialimage' ) }
				</a>
				<div className="pwsocimg-editor__title-row">
					<input
						type="text"
						value={ name }
						onChange={ ( e ) => setName( e.target.value ) }
						placeholder={ __(
							'Add title',
							'presswow-socialimage'
						) }
						className="pwsocimg-editor__title"
					/>
					<Button
						className="pwsocimg-editor__save-btn"
						variant="primary"
						onClick={ handleSave }
						isBusy={ saving }
						disabled={ saving || ! name }
					>
						{ saving
							? __( 'Saving…', 'presswow-socialimage' )
							: __( 'Save Template', 'presswow-socialimage' ) }
					</Button>
				</div>
			</div>

			<div className="pwsocimg-editor__body">
				<div className="pwsocimg-editor__canvas-area">
					<Canvas
						config={ config }
						selectedLayer={ selectedLayer }
						onSelectLayer={ setSelectedLayer }
						onUpdateLayer={ updateLayer }
					/>
				</div>

				<div className="pwsocimg-editor__sidebar">
					<AddLayerButtons onAdd={ handleAddLayer } />

					<LayerPanel
						layers={ config.layers }
						selectedLayer={ selectedLayer }
						onSelect={ setSelectedLayer }
						onMoveLayer={ moveLayer }
						onToggleVisibility={ ( id ) =>
							setLayers( ( list ) =>
								list.map( ( l ) =>
									l.id === id
										? { ...l, visible: ! l.visible }
										: l
								)
							)
						}
						onDelete={ deleteLayer }
					/>

					{ selectedLayerData && (
						<PropertyPanel
							layer={ selectedLayerData }
							fonts={ fonts }
							onChange={ ( updates ) =>
								updateLayer( selectedLayerData.id, updates )
							}
							onChangeImage={ () =>
								openMediaPicker(
									__(
										'Change Image',
										'presswow-socialimage'
									),
									( att ) =>
										updateLayer( selectedLayerData.id, {
											imageId: att.id,
										} )
								)
							}
						/>
					) }

					<div className="pwsocimg-editor__bg-color">
						<h3>
							{ __( 'Background Color', 'presswow-socialimage' ) }
						</h3>
						<ColorControl
							value={ config.backgroundColor || '#000000' }
							onChange={ ( backgroundColor ) =>
								setConfig( ( prev ) => ( {
									...prev,
									backgroundColor,
								} ) )
							}
						/>
					</div>

					<div className="pwsocimg-editor__post-types">
						<h3>
							{ __(
								'Assign to Post Types',
								'presswow-socialimage'
							) }
						</h3>
						<Flex direction="column" gap={ 2 } align="stretch">
							{ availablePostTypes.map( ( pt ) => (
								<CheckboxControl
									key={ pt.name }
									label={ pt.label }
									checked={ postTypes.includes( pt.name ) }
									onChange={ () =>
										setPostTypes( ( prev ) =>
											prev.includes( pt.name )
												? prev.filter(
														( p ) => p !== pt.name
													)
												: [ ...prev, pt.name ]
										)
									}
								/>
							) ) }
						</Flex>
					</div>
				</div>
			</div>
		</div>
	);
}
