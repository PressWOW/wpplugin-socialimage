/**
 * Canvas component — renders the 1200x630 preview with all layer types.
 *
 * @package
 */

import { useRef, useState, useEffect } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import useDragResize from '../hooks/useDragResize';
import { CANVAS_WIDTH, CANVAS_HEIGHT } from '../utils';

const DISPLAY_WIDTH = 600;
const SCALE = DISPLAY_WIDTH / CANVAS_WIDTH;

const PLACEHOLDER_TEXTS = {
	title: 'Sample Post Title',
	date: 'February 17, 2026',
	author: 'Jane Doe',
	categories: 'Technology, Design',
	tags: 'WordPress, Plugin',
	image_headline: 'Image Headline',
};

const WEIGHT_MAP = { light: 300, normal: 400, bold: 700, black: 900 };
const VALIGN_MAP = { top: 'flex-start', middle: 'center', bottom: 'flex-end' };
const FIT_LABELS = { cover: 'Cover', contain: 'Contain', stretch: 'Stretch' };

const onActivateKey = ( e, fn ) => {
	if ( 'Enter' === e.key || ' ' === e.key ) {
		e.preventDefault();
		fn();
	}
};

function ImageContent( { imageId } ) {
	const [ url, setUrl ] = useState( '' );

	useEffect( () => {
		if ( ! imageId || ! window.wp?.media ) {
			setUrl( '' );
			return;
		}
		const attachment = window.wp.media.attachment( imageId );
		if ( attachment.get( 'url' ) ) {
			setUrl( attachment.get( 'url' ) );
			return;
		}
		let cancelled = false;
		attachment.fetch().then( () => {
			if ( ! cancelled ) {
				setUrl( attachment.get( 'url' ) || '' );
			}
		} );
		return () => {
			cancelled = true;
		};
	}, [ imageId ] );

	return url ? (
		<img src={ url } alt="" className="pwsocimg-editor__layer-img" />
	) : (
		<div className="pwsocimg-editor__image-empty">
			{ __( 'No image', 'presswow-socialimage' ) }
		</div>
	);
}

function getShapeStyle( layer ) {
	const type = layer.shapeType || 'rectangle';
	const fill = layer.fillColor || '#000000';
	const stroke = layer.strokeColor || '#ffffff';
	const strokeWidth = ( layer.strokeWidth || 0 ) * SCALE;
	const opacity = layer.opacity ?? 1;

	if ( 'line' === type ) {
		const w = layer.width * SCALE;
		const h = layer.height * SCALE;
		return {
			width: `${ Math.hypot( w, h ) }px`,
			height: `${ Math.max( strokeWidth, 2 ) }px`,
			backgroundColor: stroke || fill,
			transform: `rotate(${ Math.atan2( h, w ) * ( 180 / Math.PI ) }deg)`,
			transformOrigin: '0 0',
			opacity,
		};
	}

	return {
		width: '100%',
		height: '100%',
		backgroundColor: fill,
		border:
			strokeWidth > 0 ? `${ strokeWidth }px solid ${ stroke }` : 'none',
		borderRadius: 'circle' === type ? '50%' : undefined,
		opacity,
	};
}

