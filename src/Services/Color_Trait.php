<?php
/**
 * Shared color utilities for GD rendering services.
 *
 * @package PressWOW\SocialImage\Services
 */

declare( strict_types=1 );

namespace PressWOW\SocialImage\Services;

/**
 * Provides hex-to-RGB parsing and GD color allocation helpers.
 */
trait Color_Trait {

	/**
	 * Parse a hex color string into RGB components.
	 *
	 * Supports both 3-char (#f00) and 6-char (#ff0000) hex values,
	 * with or without the leading '#'.
	 *
	 * @param string $hex Hex color string.
	 * @return array{0: int, 1: int, 2: int} RGB values.
	 */
	private function hex_to_rgb( string $hex ): array {
		$hex = ltrim( $hex, '#' );

		if ( 3 === strlen( $hex ) ) {
			$hex = $hex[0] . $hex[0] . $hex[1] . $hex[1] . $hex[2] . $hex[2];
		}

		return array(
			(int) hexdec( substr( $hex, 0, 2 ) ),
			(int) hexdec( substr( $hex, 2, 2 ) ),
			(int) hexdec( substr( $hex, 4, 2 ) ),
		);
	}

	/**
	 * Allocate a GD color from a hex string.
	 *
	 * @param \GdImage $image     GD image resource.
	 * @param string   $hex_color Hex color string (e.g. "#ffffff").
	 * @return int GD color identifier.
	 */
	private function allocate_color( \GdImage $image, string $hex_color ): int {
		$rgb   = $this->hex_to_rgb( $hex_color );
		$color = imagecolorallocate( $image, $rgb[0], $rgb[1], $rgb[2] );

		return false !== $color ? $color : 0;
	}

	/**
	 * Allocate a GD color with alpha from a hex string and opacity.
	 *
	 * GD alpha: 0 = fully opaque, 127 = fully transparent.
	 *
	 * @param \GdImage $image     GD image resource.
	 * @param string   $hex_color Hex color (e.g. "#ff0000").
	 * @param float    $opacity   Opacity (0.0 = transparent, 1.0 = opaque).
	 * @return int GD color identifier.
	 */
	private function allocate_color_alpha( \GdImage $image, string $hex_color, float $opacity = 1.0 ): int {
		$rgb   = $this->hex_to_rgb( $hex_color );
		$alpha = (int) ( ( 1.0 - max( 0.0, min( 1.0, $opacity ) ) ) * 127 );
		$color = imagecolorallocatealpha( $image, $rgb[0], $rgb[1], $rgb[2], $alpha );

		return false !== $color ? $color : 0;
	}
}
