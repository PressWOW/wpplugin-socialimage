<?php
/**
 * Real Polylang behavior fixture.
 *
 * @package PressWOW\SocialImage\Tests
 */

declare( strict_types=1 );

final class PWSOCIMG_Polylang_Provider_Behavior_Fixture implements PWSOCIMG_Provider_Behavior_Fixture {
	public function set_up(): void {
		if ( ! PLL()->model->get_language( 'en' ) || ! PLL()->model->get_language( 'de' ) ) {
			throw new RuntimeException( 'The Polylang behavior fixture requires English and German.' );
		}
	}

	public function provider_name(): string {
		return 'polylang';
	}

	public function selected_provider_is_active(): bool {
		return function_exists( 'pll_get_post_language' );
	}

	public function other_provider_is_active(): bool {
		return function_exists( 'pwmlang_get_post_language' );
	}

	public function translations( int $attachment_id ): array {
		$translations = pll_get_post_translations( $attachment_id );

		return is_array( $translations ) ? array_map( 'intval', $translations ) : array();
	}

	public function observed( int $attachment_id ): bool {
		return false !== pll_get_post_language( $attachment_id, 'slug' );
	}

	public function recheck_internal_attachment( int $attachment_id ): void {
		if ( 'font/sfnt' === get_post_mime_type( $attachment_id ) ) {
			do_action( 'add_attachment', $attachment_id );
		}
	}
}
