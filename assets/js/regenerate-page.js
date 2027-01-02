( () => {
	const checkboxes = [
		...document.querySelectorAll(
			'#pwsocimg-regen-post-types input[type="checkbox"]'
		),
	];
	const startBtn = document.getElementById( 'pwsocimg-regen-start' );

	if ( ! startBtn || ! checkboxes.length ) {
		return;
	}

	const config = window.pwsocimgRegenerate || {};
	const i18n = config.i18n || {};
	const byId = ( id ) => document.getElementById( id );
	const progressBox = byId( 'pwsocimg-regen-progress' );
	const bar = byId( 'pwsocimg-regen-bar' );
	const statusEl = byId( 'pwsocimg-regen-status' );
	const logBox = byId( 'pwsocimg-regen-log' );
	const logBody = byId( 'pwsocimg-regen-log-body' );
	const doneBox = byId( 'pwsocimg-regen-done' );

	const statusLabels = {
		generated: i18n.generated || 'Generated',
		skipped: i18n.skipped || 'Skipped',
		error: i18n.error || 'Error',
	};

	const el = ( tag, props, ...children ) => {
		const node = Object.assign( document.createElement( tag ), props );
		node.append( ...children.filter( Boolean ) );
		return node;
	};

	const syncDisabled = () => {
		startBtn.disabled = ! checkboxes.some( ( c ) => c.checked );
	};
	checkboxes.forEach( ( cb ) =>
		cb.addEventListener( 'change', syncDisabled )
	);

	const appendResults = ( results ) => {
		const frag = document.createDocumentFragment();
		for ( const entry of results ) {
			const links =
				entry.edit_url || entry.view_url
					? el(
							'span',
							{ className: 'pwsocimg-regen-links' },
							' (',
							entry.edit_url &&
								el(
									'a',
									{ href: entry.edit_url },
									i18n.edit || 'Edit'
								),
							entry.edit_url && entry.view_url && ' | ',
							entry.view_url &&
								el(
									'a',
									{
										href: entry.view_url,
										target: '_blank',
										rel: 'noopener noreferrer',
									},
									i18n.view || 'View'
								),
							')'
						)
					: null;

			const modifier = statusLabels[ entry.status ]
				? ` pwsocimg-regen-status--${ entry.status }`
				: '';

			frag.append(
				el(
					'tr',
					{},
					el( 'td', {}, el( 'strong', {}, entry.title ), links ),
					el(
						'td',
						{},
						el(
							'span',
							{ className: `pwsocimg-regen-status${ modifier }` },
							statusLabels[ entry.status ] || entry.status
						)
					),
					el( 'td', {}, entry.reason || '\u2014' )
				)
			);
		}
		logBody.append( frag );
	};

	startBtn.addEventListener( 'click', async () => {
		const selected = checkboxes
			.filter( ( c ) => c.checked )
			.map( ( c ) => c.value );
		if ( ! selected.length ) {
			return;
		}

		const setBusy = ( busy ) => {
			startBtn.disabled = busy;
			checkboxes.forEach( ( c ) => {
				c.disabled = busy;
			} );
		};

		setBusy( true );
		progressBox.classList.add( 'is-visible' );
		logBox.classList.add( 'is-visible' );
		doneBox.classList.remove( 'is-visible' );
		logBody.textContent = '';
		bar.style.width = '0%';
		statusEl.textContent = '';

		try {
			let offset = 0;
			let done = false;

			while ( ! done ) {
				const res = await window.fetch( config.restUrl, {
					method: 'POST',
					headers: {
						'Content-Type': 'application/json',
						'X-WP-Nonce': config.nonce || '',
					},
					body: JSON.stringify( { post_types: selected, offset } ),
				} );
				const data = await res.json().catch( () => ( {} ) );

				if ( ! res.ok ) {
					throw new Error(
						data.message ||
							`${ i18n.requestFailed || 'Request failed' } (${
								res.status
							})`
					);
				}

				if (
					data.processed === undefined ||
					data.total === undefined
				) {
					throw new Error(
						i18n.unexpectedResponse ||
							'Unexpected response from server.'
					);
				}

				if ( data.results?.length ) {
					appendResults( data.results );
				}

				const pct =
					data.total > 0
						? Math.round( ( data.processed / data.total ) * 100 )
						: 100;
				bar.style.width = `${ pct }%`;
				statusEl.textContent = `${ data.processed } / ${ data.total } ${
					i18n.postsProcessed || 'posts processed'
				}`;

				offset = data.processed;
				done = Boolean( data.done );
			}
			doneBox.classList.add( 'is-visible' );
		} catch ( err ) {
			statusEl.textContent = `${ i18n.errorPrefix || 'Error:' } ${
				err.message
			}`;
		} finally {
			setBusy( false );
		}
	} );
} )();