function CanvasLayer( { layer, isSelected, zIndex, onSelect, onUpdate } ) {
	const aspectRatio =
		'image' === layer.type && layer.width && layer.height
			? layer.width / layer.height
			: null;
	const { handleMouseDown, handleResizeDown } = useDragResize(
		layer,
		SCALE,
		onUpdate,
		{ aspectRatio }
	);

	const label =
		layer.name ||
		layer.textType ||
		layer.shapeType ||
		( 'featured_image' === layer.type
			? __( 'Featured Image', 'presswow-socialimage' )
			: __( 'Image', 'presswow-socialimage' ) );

	const textStyle =
		'text' === layer.type
			? {
					fontSize: `${ layer.fontSize * SCALE }px`,
					fontFamily: layer.fontFamily || 'Inter, sans-serif',
					fontWeight:
						WEIGHT_MAP[ layer.fontWeight ] ||
						layer.fontWeight ||
						400,
					fontStyle: layer.fontStyle || 'normal',
					textDecoration: layer.textDecoration || 'none',
					color: layer.color || '#ffffff',
					textAlign: layer.textAlign || 'left',
					lineHeight: layer.lineHeight || 1.3,
					textShadow: layer.textShadow
						? `${ layer.textShadowColor || '#6a6d71' } 0px 0px 1px`
						: 'none',
					justifyContent:
						VALIGN_MAP[ layer.verticalAlign ] || 'flex-start',
				}
			: null;

	return (
		<div
			className={ `pwsocimg-editor__layer pwsocimg-editor__layer--${ layer.type.replace(
				'_',
				'-'
			) }${ isSelected ? ' pwsocimg-editor__layer--selected' : '' }` }
			style={ {
				left: `${ layer.x * SCALE }px`,
				top: `${ layer.y * SCALE }px`,
				width: `${ layer.width * SCALE }px`,
				height: `${ layer.height * SCALE }px`,
				zIndex,
				...textStyle,
			} }
			role="button"
			tabIndex={ 0 }
			onClick={ ( e ) => {
				e.stopPropagation();
				onSelect();
			} }
			onKeyDown={ ( e ) => onActivateKey( e, onSelect ) }
			onMouseDown={ handleMouseDown }
		>
			<span className="pwsocimg-editor__layer-label">{ label }</span>

			{ 'text' === layer.type && (
				<span className="pwsocimg-editor__layer-text">
					{ PLACEHOLDER_TEXTS[ layer.textType ] || layer.textType }
				</span>
			) }
			{ 'featured_image' === layer.type && (
				<div className="pwsocimg-editor__featured-placeholder">
					<span>
						{ __( 'Featured Image', 'presswow-socialimage' ) }
					</span>
					<span className="pwsocimg-editor__featured-fit">
						{ FIT_LABELS[ layer.fit ] || 'Cover' }
					</span>
				</div>
			) }
			{ 'image' === layer.type && (
				<ImageContent imageId={ layer.imageId } />
			) }
			{ 'shape' === layer.type && (
				<div style={ getShapeStyle( layer ) } />
			) }

			{ isSelected && (
				<button
					type="button"
					aria-label={ sprintf(
						/* translators: %s: layer name */
						__( 'Resize %s layer', 'presswow-socialimage' ),
						label
					) }
					className="pwsocimg-editor__handle"
					onMouseDown={ handleResizeDown }
				/>
			) }
		</div>
	);
}

export default function Canvas( {
	config,
	selectedLayer,
	onSelectLayer,
	onUpdateLayer,
} ) {
	const canvasRef = useRef( null );
	const deselectIfSelf = ( e ) => {
		if ( e.target === canvasRef.current ) {
			onSelectLayer( null );
		}
	};

	return (
		<div
			className="pwsocimg-editor__canvas"
			ref={ canvasRef }
			role="button"
			tabIndex={ 0 }
			aria-label={ __( 'Deselect layer', 'presswow-socialimage' ) }
			onClick={ deselectIfSelf }
			onKeyDown={ ( e ) => {
				if ( e.target === canvasRef.current ) {
					onActivateKey( e, () => onSelectLayer( null ) );
				}
			} }
			style={ {
				width: `${ DISPLAY_WIDTH }px`,
				height: `${ CANVAS_HEIGHT * SCALE }px`,
				background: config.backgroundColor || '#000000',
			} }
		>
			{ ( config.layers || [] ).map(
				( layer, index ) =>
					layer.visible && (
						<CanvasLayer
							key={ layer.id }
							layer={ layer }
							isSelected={ selectedLayer === layer.id }
							zIndex={ 10 + index }
							onSelect={ () => onSelectLayer( layer.id ) }
							onUpdate={ ( updates ) =>
								onUpdateLayer( layer.id, updates )
							}
						/>
					)
			) }
		</div>
	);
}
