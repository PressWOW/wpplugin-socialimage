/**
 * Main Template Editor component.
 *
 * @package
 */

import { useState, useEffect, useCallback } from '@wordpress/element';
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
import './styles/editor.scss';

const { pwsocimgSettings } = window;
const i18n = pwsocimgSettings?.i18n || {};

const DEFAULT_FEATURED_IMAGE_LAYER = {
	type: 'featured_image',
	visible: true,
	x: 0,
	y: 0,
	width: 1200,
	height: 630,
	fit: 'cover',
	name: 'Featured Image',
};

const DEFAULT_TEXT_LAYER = {
	type: 'text',
	visible: true,
	x: 50,
	y: 400,
	width: 500,
	height: 80,
	fontSize: 32,
	fontFamily: 'Inter',
	fontWeight: 'bold',
	fontStyle: 'normal',
	textDecoration: 'none',
	color: '#ffffff',
	textAlign: 'left',
	verticalAlign: 'top',
	lineHeight: 1.3,
	textShadow: false,
	textShadowColor: '#6a6d71',
};

const DEFAULT_SHAPE_LAYER = {
	type: 'shape',
	visible: true,
	x: 0,
	y: 450,
	width: 1200,
	height: 180,
	shapeType: 'rectangle',
	fillColor: '#000000',
	strokeColor: '#ffffff',
	strokeWidth: 0,
	opacity: 0.7,
};

const DEFAULT_IMAGE_LAYER = {
	type: 'image',
	visible: true,
	x: 0,
	y: 0,
	width: 1200,
	height: 630,
	imageId: 0,
};

function generateId() {
	return `layer_${ Date.now() }_${ Math.random()
		.toString( 36 )
		.slice( 2, 7 ) }`;
}

/**
 * Default config for new templates — starts with a full-size featured image.
 */
function createDefaultConfig() {
	return {
		backgroundColor: '#000000',
		layers: [ { ...DEFAULT_FEATURED_IMAGE_LAYER, id: generateId() } ],
	};
}

