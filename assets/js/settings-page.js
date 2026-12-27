( function () {
	function replaceIndexes( html, familyIndex, variantIndex ) {
		return html
			.replaceAll( '[custom_fonts][-1]', '[custom_fonts][' + familyIndex + ']' )
			.replaceAll( '[variants][-1]', '[variants][' + variantIndex + ']' )
			.replaceAll( 'data-family-index="-1"', 'data-family-index="' + familyIndex + '"' )
			.replaceAll( 'data-next-variant="-1"', 'data-next-variant="0"' );
	}

	function addFontFamily( root ) {
		var wrapper = root.querySelector( '.pwsocimg-font-families' );
		var template = root.querySelector( '#pwsocimg-font-family-template' );

		if ( ! wrapper || ! template ) {
			return;
		}

		var familyIndex = parseInt( wrapper.dataset.nextFamily || '0', 10 );
		var html = replaceIndexes( template.innerHTML, familyIndex, 0 );
		wrapper.insertAdjacentHTML( 'beforeend', html );
		wrapper.dataset.nextFamily = String( familyIndex + 1 );

		var family = wrapper.lastElementChild;
		if ( family ) {
			var addVariantButton = family.querySelector( '[data-pwsocimg-add-variant]' );
			if ( addVariantButton ) {
				addVariant( root, addVariantButton );
			}
		}
	}

	function addVariant( root, button ) {
		var family = button.closest( '.pwsocimg-font-family' );
		var template = root.querySelector( '#pwsocimg-font-variant-template' );

		if ( ! family || ! template ) {
			return;
		}

		var body = family.querySelector( 'tbody' );
		if ( ! body ) {
			return;
		}

		var familyIndex = parseInt( family.dataset.familyIndex || '0', 10 );
		var variantIndex = parseInt( family.dataset.nextVariant || '0', 10 );
		var html = replaceIndexes( template.innerHTML, familyIndex, variantIndex );
		body.insertAdjacentHTML( 'beforeend', html );
		family.dataset.nextVariant = String( variantIndex + 1 );
	}

	function selectFile( button ) {
		var input = button.parentElement ? button.parentElement.querySelector( '.pwsocimg-font-file' ) : null;

		if ( ! input || ! window.wp || ! window.wp.media ) {
			return;
		}

		var frame = window.wp.media( {
			title: window.pwsocimgSettings ? window.pwsocimgSettings.selectFontFile : 'Select font file',
			button: {
				text: window.pwsocimgSettings ? window.pwsocimgSettings.useFontFile : 'Use this file',
			},
			multiple: false,
		} );

		frame.on( 'select', function () {
			var attachment = frame.state().get( 'selection' ).first();
			if ( attachment ) {
				input.value = attachment.toJSON().url || '';
			}
		} );

		frame.open();
	}

	function syncPostTypeRow( toggle ) {
		var row = toggle.closest( 'tr' );
		if ( ! row ) {
			return;
		}

		row.classList.toggle( 'is-inactive', ! toggle.checked );

		var autoCheckbox = row.querySelector( '[data-pwsocimg-auto-generate]' );
		if ( ! autoCheckbox ) {
			return;
		}

		autoCheckbox.disabled = ! toggle.checked;
		if ( ! toggle.checked ) {
			autoCheckbox.checked = false;
		}
	}

	document.addEventListener( 'DOMContentLoaded', function () {
		var root = document.querySelector( '.pwsocimg-settings' );

		if ( ! root ) {
			return;
		}

		root.addEventListener( 'change', function ( event ) {
			var target = event.target;

			if ( ! target || ! target.matches || ! target.matches( '[data-pwsocimg-active-toggle]' ) ) {
				return;
			}

			syncPostTypeRow( target );
		} );

		root.addEventListener( 'click', function ( event ) {
			var target = event.target;

			if ( ! target || ! target.closest ) {
				return;
			}

			if ( target.closest( '[data-pwsocimg-add-family]' ) ) {
				event.preventDefault();
				addFontFamily( root );
				return;
			}

			var addVariantButton = target.closest( '[data-pwsocimg-add-variant]' );
			if ( addVariantButton ) {
				event.preventDefault();
				addVariant( root, addVariantButton );
				return;
			}

			var removeFamilyButton = target.closest( '[data-pwsocimg-remove-family]' );
			if ( removeFamilyButton ) {
				event.preventDefault();
				var family = removeFamilyButton.closest( '.pwsocimg-font-family' );
				if ( family ) {
					family.remove();
				}
				return;
			}

			var removeVariantButton = target.closest( '[data-pwsocimg-remove-variant]' );
			if ( removeVariantButton ) {
				event.preventDefault();
				var row = removeVariantButton.closest( 'tr' );
				if ( row ) {
					row.remove();
				}
				return;
			}

			var selectFileButton = target.closest( '[data-pwsocimg-select-file]' );
			if ( selectFileButton ) {
				event.preventDefault();
				selectFile( selectFileButton );
			}
		} );
	} );
}() );
