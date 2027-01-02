/**
 * Batch regeneration page error and completion banner behavior tests.
 *
 * @package
 */

function mountRegenerateFixture() {
	document.body.innerHTML = `
		<fieldset id="pwsocimg-regen-post-types">
			<label class="pwsocimg-regen-label">
				<input type="checkbox" value="post" checked />
				Posts
			</label>
		</fieldset>
		<button type="button" id="pwsocimg-regen-start">Regenerate</button>
		<div id="pwsocimg-regen-progress">
			<div id="pwsocimg-regen-bar"></div>
			<p id="pwsocimg-regen-status"></p>
		</div>
		<div id="pwsocimg-regen-log">
			<table>
				<tbody id="pwsocimg-regen-log-body"></tbody>
			</table>
		</div>
		<div id="pwsocimg-regen-done">Regeneration complete!</div>
	`;

	window.pwsocimgRegenerate = {
		restUrl: '/wp-json/pwsocimg/v1/regenerate',
		nonce: 'test-nonce',
		i18n: {
			generated: 'Generated',
			skipped: 'Skipped',
			error: 'Error',
			errorPrefix: 'Error:',
			requestFailed: 'Request failed',
			postsProcessed: 'posts processed',
		},
	};

	jest.isolateModules( () => {
		require( '../../assets/js/regenerate-page' );
	} );
}

async function flushAsync() {
	await new Promise( ( resolve ) => setTimeout( resolve, 0 ) );
}

describe( 'regenerate-page batch error and completion handling', () => {
	const originalFetch = window.fetch;

	afterEach( () => {
		window.fetch = originalFetch;
		delete window.pwsocimgRegenerate;
		document.body.innerHTML = '';
	} );

	it( 'shows error status, re-enables controls, and hides done notice when REST returns an error', async () => {
		window.fetch = jest.fn().mockResolvedValue( {
			ok: false,
			status: 500,
			json: async () => ( { message: 'Regeneration failed.' } ),
		} );

		mountRegenerateFixture();

		const startBtn = document.getElementById( 'pwsocimg-regen-start' );
		const checkbox = document.querySelector(
			'#pwsocimg-regen-post-types input[type="checkbox"]'
		);
		const statusEl = document.getElementById( 'pwsocimg-regen-status' );
		const doneBox = document.getElementById( 'pwsocimg-regen-done' );

		startBtn.click();
		await flushAsync();

		expect( statusEl.textContent ).toBe( 'Error: Regeneration failed.' );
		expect( startBtn.disabled ).toBe( false );
		expect( checkbox.disabled ).toBe( false );
		expect( doneBox.classList.contains( 'is-visible' ) ).toBe( false );
	} );

	it( 'does not show done notice when fetch rejects with a network error', async () => {
		window.fetch = jest
			.fn()
			.mockRejectedValue( new Error( 'Network failure' ) );

		mountRegenerateFixture();

		const startBtn = document.getElementById( 'pwsocimg-regen-start' );
		const checkbox = document.querySelector(
			'#pwsocimg-regen-post-types input[type="checkbox"]'
		);
		const statusEl = document.getElementById( 'pwsocimg-regen-status' );
		const doneBox = document.getElementById( 'pwsocimg-regen-done' );

		startBtn.click();
		await flushAsync();

		expect( statusEl.textContent ).toBe( 'Error: Network failure' );
		expect( startBtn.disabled ).toBe( false );
		expect( checkbox.disabled ).toBe( false );
		expect( doneBox.classList.contains( 'is-visible' ) ).toBe( false );
	} );

	it( 'shows done notice when all batches complete successfully', async () => {
		window.fetch = jest.fn().mockResolvedValue( {
			ok: true,
			status: 200,
			json: async () => ( {
				processed: 1,
				total: 1,
				done: true,
				results: [
					{
						id: 42,
						title: 'Sample Post',
						status: 'generated',
						reason: '',
					},
				],
			} ),
		} );

		mountRegenerateFixture();

		const startBtn = document.getElementById( 'pwsocimg-regen-start' );
		const statusEl = document.getElementById( 'pwsocimg-regen-status' );
		const doneBox = document.getElementById( 'pwsocimg-regen-done' );

		startBtn.click();
		await flushAsync();

		expect( statusEl.textContent ).toBe( '1 / 1 posts processed' );
		expect( startBtn.disabled ).toBe( false );
		expect( doneBox.classList.contains( 'is-visible' ) ).toBe( true );
	} );
} );
