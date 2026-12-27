/**
 * PropertyPanel component — edit selected layer properties (type-aware).
 *
 * @package
 */

import {
	SelectControl,
	RangeControl,
	TextControl,
	Flex,
	Button,
	ToggleControl,
} from '@wordpress/components';
import { __ } from '@wordpress/i18n';
import ColorControl from './ColorControl';

const { pwsocimgSettings } = window;
const i18n = pwsocimgSettings?.i18n || {};

export default function PropertyPanel( {
	layer,
	fonts,
	onChange,
	onChangeImage,
} ) {
	return (
		<div className="pwsocimg-editor__panel">
			<Flex direction="column" gap={ 4 } align="stretch">
				<h3>{ layer.name || layer.type }</h3>

				{ /* Position & size — all types */ }
				<div className="pwsocimg-editor__panel-position">
					<TextControl
						label={ __( 'X', 'presswow-socialimage' ) }
						type="number"
						value={ String( layer.x ) }
						onChange={ ( v ) =>
							onChange( { x: parseInt( v, 10 ) || 0 } )
						}
					/>
					<TextControl
						label={ __( 'Y', 'presswow-socialimage' ) }
						type="number"
						value={ String( layer.y ) }
						onChange={ ( v ) =>
							onChange( { y: parseInt( v, 10 ) || 0 } )
						}
					/>
					<TextControl
						label={ __( 'W', 'presswow-socialimage' ) }
						type="number"
						value={ String( layer.width ) }
						onChange={ ( v ) =>
							onChange( { width: parseInt( v, 10 ) || 50 } )
						}
					/>
					<TextControl
						label={ __( 'H', 'presswow-socialimage' ) }
						type="number"
						value={ String( layer.height ) }
						onChange={ ( v ) =>
							onChange( { height: parseInt( v, 10 ) || 20 } )
						}
					/>
				</div>

				{ /* Text layer properties */ }
				{ 'text' === layer.type && (
					<TextProperties
						layer={ layer }
						fonts={ fonts }
						onChange={ onChange }
					/>
				) }

				{ /* Image layer properties */ }
				{ 'image' === layer.type && (
					<div className="pwsocimg-editor__panel-section">
						<Button variant="secondary" onClick={ onChangeImage }>
							{ i18n.changeImage ||
								__( 'Change Image', 'presswow-socialimage' ) }
						</Button>
					</div>
				) }

				{ /* Featured image layer properties */ }
				{ 'featured_image' === layer.type && (
					<FeaturedImageProperties
						layer={ layer }
						onChange={ onChange }
					/>
				) }

				{ /* Shape layer properties */ }
				{ 'shape' === layer.type && (
					<ShapeProperties layer={ layer } onChange={ onChange } />
				) }
			</Flex>
		</div>
	);
}

function FeaturedImageProperties( { layer, onChange } ) {
	const imageSizes = pwsocimgSettings?.imageSizes || [];

	const sizeOptions = [
		{
			label: i18n.customSize || __( 'Custom', 'presswow-socialimage' ),
			value: '',
		},
		...imageSizes.map( ( s ) => ( {
			label: s.label,
			value: s.slug,
		} ) ),
	];

	const handleSizeChange = ( slug ) => {
		if ( ! slug ) {
			onChange( { imageSize: '' } );
			return;
		}
		const size = imageSizes.find( ( s ) => s.slug === slug );
		if ( size ) {
			const ratio = size.width / size.height;
			let newWidth = layer.width;
			let newHeight = Math.round( newWidth / ratio );

			// Fit within canvas bounds (1200×630).
			if ( newHeight > 630 ) {
				newHeight = 630;
				newWidth = Math.round( 630 * ratio );
			}
			if ( newWidth > 1200 ) {
				newWidth = 1200;
				newHeight = Math.round( 1200 / ratio );
			}

			onChange( { imageSize: slug, width: newWidth, height: newHeight } );
		}
	};

	return (
		<Flex direction="column" gap={ 4 } align="stretch">
			<SelectControl
				label={
					i18n.imageSize || __( 'Image Size', 'presswow-socialimage' )
				}
				value={ layer.imageSize || '' }
				options={ sizeOptions }
				onChange={ handleSizeChange }
			/>

			<SelectControl
				label={
					i18n.imageFit || __( 'Image Fit', 'presswow-socialimage' )
				}
				value={ layer.fit || 'cover' }
				options={ [
					{
						label: __(
							'Cover (crop to fill)',
							'presswow-socialimage'
						),
						value: 'cover',
					},
					{
						label: __(
							'Contain (fit inside)',
							'presswow-socialimage'
						),
						value: 'contain',
					},
					{
						label: __( 'Stretch', 'presswow-socialimage' ),
						value: 'stretch',
					},
				] }
				onChange={ ( fit ) => onChange( { fit } ) }
			/>
		</Flex>
	);
}

