/**
 * Shared helpers for PressWOW Social Image E2E tests.
 *
 * @package
 */

const fs = require( 'fs' );
const os = require( 'os' );
const path = require( 'path' );
const zlib = require( 'zlib' );
const { spawnSync } = require( 'child_process' );

const WP_ENV_BIN = path.resolve( process.cwd(), 'node_modules/.bin/wp-env' );
const WP_ENV_HOME =
	process.env.WP_ENV_HOME || path.resolve( process.cwd(), '.wp-env-home' );

async function resetSocialImageFixtures( requestUtils ) {
	await requestUtils.activatePlugin( 'presswow-social-image' );
	await requestUtils.activateTheme( 'theme' );

	const templates = await requestUtils.rest( {
		path: '/pwsocimg/v1/templates',
	} );

	await Promise.all(
		templates.map( ( template ) =>
			requestUtils.rest( {
				method: 'DELETE',
				path: `/pwsocimg/v1/templates/${ template.id }`,
			} )
		)
	);

	resetWordPressOption( 'pwsocimg_settings' );
	await requestUtils.deleteAllPosts();
	await requestUtils.deleteAllPosts( 'pages' );
	await requestUtils.deleteAllMedia();
}

function resetWordPressOption( optionName ) {
	const deleteExpression = `delete_option( ${ JSON.stringify(
		optionName
	) } );`;
	const result = spawnSync(
		WP_ENV_BIN,
		[
			'--config=.wp-env.test.json',
			'run',
			'cli',
			'wp',
			'eval',
			deleteExpression,
		],
		{
			cwd: process.cwd(),
			env: {
				...process.env,
				WP_ENV_HOME,
			},
			encoding: 'utf8',
			stdio: 'pipe',
		}
	);

	if ( result.error ) {
		throw result.error;
	}

	if ( result.status !== 0 ) {
		const details =
			result.stderr.trim() ||
			result.stdout.trim() ||
			`wp-env exited with status ${ result.status }${
				result.signal ? ` after signal ${ result.signal }` : ''
			}`;

		throw new Error(
			`Failed to delete WordPress option "${ optionName }": ${ details }`
		);
	}
}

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
	ihdr[ 8 ] = 8; // 8-bit depth.
	ihdr[ 9 ] = 2; // RGB color type.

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

module.exports = {
	createSocialTemplate,
	defaultTemplateConfig,
	resetSocialImageFixtures,
	uploadTestImage,
};
