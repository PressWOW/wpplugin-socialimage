/**
 * Shared Playwright fixture, single-request reset, health guards, and helpers
 * for PressWOW Social Image E2E tests.
 *
 * @package
 */

const fs = require( 'fs' );
const os = require( 'os' );
const path = require( 'path' );
const zlib = require( 'zlib' );
const {
	test: baseTest,
	expect,
} = require( '@wordpress/e2e-test-utils-playwright' );

const ASSET_PATH_PATTERN =
	/\/(?:wp-content\/plugins\/presswow-socialimage|wp-includes|wp-content\/uploads\/pwsocimg)\//;

function attachHealthGuards( page, { allowResponse } = {} ) {
	const pageErrors = [];
	const failedRequests = [];
	const badResponses = [];
	const predicates = allowResponse ? [ allowResponse ] : [];

	const isAllowed = ( entry ) =>
		predicates.some( ( predicate ) => {
			try {
				return Boolean( predicate( entry ) );
			} catch {
				return false;
			}
		} );

	const onPageError = ( error ) => {
		pageErrors.push( error?.stack || error?.message || String( error ) );
	};

	const onRequestFailed = ( request ) => {
		const errorText = request.failure()?.errorText || '';
		if ( errorText === 'net::ERR_ABORTED' ) {
			return;
		}
		const url = request.url();
		if (
			! ASSET_PATH_PATTERN.test( url ) &&
			! url.includes( '/wp-json/' )
		) {
			return;
		}
		if ( isAllowed( request ) ) {
			return;
		}
		failedRequests.push(
			`${ request.method() } ${ url } (${ errorText || 'requestfailed' })`
		);
	};

	const onResponse = ( response ) => {
		const status = response.status();
		if ( status < 400 ) {
			return;
		}
		const url = response.url();
		const isTrackedAsset =
			ASSET_PATH_PATTERN.test( url ) || url.includes( '/wp-json/' );
		const isServerError = status >= 500;
		if ( ! isTrackedAsset && ! isServerError ) {
			return;
		}
		if ( isAllowed( response ) ) {
			return;
		}
		badResponses.push(
			`${ status } ${ response.request().method() } ${ url }`
		);
	};

	page.on( 'pageerror', onPageError );
	page.on( 'requestfailed', onRequestFailed );
	page.on( 'response', onResponse );

	return {
		detach() {
			page.off( 'pageerror', onPageError );
			page.off( 'requestfailed', onRequestFailed );
			page.off( 'response', onResponse );
		},
		assertHealthy() {
			const issues = [];
			if ( pageErrors.length ) {
				issues.push(
					`Uncaught pageerror(s):\n${ pageErrors.join( '\n' ) }`
				);
			}
			if ( failedRequests.length ) {
				issues.push(
					`Failed request(s):\n${ failedRequests.join( '\n' ) }`
				);
			}
			if ( badResponses.length ) {
				issues.push(
					`Unexpected error response(s):\n${ badResponses.join(
						'\n'
					) }`
				);
			}
			expect( issues, issues.join( '\n\n' ) ).toEqual( [] );
		},
	};
}

const test = baseTest.extend( {
	_pwsocimgReset: [
		async ( { requestUtils }, use ) => {
			await requestUtils.rest( {
				method: 'POST',
				path: '/pwsocimg-test/v1/reset',
			} );
			await use();
		},
		{ auto: true },
	],

	allowFailedResponses: async ( {}, use ) => {
		const predicates = [];
		const allow = ( predicate ) => {
			predicates.push( predicate );
		};
		allow._predicates = predicates;
		// eslint-disable-next-line react-hooks/rules-of-hooks -- Playwright fixture callback parameter is named `use`.
		await use( allow );
	},

	_pwsocimgHealthGuard: [
		async ( { page, allowFailedResponses }, use, testInfo ) => {
			const guard = attachHealthGuards( page, {
				allowResponse: ( entry ) =>
					allowFailedResponses._predicates.some( ( fn ) =>
						fn( entry )
					),
			} );
			await use();
			guard.detach();
			if ( testInfo.status === testInfo.expectedStatus ) {
				guard.assertHealthy();
			}
		},
		{ auto: true },
	],
} );

