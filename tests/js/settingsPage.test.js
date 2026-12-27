/**
 * Settings page post-type row behavior tests.
 *
 * @package
 */

function renderSettingsFixture() {
	document.body.innerHTML = `
		<div class="pwsocimg-settings">
			<table>
				<tbody>
					<tr class="pwsocimg-post-type-row">
						<td>Posts</td>
						<td>
							<input type="checkbox" value="post" data-pwsocimg-active-toggle checked />
						</td>
						<td>
							<input type="checkbox" value="post" data-pwsocimg-auto-generate checked />
						</td>
						<td>
							<select><option value="0">No default template</option></select>
						</td>
					</tr>
					<tr class="pwsocimg-post-type-row is-inactive">
						<td>Pages</td>
						<td>
							<input type="checkbox" value="page" data-pwsocimg-active-toggle />
						</td>
						<td>
							<input type="checkbox" value="page" data-pwsocimg-auto-generate disabled />
						</td>
						<td>
							<select><option value="0">No default template</option></select>
						</td>
					</tr>
				</tbody>
			</table>
		</div>
	`;

	document.dispatchEvent( new window.Event( 'DOMContentLoaded' ) );
}

describe( 'settings-page post type controls', () => {
	beforeAll( () => {
		require( '../../assets/js/settings-page' );
	} );

	afterEach( () => {
		document.body.innerHTML = '';
	} );

	it( 'disables and unchecks Generate Automatically when Active is unchecked', () => {
		renderSettingsFixture();

		const row = document.querySelectorAll( '.pwsocimg-post-type-row' )[ 0 ];
		const active = row.querySelector( '[data-pwsocimg-active-toggle]' );
		const autoGenerate = row.querySelector(
			'[data-pwsocimg-auto-generate]'
		);

		active.checked = false;
		active.dispatchEvent( new window.Event( 'change', { bubbles: true } ) );

		expect( row.classList.contains( 'is-inactive' ) ).toBe( true );
		expect( autoGenerate.disabled ).toBe( true );
		expect( autoGenerate.checked ).toBe( false );
	} );

	it( 're-enables Generate Automatically without checking it when Active is checked', () => {
		renderSettingsFixture();

		const row = document.querySelectorAll( '.pwsocimg-post-type-row' )[ 1 ];
		const active = row.querySelector( '[data-pwsocimg-active-toggle]' );
		const autoGenerate = row.querySelector(
			'[data-pwsocimg-auto-generate]'
		);

		active.checked = true;
		active.dispatchEvent( new window.Event( 'change', { bubbles: true } ) );

		expect( row.classList.contains( 'is-inactive' ) ).toBe( false );
		expect( autoGenerate.disabled ).toBe( false );
		expect( autoGenerate.checked ).toBe( false );
	} );
} );
