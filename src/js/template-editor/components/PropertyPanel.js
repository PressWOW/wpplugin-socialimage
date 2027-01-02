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
import { fitToCanvas } from '../utils';

const toOptions = ( entries ) =>
	entries.map( ( [ value, label ] ) => ( { value, label } ) );

const GEOMETRY_FIELDS = [
	[ 'x', __( 'X', 'presswow-socialimage' ), 0 ],
	[ 'y', __( 'Y', 'presswow-socialimage' ), 0 ],
	[ 'width', __( 'W', 'presswow-socialimage' ), 50 ],
	[ 'height', __( 'H', 'presswow-socialimage' ), 20 ],
];

const OPTIONS = {
	fit: toOptions( [
		[ 'cover', __( 'Cover (crop to fill)', 'presswow-socialimage' ) ],
		[ 'contain', __( 'Contain (fit inside)', 'presswow-socialimage' ) ],
		[ 'stretch', __( 'Stretch', 'presswow-socialimage' ) ],
	] ),
	weight: toOptions( [
		[ 'light', __( 'Light', 'presswow-socialimage' ) ],
		[ 'normal', __( 'Normal', 'presswow-socialimage' ) ],
		[ 'bold', __( 'Bold', 'presswow-socialimage' ) ],
		[ 'black', __( 'Black', 'presswow-socialimage' ) ],
	] ),
	style: toOptions( [
		[ 'normal', __( 'Normal', 'presswow-socialimage' ) ],
		[ 'italic', __( 'Italic', 'presswow-socialimage' ) ],
	] ),
	decoration: toOptions( [
		[ 'none', __( 'None', 'presswow-socialimage' ) ],
		[ 'underline', __( 'Underline', 'presswow-socialimage' ) ],
	] ),
	alignX: toOptions( [
		[ 'left', __( 'Left', 'presswow-socialimage' ) ],
		[ 'center', __( 'Center', 'presswow-socialimage' ) ],
		[ 'right', __( 'Right', 'presswow-socialimage' ) ],
	] ),
	alignY: toOptions( [
		[ 'top', __( 'Top', 'presswow-socialimage' ) ],
		[ 'middle', __( 'Middle', 'presswow-socialimage' ) ],
		[ 'bottom', __( 'Bottom', 'presswow-socialimage' ) ],
	] ),
	shape: toOptions( [
		[ 'rectangle', __( 'Rectangle', 'presswow-socialimage' ) ],
		[ 'circle', __( 'Circle', 'presswow-socialimage' ) ],
		[ 'line', __( 'Line', 'presswow-socialimage' ) ],
	] ),
};

function ButtonChoices( { label, value, options, onChange } ) {
	return (
		<div className="pwsocimg-editor__panel-align">
			<span>{ label }</span>
			<Flex gap={ 1 } justify="flex-start">
				{ options.map( ( opt ) => (
					<Button
						key={ opt.value }
						variant={
							value === opt.value ? 'primary' : 'secondary'
						}
						onClick={ () => onChange( opt.value ) }
						size="small"
					>
						{ opt.label }
					</Button>
				) ) }
			</Flex>
		</div>
	);
}

