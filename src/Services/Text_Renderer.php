<?php
/**
 * Text renderer service.
 *
 * @package PressWOW\SocialImage\Services
 */

declare( strict_types=1 );

namespace PressWOW\SocialImage\Services;

/**
 * Renders text onto GD images with word wrapping and truncation.
 */
class Text_Renderer {

	use Color_Trait;

	/**
	 * Constructor.
	 *
	 * @param Font_Resolver $font_resolver Font resolver service.
	 */
	public function __construct(
		private Font_Resolver $font_resolver
	) {}

	/**
	 * Render text onto an image.
	 *
	 * @param \GdImage             $image         GD image resource.
	 * @param array<string, mixed> $textbox       Textbox configuration.
	 * @param string               $resolved_text The resolved placeholder text to render.
	 * @return void
	 */
	public function render( \GdImage $image, array $textbox, string $resolved_text ): void {
		if ( '' === $resolved_text ) {
			return;
		}

		$font_size      = (float) ( $textbox['fontSize'] ?? 32 );
		$x              = (int) ( $textbox['x'] ?? 0 );
		$y              = (int) ( $textbox['y'] ?? 0 );
		$max_width      = (int) ( $textbox['width'] ?? 500 );
		$max_height     = (int) ( $textbox['height'] ?? 80 );
		$line_height    = (float) ( $textbox['lineHeight'] ?? 1.3 );
		$text_align     = is_string( $textbox['textAlign'] ?? null ) ? $textbox['textAlign'] : 'left';
		$vertical_align = is_string( $textbox['verticalAlign'] ?? null ) ? $textbox['verticalAlign'] : 'top';
		$decoration     = is_string( $textbox['textDecoration'] ?? null ) ? $textbox['textDecoration'] : 'none';

		if ( $font_size <= 0.0 || $max_width <= 0 || $max_height <= 0 || $line_height <= 0.0 ) {
			return;
		}

		$font_file = $this->font_resolver->resolve(
			(string) ( $textbox['fontFamily'] ?? 'Inter' ),
			(string) ( $textbox['fontWeight'] ?? 'normal' ),
			(string) ( $textbox['fontStyle'] ?? 'normal' )
		);

		// Word-wrap the text.
		$lines = $this->word_wrap( $resolved_text, $font_size, $font_file, $max_width );

		// Truncate to fit height.
		$lines = $this->truncate_to_fit( $lines, $font_size, $line_height, $max_height, $font_file, $max_width );
		if ( array() === $lines ) {
			return;
		}

		$color        = $this->allocate_color( $image, is_string( $textbox['color'] ?? null ) ? $textbox['color'] : '#ffffff' );
		$line_spacing = $font_size * $line_height;

		// Calculate vertical offset based on alignment.
		$text_block_height = $font_size + ( ( count( $lines ) - 1 ) * $line_spacing );
		$y_offset          = match ( $vertical_align ) {
			'middle' => (int) ( ( $max_height - $text_block_height ) / 2 ),
			'bottom' => (int) ( $max_height - $text_block_height ),
			default  => 0,
		};
		$y_offset = max( 0, $y_offset );

		// Compute per-line coordinates and widths once before shadow, fill, and underline passes.
		$needs_width  = 'left' !== $text_align || 'underline' === $decoration;
		$line_metrics = array();
		foreach ( $lines as $index => $line ) {
			$line_width     = $needs_width ? $this->measure_text( $line, $font_size, $font_file )[0] : 0;
			$line_x         = $this->calculate_aligned_x_from_width( $line_width, $x, $max_width, $text_align );
			$line_metrics[] = array(
				'text'  => $line,
				'x'     => (int) $line_x,
				'y'     => (int) ( $y + $y_offset + $font_size + ( $index * $line_spacing ) ),
				'width' => $line_width,
			);
		}

		// Text shadow — render shadow passes first.
		if ( ! empty( $textbox['textShadow'] ) ) {
			$shadow_hex   = is_string( $textbox['textShadowColor'] ?? null ) ? $textbox['textShadowColor'] : '#6a6d71';
			$shadow_color = $this->allocate_color( $image, $shadow_hex );
			$offsets      = array( array( -1, -1 ), array( 0, -1 ), array( 1, -1 ), array( -1, 0 ), array( 1, 0 ), array( -1, 1 ), array( 0, 1 ), array( 1, 1 ) );

			foreach ( $line_metrics as $metric ) {
				foreach ( $offsets as $offset ) {
					imagettftext( $image, $font_size, 0, $metric['x'] + $offset[0], $metric['y'] + $offset[1], $shadow_color, $font_file, $metric['text'] );
				}
			}
		}

		foreach ( $line_metrics as $metric ) {
			imagettftext( $image, $font_size, 0, $metric['x'], $metric['y'], $color, $font_file, $metric['text'] );
		}

		// Apply underline if specified.
		if ( 'underline' === $decoration ) {
			$this->draw_underlines( $image, $line_metrics, $font_size, $color );
		}
	}