function TextProperties( { layer, fonts, onChange } ) {
	const fontOptions = ( fonts || [] ).map( ( f ) => ( {
		label: `${ f.family } (${ f.source })`,
		value: f.family,
	} ) );

	if ( ! fontOptions.length ) {
		fontOptions.push( {
			label: __( 'Inter (bundled)', 'presswow-socialimage' ),
			value: 'Inter',
		} );
	}

	return (
		<Flex direction="column" gap={ 4 } align="stretch">
			<SelectControl
				label={
					i18n.fontFamily ||
					__( 'Font Family', 'presswow-socialimage' )
				}
				value={ layer.fontFamily }
				options={ fontOptions }
				onChange={ ( fontFamily ) => onChange( { fontFamily } ) }
			/>

			<RangeControl
				label={
					i18n.fontSize || __( 'Font Size', 'presswow-socialimage' )
				}
				value={ layer.fontSize }
				onChange={ ( fontSize ) => onChange( { fontSize } ) }
				min={ 12 }
				max={ 120 }
				step={ 1 }
			/>

			<SelectControl
				label={
					i18n.fontWeight ||
					__( 'Font Weight', 'presswow-socialimage' )
				}
				value={ layer.fontWeight }
				options={ [
					{
						label: __( 'Light', 'presswow-socialimage' ),
						value: 'light',
					},
					{
						label: __( 'Normal', 'presswow-socialimage' ),
						value: 'normal',
					},
					{
						label: __( 'Bold', 'presswow-socialimage' ),
						value: 'bold',
					},
					{
						label: __( 'Black', 'presswow-socialimage' ),
						value: 'black',
					},
				] }
				onChange={ ( fontWeight ) => onChange( { fontWeight } ) }
			/>

			<SelectControl
				label={
					i18n.fontStyle || __( 'Font Style', 'presswow-socialimage' )
				}
				value={ layer.fontStyle }
				options={ [
					{
						label: __( 'Normal', 'presswow-socialimage' ),
						value: 'normal',
					},
					{
						label: __( 'Italic', 'presswow-socialimage' ),
						value: 'italic',
					},
				] }
				onChange={ ( fontStyle ) => onChange( { fontStyle } ) }
			/>

			<SelectControl
				label={
					i18n.textDecoration ||
					__( 'Text Decoration', 'presswow-socialimage' )
				}
				value={ layer.textDecoration }
				options={ [
					{
						label: __( 'None', 'presswow-socialimage' ),
						value: 'none',
					},
					{
						label: __( 'Underline', 'presswow-socialimage' ),
						value: 'underline',
					},
				] }
				onChange={ ( textDecoration ) =>
					onChange( { textDecoration } )
				}
			/>

			<ColorControl
				label={ i18n.color || __( 'Color', 'presswow-socialimage' ) }
				value={ layer.color }
				onChange={ ( color ) => onChange( { color } ) }
			/>

			<div className="pwsocimg-editor__panel-align">
				<span>
					{ i18n.textAlign ||
						__( 'Text Align', 'presswow-socialimage' ) }
				</span>
				<Flex
					gap={ 1 }
					justify="flex-start"
					className="pwsocimg-editor__align-group"
				>
					{ [
						{
							value: 'left',
							label: __( 'Left', 'presswow-socialimage' ),
						},
						{
							value: 'center',
							label: __( 'Center', 'presswow-socialimage' ),
						},
						{
							value: 'right',
							label: __( 'Right', 'presswow-socialimage' ),
						},
					].map( ( option ) => (
						<Button
							key={ option.value }
							variant={
								layer.textAlign === option.value
									? 'primary'
									: 'secondary'
							}
							onClick={ () =>
								onChange( { textAlign: option.value } )
							}
							size="small"
						>
							{ option.label }
						</Button>
					) ) }
				</Flex>
			</div>

			<div className="pwsocimg-editor__panel-align">
				<span>
					{ i18n.verticalAlign ||
						__( 'Vertical Align', 'presswow-socialimage' ) }
				</span>
				<Flex
					gap={ 1 }
					justify="flex-start"
					className="pwsocimg-editor__align-group"
				>
					{ [
						{
							value: 'top',
							label: __( 'Top', 'presswow-socialimage' ),
						},
						{
							value: 'middle',
							label: __( 'Middle', 'presswow-socialimage' ),
						},
						{
							value: 'bottom',
							label: __( 'Bottom', 'presswow-socialimage' ),
						},
					].map( ( option ) => (
						<Button
							key={ option.value }
							variant={
								layer.verticalAlign === option.value
									? 'primary'
									: 'secondary'
							}
							onClick={ () =>
								onChange( { verticalAlign: option.value } )
							}
							size="small"
						>
							{ option.label }
						</Button>
					) ) }
				</Flex>
			</div>

			<RangeControl
				label={
					i18n.lineHeight ||
					__( 'Line Height', 'presswow-socialimage' )
				}
				value={ layer.lineHeight }
				onChange={ ( lineHeight ) => onChange( { lineHeight } ) }
				min={ 0.8 }
				max={ 3 }
				step={ 0.1 }
			/>

			<ToggleControl
				label={
					i18n.textShadow ||
					__( 'Text Shadow', 'presswow-socialimage' )
				}
				checked={ !! layer.textShadow }
				onChange={ ( textShadow ) => onChange( { textShadow } ) }
			/>

			{ !! layer.textShadow && (
				<ColorControl
					label={
						i18n.textShadowColor ||
						__( 'Shadow Color', 'presswow-socialimage' )
					}
					value={ layer.textShadowColor || '#6a6d71' }
					onChange={ ( textShadowColor ) =>
						onChange( { textShadowColor } )
					}
				/>
			) }
		</Flex>
	);
}

