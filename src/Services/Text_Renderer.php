<?php
/**
 * Text renderer service.
 *
 * @package PressWOW\SocialImage\Services
 */

declare( strict_types=1 );

namespace PressWOW\SocialImage\Services;

/**
 * Renders text onto GD images with word wrapping, truncation, alignment, shadow, and underline.
 */
class Text_Renderer {

	use Color_Trait;

	private const SHADOW_OFFSETS = array(
		array( -1, -1 ),
		array( 0, -1 ),
		array( 1, -1 ),
		array( -1, 0 ),
		array( 1, 0 ),
		array( -1, 1 ),
		array( 0, 1 ),
		array( 1, 1 ),
	);

	public function __construct(
		private Font_Resolver $font_resolver
	) {}

	/** @param array<string, mixed> $textbox Textbox configuration. */
	public function render( \GdImage $image, array $textbox, string $resolved_text ): void {
		$font_size   = (float) ( $textbox['fontSize'] ?? 32 );
		$max_width   = (int) ( $textbox['width'] ?? 500 );
		$max_height  = (int) ( $textbox['height'] ?? 80 );
		$line_height = (float) ( $textbox['lineHeight'] ?? 1.3 );
		if ( '' === $resolved_text || $font_size <= 0.0 || $max_width <= 0 || $max_height <= 0 || $line_height <= 0.0 ) {
			return;
		}

		$x              = (int) ( $textbox['x'] ?? 0 );
		$y              = (int) ( $textbox['y'] ?? 0 );
		$text_align     = is_string( $textbox['textAlign'] ?? null ) ? $textbox['textAlign'] : 'left';
		$vertical_align = is_string( $textbox['verticalAlign'] ?? null ) ? $textbox['verticalAlign'] : 'top';
		$decoration     = is_string( $textbox['textDecoration'] ?? null ) ? $textbox['textDecoration'] : 'none';
		$font_file      = $this->font_resolver->resolve(
			(string) ( $textbox['fontFamily'] ?? 'Inter' ),
			(string) ( $textbox['fontWeight'] ?? 'normal' ),
			(string) ( $textbox['fontStyle'] ?? 'normal' )
		);

		$lines = $this->truncate_to_fit(
			$this->word_wrap( $resolved_text, $font_size, $font_file, $max_width ),
			$font_size,
			$line_height,
			$max_height,
			$font_file,
			$max_width
		);
		if ( array() === $lines ) {
			return;
		}

		$color        = $this->allocate_color( $image, is_string( $textbox['color'] ?? null ) ? $textbox['color'] : '#ffffff' );
		$line_spacing = $font_size * $line_height;
		$block_height = $font_size + ( ( count( $lines ) - 1 ) * $line_spacing );
		$y_offset     = max(
			0,
			match ( $vertical_align ) {
				'middle' => (int) ( ( $max_height - $block_height ) / 2 ),
				'bottom' => (int) ( $max_height - $block_height ),
				default  => 0,
			}
		);

		$needs_width  = 'left' !== $text_align || 'underline' === $decoration;
		$line_metrics = array();
		foreach ( $lines as $index => $line ) {
			$width          = $needs_width ? $this->measure_text( $line, $font_size, $font_file )[0] : 0;
			$line_metrics[] = array(
				'text'  => $line,
				'x'     => match ( $text_align ) {
					'center' => (int) ( $x + ( $max_width - $width ) / 2 ),
					'right'  => $x + $max_width - $width,
					default  => $x,
				},
				'y'     => (int) ( $y + $y_offset + $font_size + ( $index * $line_spacing ) ),
				'width' => $width,
			);
		}

		if ( ! empty( $textbox['textShadow'] ) ) {
			$shadow = $this->allocate_color( $image, is_string( $textbox['textShadowColor'] ?? null ) ? $textbox['textShadowColor'] : '#6a6d71' );
			foreach ( $line_metrics as $m ) {
				foreach ( self::SHADOW_OFFSETS as $o ) {
					imagettftext( $image, $font_size, 0, $m['x'] + $o[0], $m['y'] + $o[1], $shadow, $font_file, $m['text'] );
				}
			}
		}

		foreach ( $line_metrics as $m ) {
			imagettftext( $image, $font_size, 0, $m['x'], $m['y'], $color, $font_file, $m['text'] );
		}

		if ( 'underline' === $decoration ) {
			$offset = (int) ( $font_size * 0.15 );
			imagesetthickness( $image, max( 1, (int) ( $font_size / 16 ) ) );
			foreach ( $line_metrics as $m ) {
				if ( $m['width'] > 0 ) {
					imageline( $image, $m['x'], $m['y'] + $offset, $m['x'] + $m['width'], $m['y'] + $offset, $color );
				}
			}
		}
	}

	/** @return array<int, string> */
	public function word_wrap( string $text, float $font_size, string $font_file, int $max_width ): array {
		if ( '' === $text || $font_size <= 0.0 || $max_width <= 0 ) {
			return array();
		}

		$lines        = array();
		$current_line = '';
		foreach ( explode( ' ', $text ) as $word ) {
			$candidate = '' === $current_line ? $word : $current_line . ' ' . $word;
			if ( $this->measure_text( $candidate, $font_size, $font_file )[0] > $max_width && '' !== $current_line ) {
				$lines[]      = $current_line;
				$current_line = $word;
			} else {
				$current_line = $candidate;
			}
		}
		if ( '' !== $current_line ) {
			$lines[] = $current_line;
		}

		return $lines;
	}

	/** @return array{0: int, 1: int} */
	public function measure_text( string $text, float $font_size, string $font_file ): array {
		$bbox = ( $font_size > 0.0 && '' !== $text ) ? imagettfbbox( $font_size, 0, $font_file, $text ) : false;

		return false !== $bbox ? array( abs( $bbox[2] - $bbox[0] ), abs( $bbox[7] - $bbox[1] ) ) : array( 0, 0 );
	}

	/**
	 * @param array<int, string> $lines Array of text lines.
	 * @return array<int, string>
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

		$truncated  = array_slice( $lines, 0, $max_lines );
		$last_index = $max_lines - 1;
		$base       = $truncated[ $last_index ];
		$best       = $base . '...';

		if ( $this->measure_text( $best, $font_size, $font_file )[0] > $max_width ) {
			$low  = 1;
			$high = max( 1, mb_strlen( $base, 'UTF-8' ) - 1 );
			$best = mb_substr( $base, 0, 1, 'UTF-8' ) . '...';

			while ( $low <= $high ) {
				$mid       = intdiv( $low + $high, 2 );
				$candidate = mb_substr( $base, 0, $mid, 'UTF-8' ) . '...';
				if ( $this->measure_text( $candidate, $font_size, $font_file )[0] <= $max_width ) {
					$best = $candidate;
					$low  = $mid + 1;
				} else {
					$high = $mid - 1;
				}
			}
		}

		$truncated[ $last_index ] = $best;

		return $truncated;
	}
}
