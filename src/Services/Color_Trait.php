<?php
/**
 * Shared color utilities for GD rendering services.
 *
 * @package PressWOW\SocialImage\Services
 */

declare( strict_types=1 );

namespace PressWOW\SocialImage\Services;

/**
 * Hex-to-RGB parsing and GD color allocation helpers.
 */
trait Color_Trait {

	/** @return array{0: int, 1: int, 2: int} */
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

	private function allocate_color( \GdImage $image, string $hex_color ): int {
		$rgb   = $this->hex_to_rgb( $hex_color );
		$color = imagecolorallocate( $image, $rgb[0], $rgb[1], $rgb[2] );

		return false !== $color ? $color : 0;
	}

	private function allocate_color_alpha( \GdImage $image, string $hex_color, float $opacity = 1.0 ): int {
		$rgb   = $this->hex_to_rgb( $hex_color );
		$alpha = (int) ( ( 1.0 - max( 0.0, min( 1.0, $opacity ) ) ) * 127 );
		$color = imagecolorallocatealpha( $image, $rgb[0], $rgb[1], $rgb[2], $alpha );

		return false !== $color ? $color : 0;
	}
}