export default function TemplateEditor( { templateId } ) {
	const [ name, setName ] = useState( '' );
	const [ config, setConfig ] = useState( createDefaultConfig() );
	const [ postTypes, setPostTypes ] = useState( [] );
	const [ availablePostTypes, setAvailablePostTypes ] = useState( [] );
	const [ fonts, setFonts ] = useState( [] );
	const [ selectedLayer, setSelectedLayer ] = useState( null );
	const [ saving, setSaving ] = useState( false );
	const [ notice, setNotice ] = useState( null );
	const [ loading, setLoading ] = useState( true );

	// Load template data.
	useEffect( () => {
		const loadData = async () => {
			try {
				const [ ptData, fontData ] = await Promise.all( [
					apiFetch( { path: '/pwsocimg/v1/post-types' } ),
					apiFetch( { path: '/pwsocimg/v1/fonts' } ),
				] );
				setAvailablePostTypes( ptData );
				setFonts( fontData );

				if ( templateId ) {
					const template = await apiFetch( {
						path: `/pwsocimg/v1/templates/${ templateId }`,
					} );
					setName( template.title );
					setConfig( template.config || createDefaultConfig() );
					setPostTypes( template.post_types || [] );
				}
			} catch ( err ) {
				setNotice( {
					type: 'error',
					message: err.message || i18n.error,
				} );
			}
			setLoading( false );
		};
		loadData();
	}, [ templateId ] );

	// Save template.
	const handleSave = useCallback( async () => {
		setSaving( true );
		setNotice( null );

		try {
			const method = templateId ? 'PUT' : 'POST';
			const path = templateId
				? `/pwsocimg/v1/templates/${ templateId }`
				: '/pwsocimg/v1/templates';

			await apiFetch( {
				path,
				method,
				data: {
					title: name,
					config,
					post_types: postTypes,
				},
			} );

			setNotice( { type: 'success', message: i18n.saved || 'Saved!' } );
		} catch ( err ) {
			setNotice( { type: 'error', message: err.message || i18n.error } );
		}

		setSaving( false );
	}, [ templateId, name, config, postTypes ] );

	// Update background color.
	const setBackgroundColor = useCallback( ( backgroundColor ) => {
		setConfig( ( prev ) => ( { ...prev, backgroundColor } ) );
	}, [] );

	// Append a completed layer and select it.
	const appendLayer = useCallback( ( layer ) => {
		setConfig( ( prev ) => ( {
			...prev,
			layers: [ ...prev.layers, layer ],
		} ) );
		setSelectedLayer( layer.id );
	}, [] );

	// Add a featured image layer.
	const addFeaturedImageLayer = useCallback( () => {
		const id = generateId();
		const newLayer = {
			...DEFAULT_FEATURED_IMAGE_LAYER,
			id,
		};
		appendLayer( newLayer );
	}, [ appendLayer ] );

	// Add a text layer.
	const addTextLayer = useCallback(
		( textType ) => {
			const id = generateId();
			const newLayer = {
				...DEFAULT_TEXT_LAYER,
				id,
				textType,
				name: textType
					.split( '_' )
					.map( ( w ) => w.charAt( 0 ).toUpperCase() + w.slice( 1 ) )
					.join( ' ' ),
			};
			appendLayer( newLayer );
		},
		[ appendLayer ]
	);

	// Add a shape layer.
	const addShapeLayer = useCallback(
		( shapeType ) => {
			const id = generateId();
			const newLayer = {
				...DEFAULT_SHAPE_LAYER,
				id,
				shapeType,
				name:
					shapeType.charAt( 0 ).toUpperCase() + shapeType.slice( 1 ),
			};
			appendLayer( newLayer );
		},
		[ appendLayer ]
	);

	// Add an image layer (opens WP media library).
	const addImageLayer = useCallback( () => {
		const frame = wp.media( {
			title: i18n.addImage || 'Add Image',
			multiple: false,
			library: { type: 'image' },
		} );
		frame.on( 'select', () => {
			const attachment = frame
				.state()
				.get( 'selection' )
				.first()
				.toJSON();
			const id = generateId();

			// Scale image to fit canvas while preserving aspect ratio.
			const imgW = attachment.width || 1200;
			const imgH = attachment.height || 630;
			const ratio = imgW / imgH;
			let layerW = imgW;
			let layerH = imgH;

			if ( layerW > 1200 || layerH > 630 ) {
				if ( ratio > 1200 / 630 ) {
					layerW = 1200;
					layerH = Math.round( 1200 / ratio );
				} else {
					layerH = 630;
					layerW = Math.round( 630 * ratio );
				}
			}

			const newLayer = {
				...DEFAULT_IMAGE_LAYER,
				id,
				imageId: attachment.id,
				name: attachment.title || 'Image',
				width: layerW,
				height: layerH,
			};
			appendLayer( newLayer );
		} );
		frame.open();
	}, [ appendLayer ] );

	// Update a layer.
	const updateLayer = useCallback( ( id, updates ) => {
		setConfig( ( prev ) => ( {
			...prev,
			layers: prev.layers.map( ( l ) =>
				l.id === id ? { ...l, ...updates } : l
			),
		} ) );
	}, [] );

	// Delete a layer.
	const deleteLayer = useCallback( ( id ) => {
		setConfig( ( prev ) => ( {
			...prev,
			layers: prev.layers.filter( ( l ) => l.id !== id ),
		} ) );
		setSelectedLayer( ( prev ) => ( prev === id ? null : prev ) );
	}, [] );

	// Move a layer from one index to another (used by drag-and-drop).
	const moveLayer = useCallback( ( fromIndex, toIndex ) => {
		setConfig( ( prev ) => {
			const layers = [ ...prev.layers ];
			if ( fromIndex < 0 || fromIndex >= layers.length ) {
				return prev;
			}
			if ( toIndex < 0 || toIndex >= layers.length ) {
				return prev;
			}
			const [ moved ] = layers.splice( fromIndex, 1 );
			layers.splice( toIndex, 0, moved );
			return { ...prev, layers };
		} );
	}, [] );

	// Toggle layer visibility.
	const toggleLayerVisibility = useCallback( ( id ) => {
		setConfig( ( prev ) => ( {
			...prev,
			layers: prev.layers.map( ( l ) =>
				l.id === id ? { ...l, visible: ! l.visible } : l
			),
		} ) );
	}, [] );

	// Change image for an image layer.
	const changeLayerImage = useCallback(
		( id ) => {
			const frame = wp.media( {
				title: i18n.changeImage || 'Change Image',
				multiple: false,
				library: { type: 'image' },
			} );
			frame.on( 'select', () => {
				const attachment = frame
					.state()
					.get( 'selection' )
					.first()
					.toJSON();
				updateLayer( id, { imageId: attachment.id } );
			} );
			frame.open();
		},
		[ updateLayer ]
	);

	// Toggle post type assignment.
	const togglePostType = useCallback( ( pt ) => {
		setPostTypes( ( prev ) =>
			prev.includes( pt )
				? prev.filter( ( p ) => p !== pt )
				: [ ...prev, pt ]
		);
	}, [] );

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
				<a
					href={
						pwsocimgSettings.templatesUrl ||
						window.location.origin +
							'/wp-admin/options-general.php?page=pwsocimg-templates'
					}
					className="pwsocimg-editor__back-link"
				>
					&larr; { i18n.backToTemplates || 'Back to Templates' }
				</a>
				<div className="pwsocimg-editor__title-row">
					<input
						type="text"
						value={ name }
						onChange={ ( e ) => setName( e.target.value ) }
						placeholder={ i18n.addTitle || 'Add title' }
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
							? i18n.saving || 'Saving...'
							: i18n.save || 'Save Template' }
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
					<AddLayerButtons
						onAddText={ addTextLayer }
						onAddShape={ addShapeLayer }
						onAddImage={ addImageLayer }
						onAddFeaturedImage={ addFeaturedImageLayer }
					/>

					<LayerPanel
						layers={ config.layers }
						selectedLayer={ selectedLayer }
						onSelect={ setSelectedLayer }
						onMoveLayer={ moveLayer }
						onToggleVisibility={ toggleLayerVisibility }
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
								changeLayerImage( selectedLayerData.id )
							}
						/>
					) }

					<div className="pwsocimg-editor__bg-color">
						<h3>{ i18n.backgroundColor || 'Background Color' }</h3>
						<ColorControl
							value={ config.backgroundColor || '#000000' }
							onChange={ setBackgroundColor }
						/>
					</div>

					<div className="pwsocimg-editor__post-types">
						<h3>
							{ i18n.postTypes ||
								__(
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
									onChange={ () => togglePostType( pt.name ) }
								/>
							) ) }
						</Flex>
					</div>
				</div>
			</div>
		</div>
	);
}
