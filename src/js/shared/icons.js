/**
 * Shared monochrome SVG icons (Lucide style, matching PressWOW Forms).
 *
 * @package
 */

import { createElement as el } from '@wordpress/element';

const SVG_BASE = {
	xmlns: 'http://www.w3.org/2000/svg',
	viewBox: '0 0 24 24',
	style: { fill: 'none', stroke: 'currentColor' },
	strokeWidth: 2,
	strokeLinecap: 'round',
	strokeLinejoin: 'round',
	'aria-hidden': true,
	focusable: false,
};

const svg = ( shapes, size = 20 ) =>
	el(
		'svg',
		{ ...SVG_BASE, width: size, height: size },
		shapes.map( ( s, key ) =>
			typeof s === 'string'
				? el( 'path', { key, d: s } )
				: el( s[ 0 ], { key, ...s[ 1 ] } )
		)
	);

export const iconImage = /*#__PURE__*/ svg( [
	[ 'rect', { width: 18, height: 18, x: 3, y: 3, rx: 2, ry: 2 } ],
	[ 'circle', { cx: 9, cy: 9, r: 2 } ],
	'm21 15-3.086-3.086a2 2 0 0 0-2.828 0L6 21',
] );

export const iconRotateCw = /*#__PURE__*/ svg(
	[ 'M21 12a9 9 0 1 1-9-9c2.52 0 4.93 1 6.74 2.74L21 8', 'M21 3v5h-5' ],
	16
);

export const iconPlus = /*#__PURE__*/ svg( [ 'M5 12h14', 'M12 5v14' ], 18 );

export const iconEye = /*#__PURE__*/ svg(
	[
		'M2.062 12.348a1 1 0 0 1 0-.696 10.75 10.75 0 0 1 19.876 0 1 1 0 0 1 0 .696 10.75 10.75 0 0 1-19.876 0',
		[ 'circle', { cx: 12, cy: 12, r: 3 } ],
	],
	16
);

export const iconEyeOff = /*#__PURE__*/ svg(
	[
		'M10.733 5.076a10.744 10.744 0 0 1 11.205 6.575 1 1 0 0 1 0 .696 10.747 10.747 0 0 1-1.444 2.49',
		'M14.084 14.158a3 3 0 0 1-4.242-4.242',
		'M17.479 17.499a10.75 10.75 0 0 1-15.417-5.151 1 1 0 0 1 0-.696 10.75 10.75 0 0 1 4.446-5.143',
		'm2 2 20 20',
	],
	16
);

export const iconX = /*#__PURE__*/ svg( [ 'M18 6 6 18', 'm6 6 12 12' ], 14 );

export const iconGrip = /*#__PURE__*/ svg(
	[
		[ 'circle', { cx: 9, cy: 6, r: 1 } ],
		[ 'circle', { cx: 15, cy: 6, r: 1 } ],
		[ 'circle', { cx: 9, cy: 12, r: 1 } ],
		[ 'circle', { cx: 15, cy: 12, r: 1 } ],
		[ 'circle', { cx: 9, cy: 18, r: 1 } ],
		[ 'circle', { cx: 15, cy: 18, r: 1 } ],
	],
	14
);
