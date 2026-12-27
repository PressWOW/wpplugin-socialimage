/**
 * Canvas component — renders the 1200x630 preview with all layer types.
 *
 * @package
 */

import { useRef, useCallback } from '@wordpress/element';
import TextLayer from './TextLayer';
import ImageLayer from './ImageLayer';
import ShapeLayer from './ShapeLayer';
import FeaturedImageLayer from './FeaturedImageLayer';

const CANVAS_WIDTH = 1200;
const CANVAS_HEIGHT = 630;
const DISPLAY_WIDTH = 600;

// Sample placeholder texts for text layer preview.
const PLACEHOLDER_TEXTS = {
	title: 'Sample Post Title',
	date: 'February 17, 2026',
	author: 'Jane Doe',
	categories: 'Technology, Design',
	tags: 'WordPress, Plugin',
	image_headline: 'Image Headline',
};

export default function Canvas( {
	config,
	selectedLayer,
	onSelectLayer,
	onUpdateLayer,
} ) {
	const canvasRef = useRef( null );
	const scale = DISPLAY_WIDTH / CANVAS_WIDTH;
	const displayHeight = CANVAS_HEIGHT * scale;

	const handleCanvasClick = useCallback(
		( e ) => {
			if ( e.target === canvasRef.current ) {
				onSelectLayer( null );
			}
		},
		[ onSelectLayer ]
	);

	const handleCanvasKeyDown = useCallback(
		( e ) => {
			if (
				e.target === canvasRef.current &&
				( 'Enter' === e.key || ' ' === e.key )
			) {
				e.preventDefault();
				onSelectLayer( null );
			}
		},
		[ onSelectLayer ]
	);

	const layers = config.layers || [];
	const backgroundColor = config.backgroundColor || '#000000';

	return (
		<div
			className="pwsocimg-editor__canvas"
			ref={ canvasRef }
			role="button"
			tabIndex={ 0 }
			aria-label="Deselect layer"
			onClick={ handleCanvasClick }
			onKeyDown={ handleCanvasKeyDown }
			style={ {
				width: `${ DISPLAY_WIDTH }px`,
				height: `${ displayHeight }px`,
				position: 'relative',
				overflow: 'hidden',
				background: backgroundColor,
			} }
		>
			{ /* Render layers in z-order (index 0 = bottom) */ }
			{ layers.map( ( layer, index ) => {
				if ( ! layer.visible ) {
					return null;
				}

				const zIndex = 10 + index;
				const isSelected = selectedLayer === layer.id;
				const commonProps = {
					layer,
					scale,
					isSelected,
					zIndex,
					onClick: () => onSelectLayer( layer.id ),
					onUpdate: ( updates ) => onUpdateLayer( layer.id, updates ),
				};

				if ( 'text' === layer.type ) {
					return (
						<TextLayer
							key={ layer.id }
							{ ...commonProps }
							previewText={
								PLACEHOLDER_TEXTS[ layer.textType ] ||
								layer.textType
							}
						/>
					);
				}

				if ( 'image' === layer.type ) {
					return <ImageLayer key={ layer.id } { ...commonProps } />;
				}

				if ( 'shape' === layer.type ) {
					return <ShapeLayer key={ layer.id } { ...commonProps } />;
				}

				if ( 'featured_image' === layer.type ) {
					return (
						<FeaturedImageLayer
							key={ layer.id }
							{ ...commonProps }
						/>
					);
				}

				return null;
			} ) }
		</div>
	);
}
