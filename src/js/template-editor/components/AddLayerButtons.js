/**
 * AddLayerButtons component — dropdown + add button to insert layers.
 *
 * @package
 */

import { useState } from '@wordpress/element';
import { Button } from '@wordpress/components';
import { __ } from '@wordpress/i18n';
import { iconPlus } from '../../shared/icons';

const LAYER_GROUPS = [
	[
		__( 'Featured Image', 'presswow-socialimage' ),
		[
			[
				'featured_image',
				__( 'Featured Image', 'presswow-socialimage' ),
			],
		],
	],
	[
		__( 'Text', 'presswow-socialimage' ),
		[
			[ 'text:title', __( 'Title', 'presswow-socialimage' ) ],
			[ 'text:date', __( 'Date', 'presswow-socialimage' ) ],
			[ 'text:author', __( 'Author', 'presswow-socialimage' ) ],
			[ 'text:categories', __( 'Categories', 'presswow-socialimage' ) ],
			[ 'text:tags', __( 'Tags', 'presswow-socialimage' ) ],
			[
				'text:image_headline',
				__( 'Image Headline', 'presswow-socialimage' ),
			],
		],
	],
	[
		__( 'Shape', 'presswow-socialimage' ),
		[
			[ 'shape:rectangle', __( 'Rectangle', 'presswow-socialimage' ) ],
			[ 'shape:circle', __( 'Circle', 'presswow-socialimage' ) ],
			[ 'shape:line', __( 'Line', 'presswow-socialimage' ) ],
		],
	],
	[
		__( 'Image', 'presswow-socialimage' ),
		[ [ 'image', __( 'Add Image', 'presswow-socialimage' ) ] ],
	],
];

export default function AddLayerButtons( { onAdd } ) {
	const [ selected, setSelected ] = useState( 'featured_image' );
	const addLabel = __( 'Add Layer', 'presswow-socialimage' );

	return (
		<div className="pwsocimg-editor__add-layer">
			<h3>{ addLabel }</h3>
			<div className="pwsocimg-editor__add-layer-row">
				<select
					className="pwsocimg-editor__add-layer-select"
					aria-label={ addLabel }
					value={ selected }
					onChange={ ( e ) => setSelected( e.target.value ) }
				>
					{ LAYER_GROUPS.map( ( [ groupLabel, items ] ) => (
						<optgroup key={ groupLabel } label={ groupLabel }>
							{ items.map( ( [ value, label ] ) => (
								<option key={ value } value={ value }>
									{ label }
								</option>
							) ) }
						</optgroup>
					) ) }
				</select>
				<Button
					className="pwsocimg-editor__add-layer-btn"
					variant="secondary"
					icon={ iconPlus }
					onClick={ () => onAdd( selected ) }
					label={ addLabel }
				/>
			</div>
		</div>
	);
}
