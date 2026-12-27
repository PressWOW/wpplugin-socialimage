( function () {
	const checkboxes = document.querySelectorAll(
		'#pwsocimg-regen-post-types input[type="checkbox"]'
	);
	const startBtn = document.getElementById( 'pwsocimg-regen-start' );

	if ( ! startBtn || ! checkboxes.length ) {
		return;
	}

	const config = window.pwsocimgRegenerate || {};
	const i18n = config.i18n || {};
	const progressBox = document.getElementById( 'pwsocimg-regen-progress' );
	const bar = document.getElementById( 'pwsocimg-regen-bar' );
	const statusEl = document.getElementById( 'pwsocimg-regen-status' );
	const logBox = document.getElementById( 'pwsocimg-regen-log' );
	const logBody = document.getElementById( 'pwsocimg-regen-log-body' );
	const doneBox = document.getElementById( 'pwsocimg-regen-done' );

	const statusLabels = {
		generated: i18n.generated || 'Generated',
		skipped: i18n.skipped || 'Skipped',
		error: i18n.error || 'Error',
	};

	const statusClasses = {
		generated: 'pwsocimg-regen-status--generated',
		skipped: 'pwsocimg-regen-status--skipped',
		error: 'pwsocimg-regen-status--error',
	};

	checkboxes.forEach( function ( cb ) {
		cb.addEventListener( 'change', function () {
			const any = Array.from( checkboxes ).some( function ( c ) {
				return c.checked;
			} );
			startBtn.disabled = ! any;
		} );
	} );

	function createLink( url, text, target ) {
		const a = document.createElement( 'a' );
		a.href = url;
		a.textContent = text;
		if ( target ) {
			a.target = target;
		}
		return a;
	}

	function appendResults( results ) {
		results.forEach( function ( entry ) {
			const tr = document.createElement( 'tr' );

			const tdPost = document.createElement( 'td' );
			const strong = document.createElement( 'strong' );
			strong.textContent = entry.title;
			tdPost.appendChild( strong );

			const hasLinks = entry.edit_url || entry.view_url;
			if ( hasLinks ) {
				const span = document.createElement( 'span' );
				span.className = 'pwsocimg-regen-links';
				span.appendChild( document.createTextNode( ' (' ) );
				if ( entry.edit_url ) {
					span.appendChild(
						createLink( entry.edit_url, i18n.edit || 'Edit' )
					);
				}
				if ( entry.edit_url && entry.view_url ) {
					span.appendChild( document.createTextNode( ' | ' ) );
				}
				if ( entry.view_url ) {
					span.appendChild(
						createLink(
							entry.view_url,
							i18n.view || 'View',
							'_blank'
						)
					);
				}
				span.appendChild( document.createTextNode( ')' ) );
				tdPost.appendChild( span );
			}

			const tdStatus = document.createElement( 'td' );
			const badge = document.createElement( 'span' );
			const statusModifier = statusClasses[ entry.status ] || '';
			badge.className = statusModifier
				? `pwsocimg-regen-status ${ statusModifier }`
				: 'pwsocimg-regen-status';
			badge.textContent = statusLabels[ entry.status ] || entry.status;
			tdStatus.appendChild( badge );

			const tdDetails = document.createElement( 'td' );
			tdDetails.textContent = entry.reason || '\u2014';

			tr.appendChild( tdPost );
			tr.appendChild( tdStatus );
			tr.appendChild( tdDetails );
			logBody.appendChild( tr );
		} );
	}

	startBtn.addEventListener( 'click', function () {
		const selected = Array.from( checkboxes )
			.filter( function ( c ) {
				return c.checked;
			} )
			.map( function ( c ) {
				return c.value;
			} );

		if ( ! selected.length ) {
			return;
		}

		startBtn.disabled = true;
		checkboxes.forEach( function ( c ) {
			c.disabled = true;
		} );
		progressBox.classList.add( 'is-visible' );
		logBox.classList.add( 'is-visible' );
		doneBox.classList.remove( 'is-visible' );
		logBody.textContent = '';
		bar.style.width = '0%';
		statusEl.textContent = '';

		function finish() {
			startBtn.disabled = false;
			checkboxes.forEach( function ( c ) {
				c.disabled = false;
			} );
			doneBox.classList.add( 'is-visible' );
		}

		function processBatch( offset ) {
			window
				.fetch( config.restUrl, {
					method: 'POST',
					headers: {
						'Content-Type': 'application/json',
						'X-WP-Nonce': config.nonce || '',
					},
					body: JSON.stringify( {
						post_types: selected,
						offset: offset || 0,
					} ),
				} )
				.then( function ( res ) {
					if ( ! res.ok ) {
						return res.json().then( function ( err ) {
							throw new Error(
								err.message ||
									`${
										i18n.requestFailed || 'Request failed'
									} (${ res.status })`
							);
						} );
					}
					return res.json();
				} )
				.then( function ( data ) {
					if (
						typeof data.processed === 'undefined' ||
						typeof data.total === 'undefined'
					) {
						throw new Error(
							i18n.unexpectedResponse ||
								'Unexpected response from server.'
						);
					}

					if ( data.results && data.results.length ) {
						appendResults( data.results );
					}

					const pct =
						data.total > 0
							? Math.round(
									( data.processed / data.total ) * 100
								)
							: 100;
					bar.style.width = `${ pct }%`;
					statusEl.textContent = `${ data.processed } / ${
						data.total
					} ${ i18n.postsProcessed || 'posts processed' }`;

					if ( data.done ) {
						finish();
					} else {
						processBatch( data.processed );
					}
				} )
				.catch( function ( err ) {
					statusEl.textContent = `${ i18n.errorPrefix || 'Error:' } ${
						err.message
					}`;
					finish();
				} );
		}

		processBatch( 0 );
	} );
} )();
