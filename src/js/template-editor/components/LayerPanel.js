/**
 * LayerPanel component — layer list with drag-and-drop reorder.
 *
 * @package
 */

import { useState, useRef } from '@wordpress/element';
import { Modal, Button } from '@wordpress/components';
import { __ } from '@wordpress/i18n';
import { iconEye, iconEyeOff, iconGrip, iconX } from '../../shared/icons';

const TYPE_BADGES = { text: 'T', image: 'I', shape: 'S', featured_image: 'F' };

export default function LayerPanel( {
	layers,
	selectedLayer,
	onSelect,
	onMoveLayer,
	onToggleVisibility,
	onDelete,
} ) {
	const [ dragOver, setDragOver ] = useState( null );
	const [ deleteTarget, setDeleteTarget ] = useState( null );
	const dragItem = useRef( null );

	const reversed = [ ...layers ].reverse();

	const handleDrop = ( e, reversedIndex ) => {
		e.preventDefault();
		setDragOver( null );
		const fromReversed = dragItem.current;
		if ( null === fromReversed || fromReversed === reversedIndex ) {
			return;
		}
		const lastIdx = layers.length - 1;
		onMoveLayer( lastIdx - fromReversed, lastIdx - reversedIndex );
	};

	const deleteLabel = __( 'Delete Layer', 'presswow-socialimage' );

	return (
		<div className="pwsocimg-editor__layer-panel">
			<h3>{ __( 'Layers', 'presswow-socialimage' ) }</h3>
			<div className="pwsocimg-editor__layer-list">
				{ reversed.map( ( layer, reversedIndex ) => {
					const isActive = selectedLayer === layer.id;
					const visLabel = layer.visible
						? __( 'Hide', 'presswow-socialimage' )
						: __( 'Show', 'presswow-socialimage' );

					return (
						<div
							key={ layer.id }
							className={ [
								'pwsocimg-editor__layer-item',
								isActive &&
									'pwsocimg-editor__layer-item--active',
								dragOver === reversedIndex &&
									'pwsocimg-editor__layer-item--drop-target',
							]
								.filter( Boolean )
								.join( ' ' ) }
							draggable
							role="button"
							tabIndex={ 0 }
							onDragStart={ ( e ) => {
								dragItem.current = reversedIndex;
								e.dataTransfer.effectAllowed = 'move';
								e.currentTarget.style.opacity = '0.4';
							} }
							onDragEnd={ ( e ) => {
								e.currentTarget.style.opacity = '';
								dragItem.current = null;
								setDragOver( null );
							} }
							onDragOver={ ( e ) => {
								e.preventDefault();
								e.dataTransfer.dropEffect = 'move';
								if ( dragOver !== reversedIndex ) {
									setDragOver( reversedIndex );
								}
							} }
							onDrop={ ( e ) => handleDrop( e, reversedIndex ) }
							onClick={ () => onSelect( layer.id ) }
							onKeyDown={ ( e ) => {
								if (
									e.target === e.currentTarget &&
									( 'Enter' === e.key || ' ' === e.key )
								) {
									e.preventDefault();
									onSelect( layer.id );
								}
							} }
						>
							<span className="pwsocimg-editor__layer-drag-handle">
								{ iconGrip }
							</span>

							<button
								type="button"
								className="pwsocimg-editor__layer-visibility"
								onClick={ ( e ) => {
									e.stopPropagation();
									onToggleVisibility( layer.id );
								} }
								title={ visLabel }
								aria-label={ visLabel }
							>
								{ layer.visible ? iconEye : iconEyeOff }
							</button>

							<span className="pwsocimg-editor__layer-type">
								{ TYPE_BADGES[ layer.type ] || '?' }
							</span>

							<span className="pwsocimg-editor__layer-name">
								{ layer.name || layer.type }
							</span>

							<button
								type="button"
								className="pwsocimg-editor__layer-delete"
								onClick={ ( e ) => {
									e.stopPropagation();
									setDeleteTarget( layer.id );
								} }
								title={ deleteLabel }
								aria-label={ deleteLabel }
							>
								{ iconX }
							</button>
						</div>
					);
				} ) }
			</div>

			{ deleteTarget && (
				<Modal
					title={ deleteLabel }
					onRequestClose={ () => setDeleteTarget( null ) }
					size="small"
				>
					<p>
						{ __(
							'Are you sure you want to delete this layer?',
							'presswow-socialimage'
						) }
					</p>
					<div className="pwsocimg-editor__modal-actions">
						<Button
							variant="tertiary"
							onClick={ () => setDeleteTarget( null ) }
						>
							{ __( 'Cancel', 'presswow-socialimage' ) }
						</Button>
						<Button
							variant="primary"
							isDestructive
							onClick={ () => {
								onDelete( deleteTarget );
								setDeleteTarget( null );
							} }
						>
							{ __( 'Delete', 'presswow-socialimage' ) }
						</Button>
					</div>
				</Modal>
			) }
		</div>
	);
}
