<?php
/**
 * Shape renderer service.
 *
 * @package PressWOW\SocialImage\Services
 */

declare( strict_types=1 );

namespace PressWOW\SocialImage\Services;

/**
 * GD-based shape rendering for social image layers.
 */
class Shape_Renderer {

	use Color_Trait;

	/** @param array<string, mixed> $layer Shape layer configuration. */
	public function render( \GdImage $image, array $layer ): void {
		$shape_type = is_string( $layer['shapeType'] ?? null ) ? $layer['shapeType'] : 'rectangle';
		$x          = (int) ( $layer['x'] ?? 0 );
		$y          = (int) ( $layer['y'] ?? 0 );
		$opacity    = (float) ( $layer['opacity'] ?? 1.0 );

		if ( 'line' === $shape_type ) {
			$width  = (int) ( $layer['width'] ?? 100 );
			$height = (int) ( $layer['height'] ?? 0 );
			if ( 0 === $width && 0 === $height ) {
				return;
			}
			$stroke_hex = is_string( $layer['strokeColor'] ?? null )
			? $layer['strokeColor']
			: ( is_string( $layer['fillColor'] ?? null ) ? $layer['fillColor'] : '#ffffff' );
			imagesetthickness( $image, max( 1, (int) ( $layer['strokeWidth'] ?? 2 ) ) );
			imageline( $image, $x, $y, $x + $width, $y + $height, $this->allocate_color_alpha( $image, $stroke_hex, $opacity ) );
			return;
		}

		$width  = (int) ( $layer['width'] ?? 100 );
		$height = (int) ( $layer['height'] ?? 100 );
		if ( $width <= 0 || $height <= 0 ) {
			return;
		}

		$fill_hex     = is_string( $layer['fillColor'] ?? null ) ? $layer['fillColor'] : '#000000';
		$fill         = $this->allocate_color_alpha( $image, $fill_hex, $opacity );
		$stroke_width = (int) ( $layer['strokeWidth'] ?? 0 );
		$stroke       = $stroke_width > 0
		? $this->allocate_color_alpha( $image, is_string( $layer['strokeColor'] ?? null ) ? $layer['strokeColor'] : '#ffffff', $opacity )
		: null;

		if ( 'circle' === $shape_type ) {
			$cx = $x + (int) ( $width / 2 );
			$cy = $y + (int) ( $height / 2 );
			imagefilledellipse( $image, $cx, $cy, $width, $height, $fill );
			if ( null !== $stroke ) {
				imagesetthickness( $image, $stroke_width );
				imageellipse( $image, $cx, $cy, $width, $height, $stroke );
			}
			return;
		}

		imagefilledrectangle( $image, $x, $y, $x + $width - 1, $y + $height - 1, $fill );
		if ( null !== $stroke ) {
			imagesetthickness( $image, $stroke_width );
			imagerectangle( $image, $x, $y, $x + $width - 1, $y + $height - 1, $stroke );
		}
	}
}