async function createSocialTemplate(
	requestUtils,
	{
		title = 'E2E Social Template',
		config = defaultTemplateConfig(),
		postTypes = [ 'post' ],
	} = {}
) {
	return requestUtils.rest( {
		method: 'POST',
		path: '/pwsocimg/v1/templates',
		data: {
			title,
			config,
			post_types: postTypes,
		},
	} );
}

function defaultTemplateConfig() {
	return {
		backgroundColor: '#112233',
		layers: [
			{
				id: 'featured',
				type: 'featured_image',
				visible: true,
				x: 0,
				y: 0,
				width: 1200,
				height: 630,
				fit: 'cover',
				name: 'Featured Image',
			},
			{
				id: 'headline',
				type: 'text',
				visible: true,
				textType: 'image_headline',
				name: 'Image Headline',
				x: 80,
				y: 80,
				width: 700,
				height: 120,
				fontFamily: 'Inter',
				fontSize: 42,
				fontWeight: 'bold',
				fontStyle: 'normal',
				textDecoration: 'none',
				color: '#ffffff',
				textAlign: 'left',
				verticalAlign: 'top',
				lineHeight: 1.2,
			},
		],
	};
}

function pngChunk( type, data ) {
	const typeBuffer = Buffer.from( type, 'ascii' );
	const length = Buffer.alloc( 4 );
	length.writeUInt32BE( data.length, 0 );

	const crcInput = Buffer.concat( [ typeBuffer, data ] );
	const crc = Buffer.alloc( 4 );
	crc.writeUInt32BE( zlib.crc32( crcInput ), 0 );

	return Buffer.concat( [ length, typeBuffer, data, crc ] );
}

function createTestPngBuffer( width = 64, height = 64 ) {
	const signature = Buffer.from( [
		0x89, 0x50, 0x4e, 0x47, 0x0d, 0x0a, 0x1a, 0x0a,
	] );
	const ihdr = Buffer.alloc( 13 );
	ihdr.writeUInt32BE( width, 0 );
	ihdr.writeUInt32BE( height, 4 );
	ihdr[ 8 ] = 8;
	ihdr[ 9 ] = 2;

	const rowSize = 1 + width * 3;
	const raw = Buffer.alloc( rowSize * height );
	for ( let y = 0; y < height; y++ ) {
		const rowStart = y * rowSize;
		raw[ rowStart ] = 0;
		for ( let x = 0; x < width; x++ ) {
			const offset = rowStart + 1 + x * 3;
			raw[ offset ] = 0x33;
			raw[ offset + 1 ] = 0x66;
			raw[ offset + 2 ] = 0x99;
		}
	}

	const idat = zlib.deflateSync( raw );

	return Buffer.concat( [
		signature,
		pngChunk( 'IHDR', ihdr ),
		pngChunk( 'IDAT', idat ),
		pngChunk( 'IEND', Buffer.alloc( 0 ) ),
	] );
}

async function uploadTestImage( requestUtils ) {
	const filePath = path.join(
		os.tmpdir(),
		`pwsocimg-e2e-${ process.pid }-${ Date.now() }.png`
	);
	fs.writeFileSync( filePath, createTestPngBuffer() );

	try {
		return await requestUtils.uploadMedia( filePath );
	} finally {
		fs.rmSync( filePath, { force: true } );
	}
}

async function closeEditorWelcomeGuide( page ) {
	const welcomeDialog = page.locator( '.edit-post-welcome-guide' );

	if ( await welcomeDialog.isVisible() ) {
		await welcomeDialog.locator( 'button[aria-label]' ).first().click();
	}
}

async function openSocialImagePanel( page ) {
	const panelButton = page.getByRole( 'button', { name: 'Social Image' } );
	await expect( panelButton ).toBeVisible();

	if ( 'false' === ( await panelButton.getAttribute( 'aria-expanded' ) ) ) {
		await panelButton.click();
	}
}

async function saveEditedPost( page ) {
	const saveButton = page
		.locator( '.editor-post-publish-button__button' )
		.first();

	await expect( saveButton ).toBeEnabled();
	await saveButton.click();
	await expect(
		page.locator( '.components-snackbar' ).first()
	).toBeVisible();
}

module.exports = {
	closeEditorWelcomeGuide,
	createSocialTemplate,
	defaultTemplateConfig,
	expect,
	openSocialImagePanel,
	saveEditedPost,
	test,
	uploadTestImage,
};