	/**
	 * Word-wrap text to fit within a maximum width.
	 *
	 * @param string $text      Text to wrap.
	 * @param float  $font_size Font size in points.
	 * @param string $font_file Path to TTF font file.
	 * @param int    $max_width Maximum width in pixels.
	 * @return array<string> Array of text lines.
	 */
	public function word_wrap( string $text, float $font_size, string $font_file, int $max_width ): array {
		if ( '' === $text || $font_size <= 0.0 || $max_width <= 0 ) {
			return array();
		}

		$words        = explode( ' ', $text );
		$lines        = array();
		$current_line = '';

		foreach ( $words as $word ) {
			$test_line  = '' === $current_line ? $word : $current_line . ' ' . $word;
			$dimensions = $this->measure_text( $test_line, $font_size, $font_file );

			if ( $dimensions[0] > $max_width && '' !== $current_line ) {
				$lines[]      = $current_line;
				$current_line = $word;
			} else {
				$current_line = $test_line;
			}
		}

		if ( '' !== $current_line ) {
			$lines[] = $current_line;
		}

		return $lines;
	}

	/**
	 * Measure text dimensions.
	 *
	 * @param string $text      Text to measure.
	 * @param float  $font_size Font size in points.
	 * @param string $font_file Path to TTF font file.
	 * @return array{0: int, 1: int} Width and height in pixels.
	 */
	public function measure_text( string $text, float $font_size, string $font_file ): array {
		if ( $font_size <= 0.0 || '' === $text ) {
			return array( 0, 0 );
		}

		$bbox = imagettfbbox( $font_size, 0, $font_file, $text );

		if ( false === $bbox ) {
			return array( 0, 0 );
		}

		$width  = abs( $bbox[2] - $bbox[0] );
		$height = abs( $bbox[7] - $bbox[1] );

		return array( $width, $height );
	}

	/**
	 * Truncate lines to fit within the maximum height, adding ellipsis.
	 *
	 * @param array<string> $lines       Array of text lines.
	 * @param float         $font_size   Font size in points.
	 * @param float         $line_height Line height multiplier.
	 * @param int           $max_height  Maximum height in pixels.
	 * @param string        $font_file   Path to TTF font file.
	 * @param int           $max_width   Maximum width in pixels.
	 * @return array<string> Truncated array of lines.
	 */
	public function truncate_to_fit( array $lines, float $font_size, float $line_height, int $max_height, string $font_file, int $max_width ): array {
		$line_spacing = $font_size * $line_height;
		if ( array() === $lines || $font_size <= 0.0 || $line_spacing <= 0.0 || $max_height <= 0 || $max_width <= 0 ) {
			return array();
		}

		$max_lines = max( 1, (int) floor( $max_height / $line_spacing ) );

		if ( count( $lines ) <= $max_lines ) {
			return $lines;
		}

		$truncated = array_slice( $lines, 0, $max_lines );

		// Add ellipsis to the last line.
		$last_index = count( $truncated ) - 1;
		$last_line  = $truncated[ $last_index ] . '...';

		// Trim last line using multibyte character lengths to fit width with ellipsis.
		$last_line_length = mb_strlen( $last_line, 'UTF-8' );
		$last_line_width  = $this->measure_text( $last_line, $font_size, $font_file )[0];
		while ( $last_line_width > $max_width && $last_line_length > 4 ) {
			$last_line        = mb_substr( $last_line, 0, -4, 'UTF-8' ) . '...';
			$last_line_length = mb_strlen( $last_line, 'UTF-8' );
			$last_line_width  = $this->measure_text( $last_line, $font_size, $font_file )[0];
		}

		$truncated[ $last_index ] = $last_line;

		return $truncated;
	}

	/**
	 * Calculate X position for text alignment from pre-measured line width.
	 *
	 * @param int    $text_width Measured line width in pixels.
	 * @param int    $box_x      Textbox X position.
	 * @param int    $box_width  Textbox width.
	 * @param string $align      Alignment: "left", "center", or "right".
	 * @return float Calculated X position.
	 */
	private function calculate_aligned_x_from_width( int $text_width, int $box_x, int $box_width, string $align ): float {
		return match ( $align ) {
			'center' => $box_x + ( $box_width - $text_width ) / 2,
			'right'  => (float) ( $box_x + $box_width - $text_width ),
			default  => (float) $box_x,
		};
	}

	/**
	 * Draw underlines from precomputed per-line metrics.
	 *
	 * @param \GdImage                                                         $image        GD image.
	 * @param array<int, array{text: string, x: int, y: int, width: int}>      $line_metrics Precomputed line metrics.
	 * @param float                                                            $font_size    Font size.
	 * @param int                                                              $color        GD color identifier.
	 * @return void
	 */
	private function draw_underlines( \GdImage $image, array $line_metrics, float $font_size, int $color ): void {
		$underline_offset = (int) ( $font_size * 0.15 );

		imagesetthickness( $image, max( 1, (int) ( $font_size / 16 ) ) );

		foreach ( $line_metrics as $metric ) {
			if ( $metric['width'] <= 0 ) {
				continue;
			}

			$underline_y = $metric['y'] + $underline_offset;
			imageline( $image, $metric['x'], $underline_y, $metric['x'] + $metric['width'], $underline_y, $color );
		}
	}
}
