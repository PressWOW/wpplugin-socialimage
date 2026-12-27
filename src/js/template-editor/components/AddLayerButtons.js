/**
 * AddLayerButtons component — dropdown + add button to insert layers.
 *
 * @package
 */

import { useState } from '@wordpress/element';
import { Button } from '@wordpress/components';

const { pwsocimgSettings } = window;
const i18n = pwsocimgSettings?.i18n || {};

const OPTIONS = [
	{
		group: i18n.featuredImage || 'Featured Image',
		items: [
			{
				value: 'featured_image',
				label: i18n.featuredImage || 'Featured Image',
			},
		],
	},
	{
		group: i18n.text || 'Text',
		items: [
			{ value: 'text:title', label: i18n.title || 'Title' },
			{ value: 'text:date', label: i18n.date || 'Date' },
			{ value: 'text:author', label: i18n.author || 'Author' },
			{
				value: 'text:categories',
				label: i18n.categories || 'Categories',
			},
			{ value: 'text:tags', label: i18n.tags || 'Tags' },
			{
				value: 'text:image_headline',
				label: i18n.imageHeadline || 'Image Headline',
			},
		],
	},
	{
		group: i18n.shape || 'Shape',
		items: [
			{ value: 'shape:rectangle', label: i18n.rectangle || 'Rectangle' },
			{ value: 'shape:circle', label: i18n.circle || 'Circle' },
			{ value: 'shape:line', label: i18n.line || 'Line' },
		],
	},
	{
		group: i18n.image || 'Image',
		items: [ { value: 'image', label: i18n.addImage || 'Image' } ],
	},
];

export default function AddLayerButtons( {
	onAddText,
	onAddShape,
	onAddImage,
	onAddFeaturedImage,
} ) {
	const [ selected, setSelected ] = useState( 'featured_image' );

	const handleAdd = () => {
		if ( 'featured_image' === selected ) {
			onAddFeaturedImage();
			return;
		}

		if ( 'image' === selected ) {
			onAddImage();
			return;
		}

		const [ category, type ] = selected.split( ':' );

		if ( 'text' === category ) {
			onAddText( type );
		} else if ( 'shape' === category ) {
			onAddShape( type );
		}
	};

	return (
		<div className="pwsocimg-editor__add-layer">
			<h3>{ i18n.addLayer || 'Add Layer' }</h3>
			<div className="pwsocimg-editor__add-layer-row">
				<select
					className="pwsocimg-editor__add-layer-select"
					aria-label={ i18n.addLayer || 'Add Layer' }
					value={ selected }
					onChange={ ( e ) => setSelected( e.target.value ) }
				>
					{ OPTIONS.map( ( group ) => (
						<optgroup key={ group.group } label={ group.group }>
							{ group.items.map( ( item ) => (
								<option key={ item.value } value={ item.value }>
									{ item.label }
								</option>
							) ) }
						</optgroup>
					) ) }
				</select>
				<Button
					className="pwsocimg-editor__add-layer-btn"
					variant="secondary"
					icon="plus-alt2"
					onClick={ handleAdd }
					label={ i18n.addLayer || 'Add Layer' }
				/>
			</div>
		</div>
	);
}