export default function PropertyPanel( {
	layer,
	fonts,
	onChange,
	onChangeImage,
} ) {
	const bind = ( key, fallback ) => ( {
		value: layer[ key ] ?? fallback,
		onChange: ( val ) => onChange( { [ key ]: val } ),
	} );

	const imageSizes = window.pwsocimgSettings?.imageSizes || [];
	const fontOptions = fonts?.length
		? fonts.map( ( f ) => ( {
				value: f.family,
				label: `${ f.family } (${ f.source })`,
			} ) )
		: [
				{
					value: 'Inter',
					label: __( 'Inter (bundled)', 'presswow-socialimage' ),
				},
			];

	const handleSizeChange = ( slug ) => {
		const size = imageSizes.find( ( s ) => s.slug === slug );
		onChange(
			size
				? {
						imageSize: slug,
						...fitToCanvas(
							layer.width,
							layer.width / ( size.width / size.height )
						),
					}
				: { imageSize: '' }
		);
	};

	return (
		<div className="pwsocimg-editor__panel">
			<Flex direction="column" gap={ 4 } align="stretch">
				<h3>{ layer.name || layer.type }</h3>

				<div className="pwsocimg-editor__panel-position">
					{ GEOMETRY_FIELDS.map( ( [ key, label, fallback ] ) => (
						<TextControl
							key={ key }
							label={ label }
							type="number"
							value={ String( layer[ key ] ?? fallback ) }
							onChange={ ( v ) => {
								const parsed = parseInt( v, 10 );
								onChange( {
									[ key ]: Number.isNaN( parsed )
										? fallback
										: parsed,
								} );
							} }
						/>
					) ) }
				</div>

				{ 'image' === layer.type && (
					<Button variant="secondary" onClick={ onChangeImage }>
						{ __( 'Change Image', 'presswow-socialimage' ) }
					</Button>
				) }

				{ 'featured_image' === layer.type && (
					<>
						<SelectControl
							label={ __( 'Image Size', 'presswow-socialimage' ) }
							value={ layer.imageSize || '' }
							options={ [
								{
									value: '',
									label: __(
										'Custom',
										'presswow-socialimage'
									),
								},
								...imageSizes.map( ( s ) => ( {
									value: s.slug,
									label: s.label,
								} ) ),
							] }
							onChange={ handleSizeChange }
						/>
						<SelectControl
							label={ __( 'Image Fit', 'presswow-socialimage' ) }
							options={ OPTIONS.fit }
							{ ...bind( 'fit', 'cover' ) }
						/>
					</>
				) }

				{ 'text' === layer.type && (
					<>
						<SelectControl
							label={ __(
								'Font Family',
								'presswow-socialimage'
							) }
							options={ fontOptions }
							{ ...bind( 'fontFamily', 'Inter' ) }
						/>
						<RangeControl
							label={ __( 'Font Size', 'presswow-socialimage' ) }
							min={ 12 }
							max={ 120 }
							step={ 1 }
							{ ...bind( 'fontSize', 32 ) }
						/>
						<SelectControl
							label={ __(
								'Font Weight',
								'presswow-socialimage'
							) }
							options={ OPTIONS.weight }
							{ ...bind( 'fontWeight', 'normal' ) }
						/>
						<SelectControl
							label={ __( 'Font Style', 'presswow-socialimage' ) }
							options={ OPTIONS.style }
							{ ...bind( 'fontStyle', 'normal' ) }
						/>
						<SelectControl
							label={ __(
								'Text Decoration',
								'presswow-socialimage'
							) }
							options={ OPTIONS.decoration }
							{ ...bind( 'textDecoration', 'none' ) }
						/>
						<ColorControl
							label={ __( 'Color', 'presswow-socialimage' ) }
							{ ...bind( 'color', '#ffffff' ) }
						/>
						<ButtonChoices
							label={ __( 'Text Align', 'presswow-socialimage' ) }
							options={ OPTIONS.alignX }
							{ ...bind( 'textAlign', 'left' ) }
						/>
						<ButtonChoices
							label={ __(
								'Vertical Align',
								'presswow-socialimage'
							) }
							options={ OPTIONS.alignY }
							{ ...bind( 'verticalAlign', 'top' ) }
						/>
						<RangeControl
							label={ __(
								'Line Height',
								'presswow-socialimage'
							) }
							min={ 0.8 }
							max={ 3 }
							step={ 0.1 }
							{ ...bind( 'lineHeight', 1.3 ) }
						/>
						<ToggleControl
							label={ __(
								'Text Shadow',
								'presswow-socialimage'
							) }
							checked={ !! layer.textShadow }
							onChange={ ( textShadow ) =>
								onChange( { textShadow } )
							}
						/>
						{ !! layer.textShadow && (
							<ColorControl
								label={ __(
									'Shadow Color',
									'presswow-socialimage'
								) }
								{ ...bind( 'textShadowColor', '#6a6d71' ) }
							/>
						) }
					</>
				) }

				{ 'shape' === layer.type && (
					<>
						<SelectControl
							label={ __( 'Shape Type', 'presswow-socialimage' ) }
							options={ OPTIONS.shape }
							{ ...bind( 'shapeType', 'rectangle' ) }
						/>
						<ColorControl
							label={ __( 'Fill Color', 'presswow-socialimage' ) }
							{ ...bind( 'fillColor', '#000000' ) }
						/>
						<ColorControl
							label={ __(
								'Stroke Color',
								'presswow-socialimage'
							) }
							{ ...bind( 'strokeColor', '#ffffff' ) }
						/>
						<RangeControl
							label={ __(
								'Stroke Width',
								'presswow-socialimage'
							) }
							min={ 0 }
							max={ 20 }
							step={ 1 }
							{ ...bind( 'strokeWidth', 0 ) }
						/>
						<RangeControl
							label={ __( 'Opacity', 'presswow-socialimage' ) }
							min={ 0 }
							max={ 1 }
							step={ 0.05 }
							{ ...bind( 'opacity', 1 ) }
						/>
					</>
				) }
			</Flex>
		</div>
	);
}
