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

	/**
	 * Render a shape layer onto an image.
	 *
	 * @param \GdImage            $image GD image resource.
	 * @param array<string, mixed> $layer Shape layer configuration.
	 * @return void
	 */
	public function render( \GdImage $image, array $layer ): void {
		$shape_type = $layer['shapeType'] ?? 'rectangle';

		match ( $shape_type ) {
			'circle' => $this->render_circle( $image, $layer ),
			'line'   => $this->render_line( $image, $layer ),
			default  => $this->render_rectangle( $image, $layer ),
		};
	}

	/**
	 * Render a rectangle shape.
	 *
	 * @param \GdImage            $image GD image resource.
	 * @param array<string, mixed> $layer Layer configuration.
	 * @return void
	 */
	private function render_rectangle( \GdImage $image, array $layer ): void {
		$x      = (int) ( $layer['x'] ?? 0 );
		$y      = (int) ( $layer['y'] ?? 0 );
		$width  = (int) ( $layer['width'] ?? 100 );
		$height = (int) ( $layer['height'] ?? 100 );
		if ( $width <= 0 || $height <= 0 ) {
			return;
		}

		$opacity      = (float) ( $layer['opacity'] ?? 1.0 );
		$fill_hex     = is_string( $layer['fillColor'] ?? null ) ? $layer['fillColor'] : '#000000';
		$fill         = $this->allocate_color_alpha( $image, $fill_hex, $opacity );
		$stroke_width = (int) ( $layer['strokeWidth'] ?? 0 );

		imagefilledrectangle( $image, $x, $y, $x + $width - 1, $y + $height - 1, $fill );

		if ( $stroke_width > 0 ) {
			$stroke_hex = is_string( $layer['strokeColor'] ?? null ) ? $layer['strokeColor'] : '#ffffff';
			$stroke     = $this->allocate_color_alpha( $image, $stroke_hex, $opacity );
			imagesetthickness( $image, $stroke_width );
			imagerectangle( $image, $x, $y, $x + $width - 1, $y + $height - 1, $stroke );
		}
	}

	/**
	 * Render a circle (ellipse) shape bounded by x/y/w/h.
	 *
	 * @param \GdImage            $image GD image resource.
	 * @param array<string, mixed> $layer Layer configuration.
	 * @return void
	 */
	private function render_circle( \GdImage $image, array $layer ): void {
		$x      = (int) ( $layer['x'] ?? 0 );
		$y      = (int) ( $layer['y'] ?? 0 );
		$width  = (int) ( $layer['width'] ?? 100 );
		$height = (int) ( $layer['height'] ?? 100 );
		if ( $width <= 0 || $height <= 0 ) {
			return;
		}

		$opacity      = (float) ( $layer['opacity'] ?? 1.0 );
		$fill_hex     = is_string( $layer['fillColor'] ?? null ) ? $layer['fillColor'] : '#000000';
		$fill         = $this->allocate_color_alpha( $image, $fill_hex, $opacity );
		$stroke_width = (int) ( $layer['strokeWidth'] ?? 0 );

		$cx = $x + (int) ( $width / 2 );
		$cy = $y + (int) ( $height / 2 );

		imagefilledellipse( $image, $cx, $cy, $width, $height, $fill );

		if ( $stroke_width > 0 ) {
			$stroke_hex = is_string( $layer['strokeColor'] ?? null ) ? $layer['strokeColor'] : '#ffffff';
			$stroke     = $this->allocate_color_alpha( $image, $stroke_hex, $opacity );
			imagesetthickness( $image, $stroke_width );
			imageellipse( $image, $cx, $cy, $width, $height, $stroke );
		}
	}

	/**
	 * Render a line from (x, y) to (x + width, y + height).
	 *
	 * @param \GdImage            $image GD image resource.
	 * @param array<string, mixed> $layer Layer configuration.
	 * @return void
	 */
	private function render_line( \GdImage $image, array $layer ): void {
		$x      = (int) ( $layer['x'] ?? 0 );
		$y      = (int) ( $layer['y'] ?? 0 );
		$width  = (int) ( $layer['width'] ?? 100 );
		$height = (int) ( $layer['height'] ?? 0 );
		if ( 0 === $width && 0 === $height ) {
			return;
		}

		$opacity      = (float) ( $layer['opacity'] ?? 1.0 );
		$stroke_width = max( 1, (int) ( $layer['strokeWidth'] ?? 2 ) );
		$stroke_hex   = is_string( $layer['strokeColor'] ?? null )
		? $layer['strokeColor']
		: ( is_string( $layer['fillColor'] ?? null ) ? $layer['fillColor'] : '#ffffff' );
		$color        = $this->allocate_color_alpha( $image, $stroke_hex, $opacity );

		imagesetthickness( $image, $stroke_width );
		imageline( $image, $x, $y, $x + $width, $y + $height, $color );
	}
}
