/**
 * ColorControl component — swatch dropdown + hex input.
 *
 * @package
 */

import { ColorPicker, Dropdown } from '@wordpress/components';
import { __, sprintf } from '@wordpress/i18n';

export default function ColorControl( { label, value, onChange } ) {
	const pickerLabel = label
		? sprintf(
				/* translators: %s: color field label */
				__( '%s color picker', 'presswow-socialimage' ),
				label
			)
		: __( 'Pick color', 'presswow-socialimage' );
	const inputLabel = label
		? sprintf(
				/* translators: %s: color field label */
				__( '%s hex color', 'presswow-socialimage' ),
				label
			)
		: __( 'Hex color', 'presswow-socialimage' );

	return (
		<div className="pwsocimg-editor__color-control">
			{ label && (
				<span className="pwsocimg-editor__color-control-label">
					{ label }
				</span>
			) }
			<div className="pwsocimg-editor__color-control-row">
				<Dropdown
					popoverProps={ { placement: 'bottom-start' } }
					renderToggle={ ( { isOpen, onToggle } ) => (
						<button
							type="button"
							className="pwsocimg-editor__color-swatch"
							style={ { backgroundColor: value } }
							onClick={ onToggle }
							aria-expanded={ isOpen }
							aria-label={ pickerLabel }
						/>
					) }
					renderContent={ () => (
						<ColorPicker
							color={ value }
							onChange={ onChange }
							enableAlpha={ false }
						/>
					) }
				/>
				<input
					type="text"
					className="pwsocimg-editor__color-input"
					aria-label={ inputLabel }
					value={ value }
					onChange={ ( e ) => onChange( e.target.value ) }
				/>
			</div>
		</div>
	);
}
