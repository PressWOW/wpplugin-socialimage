/**
 * Custom hook for drag and resize on the canvas.
 *
 * @package
 */

import { useState, useCallback, useEffect, useRef } from '@wordpress/element';
import { CANVAS_WIDTH, CANVAS_HEIGHT } from '../utils';

const clamp = ( value, min, max ) => Math.max( min, Math.min( max, value ) );

export default function useDragResize(
	textbox,
	scale,
	onUpdate,
	{ aspectRatio = null } = {}
) {
	const [ mode, setMode ] = useState( null );
	const boxRef = useRef( textbox );
	const onUpdateRef = useRef( onUpdate );
	const startRef = useRef( null );
	boxRef.current = textbox;
	onUpdateRef.current = onUpdate;

	const begin = useCallback( ( nextMode, e ) => {
		e.stopPropagation();
		e.preventDefault();
		const { x, y, width, height } = boxRef.current;
		startRef.current = {
			clientX: e.clientX,
			clientY: e.clientY,
			x,
			y,
			width,
			height,
		};
		setMode( nextMode );
	}, [] );

	const handleMouseDown = useCallback(
		( e ) => begin( 'drag', e ),
		[ begin ]
	);
	const handleResizeDown = useCallback(
		( e ) => begin( 'resize', e ),
		[ begin ]
	);

	useEffect( () => {
		if ( ! mode || ! startRef.current ) {
			return;
		}

		const onMove = ( e ) => {
			const s = startRef.current;
			const dx = ( e.clientX - s.clientX ) / scale;
			const dy = ( e.clientY - s.clientY ) / scale;

			if ( 'drag' === mode ) {
				onUpdateRef.current( {
					x: Math.round(
						clamp( s.x + dx, 0, CANVAS_WIDTH - s.width )
					),
					y: Math.round(
						clamp( s.y + dy, 0, CANVAS_HEIGHT - s.height )
					),
				} );
				return;
			}

			const maxW = CANVAS_WIDTH - s.x;
			const maxH = CANVAS_HEIGHT - s.y;
			let width = clamp( s.width + dx, 50, maxW );
			let height = aspectRatio
				? width / aspectRatio
				: clamp( s.height + dy, 20, maxH );

			if ( aspectRatio && height > maxH ) {
				height = maxH;
				width = height * aspectRatio;
			}

			onUpdateRef.current( {
				width: Math.round( width ),
				height: Math.round( Math.max( 20, height ) ),
			} );
		};

		const onUp = () => setMode( null );
		document.addEventListener( 'mousemove', onMove );
		document.addEventListener( 'mouseup', onUp );
		return () => {
			document.removeEventListener( 'mousemove', onMove );
			document.removeEventListener( 'mouseup', onUp );
		};
	}, [ mode, scale, aspectRatio ] );

	return {
		handleMouseDown,
		handleResizeDown,
		isDragging: 'drag' === mode,
		isResizing: 'resize' === mode,
	};
}
