/**
 * Shared constants and helpers for the Template Editor.
 *
 * @package
 */

export const CANVAS_WIDTH = 1200;
export const CANVAS_HEIGHT = 630;

export const LAYER_DEFAULTS = {
	featured_image: {
		type: 'featured_image',
		visible: true,
		x: 0,
		y: 0,
		width: CANVAS_WIDTH,
		height: CANVAS_HEIGHT,
		fit: 'cover',
		name: 'Featured Image',
	},
	text: {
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
	},
	shape: {
		type: 'shape',
		visible: true,
		x: 0,
		y: 450,
		width: CANVAS_WIDTH,
		height: 180,
		shapeType: 'rectangle',
		fillColor: '#000000',
		strokeColor: '#ffffff',
		strokeWidth: 0,
		opacity: 0.7,
	},
	image: {
		type: 'image',
		visible: true,
		x: 0,
		y: 0,
		width: CANVAS_WIDTH,
		height: CANVAS_HEIGHT,
		imageId: 0,
	},
};

export const generateId = () =>
	`layer_${ Date.now() }_${ Math.random().toString( 36 ).slice( 2, 7 ) }`;

export const createDefaultConfig = () => ( {
	backgroundColor: '#000000',
	layers: [ { ...LAYER_DEFAULTS.featured_image, id: generateId() } ],
} );

export function fitToCanvas( width, height ) {
	const scale = Math.min( 1, CANVAS_WIDTH / width, CANVAS_HEIGHT / height );
	return {
		width: Math.round( width * scale ),
		height: Math.round( height * scale ),
	};
}

export function openMediaPicker( title, onSelect ) {
	const frame = window.wp.media( {
		title,
		multiple: false,
		library: { type: 'image' },
	} );
	frame.on( 'select', () => {
		const attachment = frame.state().get( 'selection' ).first()?.toJSON();
		if ( attachment ) {
			onSelect( attachment );
		}
	} );
	frame.open();
}
