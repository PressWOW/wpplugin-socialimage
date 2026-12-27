/**
 * LayerPanel component — Photoshop-like layer list with drag-and-drop reorder.
 *
 * @package
 */

import { useState, useRef } from '@wordpress/element';
import { Modal, Button } from '@wordpress/components';

const { pwsocimgSettings } = window;
const i18n = pwsocimgSettings?.i18n || {};

const TYPE_ICONS = {
	text: 'T',
	image: 'I',
	shape: 'S',
	featured_image: 'F',
};

const VisibilityIcon = ( { visible } ) => (
	<svg
		width="16"
		height="16"
		viewBox="0 0 24 24"
		fill="currentColor"
		aria-hidden="true"
	>
		{ visible ? (
			<path d="M12 5C7 5 2.73 8.11 1 12c1.73 3.89 6 7 11 7s9.27-3.11 11-7c-1.73-3.89-6-7-11-7zm0 11a4 4 0 1 1 0-8 4 4 0 0 1 0 8zm0-6a2 2 0 1 0 0 4 2 2 0 0 0 0-4z" />
		) : (
			<path d="M2.22 2.22a.75.75 0 0 0 0 1.06l2.4 2.4C2.73 7.21 1.38 9.43 1 12c1.73 3.89 6 7 11 7 1.84 0 3.57-.43 5.09-1.18l2.63 2.63a.75.75 0 1 0 1.06-1.06L3.28 2.22a.75.75 0 0 0-1.06 0zM12 17c-3.9 0-7.24-2.17-8.89-5 .63-1.08 1.54-2.1 2.7-2.97l1.97 1.97A4 4 0 0 0 13 15.22l1.68 1.68C13.84 16.96 12.93 17 12 17zm6.1-2.55l-1.45-1.45c.22-.31.35-.69.35-1.1a4 4 0 0 0-4-4c-.41 0-.79.13-1.1.35L9.9 6.25c.67-.16 1.37-.25 2.1-.25 3.9 0 7.24 2.17 8.89 5-.68 1.18-1.69 2.28-2.79 3.45z" />
		) }
	</svg>
);

const DeleteIcon = () => (
	<svg
		width="14"
		height="14"
		viewBox="0 0 24 24"
		fill="currentColor"
		aria-hidden="true"
	>
		<path d="M18.3 5.71a.996.996 0 0 0-1.41 0L12 10.59 7.11 5.7A.996.996 0 1 0 5.7 7.11L10.59 12 5.7 16.89a.996.996 0 1 0 1.41 1.41L12 13.41l4.89 4.89a.996.996 0 1 0 1.41-1.41L13.41 12l4.89-4.89c.38-.38.38-1.02 0-1.4z" />
	</svg>
);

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

	// Display in reverse order (top layer first, like Photoshop).
	const reversed = [ ...layers ].reverse();

	const handleDragStart = ( e, reversedIndex ) => {
		dragItem.current = reversedIndex;
		e.dataTransfer.effectAllowed = 'move';
		// Make the drag image semi-transparent.
		e.currentTarget.style.opacity = '0.4';
	};

	const handleDragEnd = ( e ) => {
		e.currentTarget.style.opacity = '';
		dragItem.current = null;
		setDragOver( null );
	};

	const handleDragOver = ( e, reversedIndex ) => {
		e.preventDefault();
		e.dataTransfer.dropEffect = 'move';
		if ( dragOver !== reversedIndex ) {
			setDragOver( reversedIndex );
		}
	};

	const handleDrop = ( e, reversedIndex ) => {
		e.preventDefault();
		setDragOver( null );

		const fromReversed = dragItem.current;
		if ( null === fromReversed || fromReversed === reversedIndex ) {
			return;
		}

		// Convert reversed indices back to actual layer-array indices.
		const lastIdx = layers.length - 1;
		const fromActual = lastIdx - fromReversed;
		const toActual = lastIdx - reversedIndex;

		onMoveLayer( fromActual, toActual );
	};

	const confirmDelete = () => {
		if ( deleteTarget ) {
			onDelete( deleteTarget );
			setDeleteTarget( null );
		}
	};

	const handleLayerKeyDown = ( e, layerId ) => {
		if (
			e.target === e.currentTarget &&
			( 'Enter' === e.key || ' ' === e.key )
		) {
			e.preventDefault();
			onSelect( layerId );
		}
	};

	return (
		<div className="pwsocimg-editor__layer-panel">
			<h3>{ i18n.layers || 'Layers' }</h3>
			<div className="pwsocimg-editor__layer-list">
				{ reversed.map( ( layer, reversedIndex ) => {
					const isActive = selectedLayer === layer.id;
					const isDragTarget = dragOver === reversedIndex;

					return (
						<div
							key={ layer.id }
							className={
								'pwsocimg-editor__layer-item' +
								( isActive
									? ' pwsocimg-editor__layer-item--active'
									: '' ) +
								( isDragTarget
									? ' pwsocimg-editor__layer-item--drop-target'
									: '' )
							}
							draggable
							role="button"
							tabIndex={ 0 }
							onDragStart={ ( e ) =>
								handleDragStart( e, reversedIndex )
							}
							onDragEnd={ handleDragEnd }
							onDragOver={ ( e ) =>
								handleDragOver( e, reversedIndex )
							}
							onDrop={ ( e ) => handleDrop( e, reversedIndex ) }
							onClick={ () => onSelect( layer.id ) }
							onKeyDown={ ( e ) =>
								handleLayerKeyDown( e, layer.id )
							}
						>
							<span className="pwsocimg-editor__layer-drag-handle">
								⠿
							</span>

							<button
								type="button"
								className="pwsocimg-editor__layer-visibility"
								onClick={ ( e ) => {
									e.stopPropagation();
									onToggleVisibility( layer.id );
								} }
								title={ layer.visible ? 'Hide' : 'Show' }
								aria-label={ layer.visible ? 'Hide' : 'Show' }
							>
								<VisibilityIcon visible={ layer.visible } />
							</button>

							<span className="pwsocimg-editor__layer-type">
								{ TYPE_ICONS[ layer.type ] || '?' }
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
								title={ i18n.deleteLayer || 'Delete' }
								aria-label={ i18n.deleteLayer || 'Delete' }
							>
								<DeleteIcon />
							</button>
						</div>
					);
				} ) }
			</div>

			{ deleteTarget && (
				<Modal
					title={ i18n.deleteLayer || 'Delete Layer' }
					onRequestClose={ () => setDeleteTarget( null ) }
					size="small"
				>
					<p>
						{ i18n.deleteLayerConfirm ||
							'Are you sure you want to delete this layer?' }
					</p>
					<div className="pwsocimg-editor__modal-actions">
						<Button
							variant="tertiary"
							onClick={ () => setDeleteTarget( null ) }
						>
							{ i18n.cancel || 'Cancel' }
						</Button>
						<Button
							variant="primary"
							isDestructive
							onClick={ confirmDelete }
						>
							{ i18n.delete || 'Delete' }
						</Button>
					</div>
				</Modal>
			) }
		</div>
	);
}
