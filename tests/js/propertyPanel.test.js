/**
 * PropertyPanel geometry input behavior tests.
 *
 * @package
 */

import { createElement } from '@wordpress/element';
import { act } from 'react';
import { createRoot } from 'react-dom/client';
import PropertyPanel from '../../src/js/template-editor/components/PropertyPanel';

globalThis.IS_REACT_ACT_ENVIRONMENT = true;

function renderPanel( props ) {
	const container = document.createElement( 'div' );
	document.body.appendChild( container );
	const root = createRoot( container );

	act( () => {
		root.render( createElement( PropertyPanel, props ) );
	} );

	return { container, root };
}

function setInputValue( input, value ) {
	const descriptor = Object.getOwnPropertyDescriptor(
		window.HTMLInputElement.prototype,
		'value'
	);

	act( () => {
		descriptor.set.call( input, value );
		input.dispatchEvent( new window.Event( 'input', { bubbles: true } ) );
		input.dispatchEvent( new window.Event( 'change', { bubbles: true } ) );
	} );
}

describe( 'PropertyPanel geometry inputs', () => {
	afterEach( () => {
		document.body.innerHTML = '';
	} );

	it( 'allows 0 for W and H on line shapes and falls back when cleared', () => {
		const onChange = jest.fn();
		const lineLayer = {
			id: 'line-1',
			type: 'shape',
			shapeType: 'line',
			name: 'Line',
			visible: true,
			x: 100,
			y: 200,
			width: 400,
			height: 180,
			fillColor: '#000000',
			strokeColor: '#ffffff',
			strokeWidth: 4,
			opacity: 1,
		};

		const { container, root } = renderPanel( {
			layer: lineLayer,
			fonts: [],
			onChange,
			onChangeImage: jest.fn(),
		} );

		const [ xInput, yInput, wInput, hInput ] = container.querySelectorAll(
			'.pwsocimg-editor__panel-position input[type="number"]'
		);

		// Horizontal line: H = 0 must not snap back to 20.
		setInputValue( hInput, '0' );
		expect( onChange ).toHaveBeenLastCalledWith( { height: 0 } );

		// Vertical line: W = 0 must not snap back to 50.
		setInputValue( wInput, '0' );
		expect( onChange ).toHaveBeenLastCalledWith( { width: 0 } );

		// X and Y can be set to 0.
		setInputValue( xInput, '0' );
		expect( onChange ).toHaveBeenLastCalledWith( { x: 0 } );
		setInputValue( yInput, '0' );
		expect( onChange ).toHaveBeenLastCalledWith( { y: 0 } );

		// Clearing W or H falls back cleanly to defaults.
		setInputValue( wInput, '' );
		expect( onChange ).toHaveBeenLastCalledWith( { width: 50 } );
		setInputValue( hInput, '' );
		expect( onChange ).toHaveBeenLastCalledWith( { height: 20 } );

		act( () => root.unmount() );
	} );
} );
