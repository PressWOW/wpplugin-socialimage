/**
 * useDragResize behavior tests.
 *
 * @package
 */

import { createElement } from '@wordpress/element';
import { act } from 'react';
import { createRoot } from 'react-dom/client';
import useDragResize from '../../src/js/template-editor/hooks/useDragResize';

globalThis.IS_REACT_ACT_ENVIRONMENT = true;

function Harness( { box, scale, onUpdate, aspectRatio = null } ) {
	const handlers = useDragResize( box, scale, onUpdate, { aspectRatio } );

	window.__pwsocimgHandlers = handlers;

	return createElement(
		'div',
		null,
		createElement(
			'button',
			{
				type: 'button',
				id: 'drag',
				onMouseDown: handlers.handleMouseDown,
			},
			'drag'
		),
		createElement(
			'button',
			{
				type: 'button',
				id: 'resize',
				onMouseDown: handlers.handleResizeDown,
			},
			'resize'
		)
	);
}

function renderHarness( props ) {
	const container = document.createElement( 'div' );
	document.body.appendChild( container );
	const root = createRoot( container );

	act( () => {
		root.render( createElement( Harness, props ) );
	} );

	return { container, root };
}

function mouse( target, type, x, y ) {
	act( () => {
		target.dispatchEvent(
			new window.MouseEvent( type, {
				bubbles: true,
				cancelable: true,
				clientX: x,
				clientY: y,
			} )
		);
	} );
}

describe( 'useDragResize', () => {
	afterEach( () => {
		delete window.__pwsocimgHandlers;
		document.body.innerHTML = '';
	} );

	it( 'moves a layer using the canvas scale and clamps it inside canvas bounds', () => {
		const onUpdate = jest.fn();
		const { container, root } = renderHarness( {
			box: { x: 1100, y: 600, width: 200, height: 80 },
			scale: 2,
			onUpdate,
		} );

		mouse( container.querySelector( '#drag' ), 'mousedown', 100, 100 );

		expect( window.__pwsocimgHandlers.isDragging ).toBe( true );

		mouse( document, 'mousemove', 300, 300 );
		mouse( document, 'mouseup', 300, 300 );

		expect( onUpdate ).toHaveBeenLastCalledWith( { x: 1000, y: 550 } );
		expect( window.__pwsocimgHandlers.isDragging ).toBe( false );

		act( () => root.unmount() );
	} );

	it( 'resizes freely with minimum dimensions when no aspect ratio is provided', () => {
		const onUpdate = jest.fn();
		const { container, root } = renderHarness( {
			box: { x: 20, y: 30, width: 100, height: 100 },
			scale: 1,
			onUpdate,
		} );

		mouse( container.querySelector( '#resize' ), 'mousedown', 100, 100 );

		expect( window.__pwsocimgHandlers.isResizing ).toBe( true );

		mouse( document, 'mousemove', -1000, -1000 );
		mouse( document, 'mouseup', -1000, -1000 );

		expect( onUpdate ).toHaveBeenLastCalledWith( {
			width: 50,
			height: 20,
		} );
		expect( window.__pwsocimgHandlers.isResizing ).toBe( false );

		act( () => root.unmount() );
	} );

	it( 'preserves aspect ratio and clamps height to remaining canvas space', () => {
		const onUpdate = jest.fn();
		const { container, root } = renderHarness( {
			box: { x: 100, y: 100, width: 200, height: 100 },
			scale: 1,
			onUpdate,
			aspectRatio: 2,
		} );

		mouse( container.querySelector( '#resize' ), 'mousedown', 0, 0 );
		mouse( document, 'mousemove', 5000, 0 );

		expect( onUpdate ).toHaveBeenLastCalledWith( {
			width: 1060,
			height: 530,
		} );

		act( () => root.unmount() );
	} );
} );
