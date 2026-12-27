/**
 * FeaturedImageLayer component — draggable/resizable placeholder for the post featured image.
 *
 * @package
 */

import useDragResize from '../hooks/useDragResize';

const { pwsocimgSettings } = window;
const i18n = pwsocimgSettings?.i18n || {};

export default function FeaturedImageLayer( {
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

	const fitLabel = {
		cover: 'Cover',
		contain: 'Contain',
		stretch: 'Stretch',
	};

	const style = {
		position: 'absolute',
		left: `${ layer.x * scale }px`,
		top: `${ layer.y * scale }px`,
		width: `${ layer.width * scale }px`,
		height: `${ layer.height * scale }px`,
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
			className={ `pwsocimg-editor__layer pwsocimg-editor__layer--featured-image${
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
				{ layer.name || i18n.featuredImage || 'Featured Image' }
			</span>
			<div
				style={ {
					width: '100%',
					height: '100%',
					background:
						'linear-gradient(135deg, #667eea 0%, #764ba2 100%)',
					display: 'flex',
					flexDirection: 'column',
					alignItems: 'center',
					justifyContent: 'center',
					color: 'rgba(255,255,255,0.6)',
					fontSize: `${ 14 * scale }px`,
					fontWeight: 'bold',
					pointerEvents: 'none',
					gap: `${ 4 * scale }px`,
				} }
			>
				<span>{ i18n.featuredImage || 'Featured Image' }</span>
				<span
					style={ {
						fontSize: `${ 10 * scale }px`,
						fontWeight: 'normal',
					} }
				>
					{ fitLabel[ layer.fit ] || 'Cover' }
				</span>
			</div>

			{ isSelected && (
				<button
					type="button"
					aria-label="Resize featured image layer"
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
