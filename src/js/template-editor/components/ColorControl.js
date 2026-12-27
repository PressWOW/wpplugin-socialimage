/**
 * ColorControl component — label + clickable swatch with color picker dropdown + hex input.
 *
 * @package
 */

import { ColorPicker, Dropdown } from '@wordpress/components';

export default function ColorControl( { label, value, onChange } ) {
	const pickerLabel = label ? `${ label } color picker` : 'Pick color';
	const inputLabel = label ? `${ label } hex color` : 'Hex color';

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