function ShapeProperties( { layer, onChange } ) {
	return (
		<Flex direction="column" gap={ 4 } align="stretch">
			<SelectControl
				label={
					i18n.addShape || __( 'Shape Type', 'presswow-socialimage' )
				}
				value={ layer.shapeType || 'rectangle' }
				options={ [
					{
						label:
							i18n.rectangle ||
							__( 'Rectangle', 'presswow-socialimage' ),
						value: 'rectangle',
					},
					{
						label:
							i18n.circle ||
							__( 'Circle', 'presswow-socialimage' ),
						value: 'circle',
					},
					{
						label:
							i18n.line || __( 'Line', 'presswow-socialimage' ),
						value: 'line',
					},
				] }
				onChange={ ( shapeType ) => onChange( { shapeType } ) }
			/>

			<ColorControl
				label={
					i18n.fillColor || __( 'Fill Color', 'presswow-socialimage' )
				}
				value={ layer.fillColor || '#000000' }
				onChange={ ( fillColor ) => onChange( { fillColor } ) }
			/>

			<ColorControl
				label={
					i18n.strokeColor ||
					__( 'Stroke Color', 'presswow-socialimage' )
				}
				value={ layer.strokeColor || '#ffffff' }
				onChange={ ( strokeColor ) => onChange( { strokeColor } ) }
			/>

			<RangeControl
				label={
					i18n.strokeWidth ||
					__( 'Stroke Width', 'presswow-socialimage' )
				}
				value={ layer.strokeWidth || 0 }
				onChange={ ( strokeWidth ) => onChange( { strokeWidth } ) }
				min={ 0 }
				max={ 20 }
				step={ 1 }
			/>

			<RangeControl
				label={
					i18n.opacity || __( 'Opacity', 'presswow-socialimage' )
				}
				value={ layer.opacity ?? 1 }
				onChange={ ( opacity ) => onChange( { opacity } ) }
				min={ 0 }
				max={ 1 }
				step={ 0.05 }
			/>
		</Flex>
	);
}
