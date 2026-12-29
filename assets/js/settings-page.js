( () => {
	const replaceIndexes = ( html, familyIndex, variantIndex ) =>
		html
			.replaceAll(
				'[custom_fonts][-1]',
				`[custom_fonts][${ familyIndex }]`
			)
			.replaceAll( '[variants][-1]', `[variants][${ variantIndex }]` )
			.replaceAll(
				'data-family-index="-1"',
				`data-family-index="${ familyIndex }"`
			)
			.replaceAll( 'data-next-variant="-1"', 'data-next-variant="0"' );

	const addVariant = ( root, trigger ) => {
		const family = trigger.closest( '.pwsocimg-font-family' );
		const template = root.querySelector(
			'#pwsocimg-font-variant-template'
		);
		const body = family?.querySelector( 'tbody' );
		if ( ! family || ! template || ! body ) {
			return;
		}
		const familyIndex = parseInt( family.dataset.familyIndex || '0', 10 );
		const variantIndex = parseInt( family.dataset.nextVariant || '0', 10 );
		body.insertAdjacentHTML(
			'beforeend',
			replaceIndexes( template.innerHTML, familyIndex, variantIndex )
		);
		family.dataset.nextVariant = String( variantIndex + 1 );
	};

	const addFontFamily = ( root ) => {
		const wrapper = root.querySelector( '.pwsocimg-font-families' );
		const template = root.querySelector( '#pwsocimg-font-family-template' );
		if ( ! wrapper || ! template ) {
			return;
		}
		const familyIndex = parseInt( wrapper.dataset.nextFamily || '0', 10 );
		wrapper.insertAdjacentHTML(
			'beforeend',
			replaceIndexes( template.innerHTML, familyIndex, 0 )
		);
		wrapper.dataset.nextFamily = String( familyIndex + 1 );
		const addBtn = wrapper.lastElementChild?.querySelector(
			'[data-pwsocimg-add-variant]'
		);
		if ( addBtn ) {
			addVariant( root, addBtn );
		}
	};

	const selectFile = ( button ) => {
		const input = button.parentElement?.querySelector(
			'.pwsocimg-font-file'
		);
		if ( ! input || ! window.wp?.media ) {
			return;
		}
		const cfg = window.pwsocimgSettings || {};
		const frame = window.wp.media( {
			title: cfg.selectFontFile || 'Select font file',
			button: { text: cfg.useFontFile || 'Use this file' },
			multiple: false,
		} );
		frame.on( 'select', () => {
			const attachment = frame.state().get( 'selection' ).first();
			if ( attachment ) {
				input.value = attachment.toJSON().url || '';
			}
		} );
		frame.open();
	};

	const actions = [
		[ '[data-pwsocimg-add-family]', ( root ) => addFontFamily( root ) ],
		[ '[data-pwsocimg-add-variant]', addVariant ],
		[
			'[data-pwsocimg-remove-family]',
			( _root, btn ) => btn.closest( '.pwsocimg-font-family' )?.remove(),
		],
		[
			'[data-pwsocimg-remove-variant]',
			( _root, btn ) => btn.closest( 'tr' )?.remove(),
		],
		[ '[data-pwsocimg-select-file]', ( _root, btn ) => selectFile( btn ) ],
	];

	document.addEventListener( 'DOMContentLoaded', () => {
		const root = document.querySelector( '.pwsocimg-settings' );
		if ( ! root ) {
			return;
		}

		root.addEventListener( 'change', ( event ) => {
			const toggle = event.target;
			if ( ! toggle?.matches?.( '[data-pwsocimg-active-toggle]' ) ) {
				return;
			}
			const row = toggle.closest( 'tr' );
			if ( ! row ) {
				return;
			}
			row.classList.toggle( 'is-inactive', ! toggle.checked );
			const auto = row.querySelector( '[data-pwsocimg-auto-generate]' );
			if ( auto ) {
				auto.disabled = ! toggle.checked;
				if ( ! toggle.checked ) {
					auto.checked = false;
				}
			}
		} );

		root.addEventListener( 'click', ( event ) => {
			for ( const [ selector, handler ] of actions ) {
				const btn = event.target?.closest?.( selector );
				if ( btn ) {
					event.preventDefault();
					handler( root, btn );
					return;
				}
			}
		} );
	} );
} )();
