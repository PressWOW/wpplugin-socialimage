/**
 * ShapeLayer component — draggable/resizable CSS-based shape preview.
 *
 * @package
 */

import useDragResize from '../hooks/useDragResize';

export default function ShapeLayer( {
	layer,
	scale,
	isSelected,
	zIndex,
	onClick,
	onUpdate,
} ) {
	const { handleMouseDown, handleResizeDown } = useDragResize(
		layer,
		scale,
		onUpdate
	);

	const handleKeyDown = ( e ) => {
		if ( 'Enter' === e.key || ' ' === e.key ) {
			e.preventDefault();
			onClick();
		}
	};

	const shapeType = layer.shapeType || 'rectangle';
	const fillColor = layer.fillColor || '#000000';
	const strokeColor = layer.strokeColor || '#ffffff';
	const strokeWidth = ( layer.strokeWidth || 0 ) * scale;
	const opacity = layer.opacity ?? 1;

	const baseStyle = {
		position: 'absolute',
		left: `${ layer.x * scale }px`,
		top: `${ layer.y * scale }px`,
		width: `${ layer.width * scale }px`,
		height: `${ layer.height * scale }px`,
		cursor: 'move',
		userSelect: 'none',
		zIndex,
		boxSizing: 'border-box',
	};

	let shapeStyle = {};

	if ( 'rectangle' === shapeType ) {
		shapeStyle = {
			backgroundColor: fillColor,
			border:
				strokeWidth > 0
					? `${ strokeWidth }px solid ${ strokeColor }`
					: 'none',
			opacity,
		};
	} else if ( 'circle' === shapeType ) {
		shapeStyle = {
			backgroundColor: fillColor,
			border:
				strokeWidth > 0
					? `${ strokeWidth }px solid ${ strokeColor }`
					: 'none',
			borderRadius: '50%',
			opacity,
		};
	} else if ( 'line' === shapeType ) {
		const w = layer.width * scale;
		const h = layer.height * scale;
		const length = Math.sqrt( w * w + h * h );
		const angle = Math.atan2( h, w ) * ( 180 / Math.PI );

		shapeStyle = {
			width: `${ length }px`,
			height: `${ Math.max( strokeWidth, 2 ) }px`,
			backgroundColor: strokeColor || fillColor,
			transform: `rotate(${ angle }deg)`,
			transformOrigin: '0 0',
			opacity,
		};
	}

	const selectionBorder = isSelected
		? '2px solid var(--wp-admin-theme-color, #3858e9)'
		: '1px dashed rgba(255,255,255,0.3)';

	return (
		<div
			className={ `pwsocimg-editor__layer pwsocimg-editor__layer--shape${
				isSelected ? ' pwsocimg-editor__layer--selected' : ''
			}` }
			style={ { ...baseStyle, outline: selectionBorder } }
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
				{ layer.name || shapeType }
			</span>
			<div
				style={ {
					...shapeStyle,
					width: '100%',
					height: '100%',
					...( 'line' === shapeType ? shapeStyle : {} ),
				} }
			/>

			{ isSelected && (
				<button
					type="button"
					aria-label="Resize shape layer"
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
