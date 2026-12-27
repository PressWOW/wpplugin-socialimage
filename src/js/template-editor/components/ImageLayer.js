/**
 * ImageLayer component — draggable/resizable image overlay.
 *
 * @package
 */

import { useState, useEffect } from '@wordpress/element';
import useDragResize from '../hooks/useDragResize';

export default function ImageLayer( {
	layer,
	scale,
	isSelected,
	zIndex,
	onClick,
	onUpdate,
} ) {
	const [ url, setUrl ] = useState( '' );
	const aspectRatio =
		layer.width && layer.height ? layer.width / layer.height : null;
	const { handleMouseDown, handleResizeDown } = useDragResize(
		layer,
		scale,
		onUpdate,
		{ aspectRatio }
	);

	const handleKeyDown = ( e ) => {
		if ( 'Enter' === e.key || ' ' === e.key ) {
			e.preventDefault();
			onClick();
		}
	};

	useEffect( () => {
		if ( layer.imageId ) {
			const attachment = wp.media.attachment( layer.imageId );
			attachment.fetch().then( () => {
				setUrl( attachment.get( 'url' ) || '' );
			} );
		} else {
			setUrl( '' );
		}
	}, [ layer.imageId ] );

	const style = {
		position: 'absolute',
		left: `${ layer.x * scale }px`,
		top: `${ layer.y * scale }px`,
		width: `${ layer.width * scale }px`,
		height: `${ layer.height * scale }px`,
		overflow: 'hidden',
		cursor: 'move',
		userSelect: 'none',
		zIndex,
		border: isSelected
			? '2px solid var(--wp-admin-theme-color, #3858e9)'
			: '1px dashed rgba(255,255,255,0.3)',
		boxSizing: 'border-box',
	};

	return (
		<div
			className={ `pwsocimg-editor__layer pwsocimg-editor__layer--image${
				isSelected ? ' pwsocimg-editor__layer--selected' : ''
			}` }
			style={ style }
			role="button"
			tabIndex={ 0 }
			onClick={ ( e ) => {
				e.stopPropagation();
				onClick();
			} }
			onKeyDown={ handleKeyDown }
			onMouseDown={ handleMouseDown }
		>
			<span className="pwsocimg-editor__layer-label">
				{ layer.name || 'Image' }
			</span>
			{ url ? (
				<img
					src={ url }
					alt=""
					style={ {
						width: '100%',
						height: '100%',
						objectFit: 'fill',
						pointerEvents: 'none',
						display: 'block',
					} }
				/>
			) : (
				<div
					style={ {
						width: '100%',
						height: '100%',
						background: 'rgba(0,0,0,0.2)',
						display: 'flex',
						alignItems: 'center',
						justifyContent: 'center',
						color: 'rgba(255,255,255,0.5)',
						fontSize: `${ 12 * scale }px`,
						pointerEvents: 'none',
					} }
				>
					No image
				</div>
			) }

			{ isSelected && (
				<button
					type="button"
					aria-label="Resize image layer"
					className="pwsocimg-editor__handle"
					onMouseDown={ handleResizeDown }
					style={ {
						position: 'absolute',
						right: '0',
						bottom: '0',
						width: '10px',
						height: '10px',
						background: 'var(--wp-admin-theme-color, #3858e9)',
						border: 0,
						cursor: 'se-resize',
						padding: 0,
						zIndex: 110,
					} }
				/>
			) }
		</div>
	);
}
