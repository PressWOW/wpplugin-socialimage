/**
 * TextLayer component — draggable/resizable text overlay.
 *
 * @package
 */

import useDragResize from '../hooks/useDragResize';

export default function TextLayer( {
	layer,
	scale,
	isSelected,
	previewText,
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

	// Map named weights to CSS numeric values (CSS only accepts 'normal' and 'bold' as keywords).
	const weightMap = { light: 300, normal: 400, bold: 700, black: 900 };
	const cssWeight = weightMap[ layer.fontWeight ] || layer.fontWeight || 400;

	// Map vertical alignment to CSS justify-content (flex column).
	const vAlignMap = {
		top: 'flex-start',
		middle: 'center',
		bottom: 'flex-end',
	};
	const cssVAlign = vAlignMap[ layer.verticalAlign ] || 'flex-start';

	const style = {
		position: 'absolute',
		left: `${ layer.x * scale }px`,
		top: `${ layer.y * scale }px`,
		width: `${ layer.width * scale }px`,
		height: `${ layer.height * scale }px`,
		fontSize: `${ layer.fontSize * scale }px`,
		fontFamily: layer.fontFamily || 'Inter, sans-serif',
		fontWeight: cssWeight,
		fontStyle: layer.fontStyle || 'normal',
		textDecoration: layer.textDecoration || 'none',
		color: layer.color || '#ffffff',
		textAlign: layer.textAlign || 'left',
		lineHeight: layer.lineHeight || 1.3,
		textShadow: layer.textShadow
			? `${ layer.textShadowColor || '#6a6d71' } 0px 0px 1px`
			: 'none',
		overflow: 'hidden',
		cursor: 'move',
		userSelect: 'none',
		zIndex,
		border: isSelected
			? '2px solid var(--wp-admin-theme-color, #3858e9)'
			: '1px dashed rgba(255,255,255,0.5)',
		boxSizing: 'border-box',
		padding: `${ 2 * scale }px`,
		display: 'flex',
		flexDirection: 'column',
		justifyContent: cssVAlign,
	};

	return (
		<div
			className={ `pwsocimg-editor__layer pwsocimg-editor__layer--text${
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
				{ layer.name || layer.textType }
			</span>
			<span className="pwsocimg-editor__layer-text">{ previewText }</span>

			{ /* Resize handle (bottom-right corner) */ }
			{ isSelected && (
				<button
					type="button"
					aria-label="Resize text layer"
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
