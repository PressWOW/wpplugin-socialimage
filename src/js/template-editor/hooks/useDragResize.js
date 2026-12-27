/**
 * Custom hook for drag and resize on the canvas.
 *
 * @package
 */

import { useState, useCallback, useEffect } from '@wordpress/element';

const CANVAS_WIDTH = 1200;
const CANVAS_HEIGHT = 630;

/**
 * Hook to handle drag and resize of textboxes.
 *
 * @param {Object}                          textbox           Current textbox state.
 * @param {number}                          scale             Canvas scale factor.
 * @param {(...args: unknown[]) => unknown} onUpdate          Callback to update textbox position/size.
 * @param {Object}                          root0             Options.
 * @param {?number}                         root0.aspectRatio Aspect ratio to preserve while resizing.
 * @return {Object} Event handlers and interaction state.
 */
export default function useDragResize(
	textbox,
	scale,
	onUpdate,
	{ aspectRatio = null } = {}
) {
	const [ dragging, setDragging ] = useState( false );
	const [ resizing, setResizing ] = useState( false );
	const [ startPos, setStartPos ] = useState( { x: 0, y: 0 } );
	const [ startBox, setStartBox ] = useState( {
		x: 0,
		y: 0,
		width: 0,
		height: 0,
	} );

	const handleMouseDown = useCallback(
		( e ) => {
			e.stopPropagation();
			e.preventDefault();

			setDragging( true );
			setStartPos( { x: e.clientX, y: e.clientY } );
			setStartBox( {
				x: textbox.x,
				y: textbox.y,
				width: textbox.width,
				height: textbox.height,
			} );
		},
		[ textbox ]
	);

	const handleResizeDown = useCallback(
		( e ) => {
			e.stopPropagation();
			e.preventDefault();

			setResizing( true );
			setStartPos( { x: e.clientX, y: e.clientY } );
			setStartBox( {
				x: textbox.x,
				y: textbox.y,
				width: textbox.width,
				height: textbox.height,
			} );
		},
		[ textbox ]
	);

	useEffect( () => {
		if ( ! dragging && ! resizing ) {
			return;
		}

		const handleMouseMove = ( e ) => {
			const dx = ( e.clientX - startPos.x ) / scale;
			const dy = ( e.clientY - startPos.y ) / scale;

			if ( dragging ) {
				const newX = Math.max(
					0,
					Math.min( CANVAS_WIDTH - startBox.width, startBox.x + dx )
				);
				const newY = Math.max(
					0,
					Math.min( CANVAS_HEIGHT - startBox.height, startBox.y + dy )
				);
				onUpdate( { x: Math.round( newX ), y: Math.round( newY ) } );
			}

			if ( resizing ) {
				let newWidth = Math.max(
					50,
					Math.min( CANVAS_WIDTH - startBox.x, startBox.width + dx )
				);
				let newHeight;

				if ( aspectRatio ) {
					newHeight = newWidth / aspectRatio;
					// Clamp height to canvas and recalculate width if needed.
					if ( newHeight > CANVAS_HEIGHT - startBox.y ) {
						newHeight = CANVAS_HEIGHT - startBox.y;
						newWidth = newHeight * aspectRatio;
					}
					newHeight = Math.max( 20, newHeight );
				} else {
					newHeight = Math.max(
						20,
						Math.min(
							CANVAS_HEIGHT - startBox.y,
							startBox.height + dy
						)
					);
				}

				onUpdate( {
					width: Math.round( newWidth ),
					height: Math.round( newHeight ),
				} );
			}
		};

		const handleMouseUp = () => {
			setDragging( false );
			setResizing( false );
		};

		document.addEventListener( 'mousemove', handleMouseMove );
		document.addEventListener( 'mouseup', handleMouseUp );

		return () => {
			document.removeEventListener( 'mousemove', handleMouseMove );
			document.removeEventListener( 'mouseup', handleMouseUp );
		};
	}, [
		dragging,
		resizing,
		startPos,
		startBox,
		scale,
		onUpdate,
		aspectRatio,
	] );

	return {
		handleMouseDown,
		handleResizeDown,
		isDragging: dragging,
		isResizing: resizing,
	};
}
