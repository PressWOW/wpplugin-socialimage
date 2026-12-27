<?php
/**
 * Real PressWOW Multi-Language behavior fixture.
 *
 * @package PressWOW\SocialImage\Tests
 */

declare( strict_types=1 );

final class PWSOCIMG_MultiLanguage_Provider_Behavior_Fixture implements PWSOCIMG_Provider_Behavior_Fixture {
	public function set_up(): void {
		$settings                    = get_option( 'pwmlang_settings', array() );
		$settings                    = is_array( $settings ) ? $settings : array();
		$settings['post_type_modes'] = array( 'attachment' => 'linked' );
		update_option( 'pwmlang_settings', $settings, false );
		wp_cache_flush();
	}

	public function provider_name(): string {
		return 'presswow-multilanguage';
	}

	public function selected_provider_is_active(): bool {
		return function_exists( 'pwmlang_get_post_language' );
	}

	public function other_provider_is_active(): bool {
		return function_exists( 'pll_get_post_language' );
	}

	public function translations( int $attachment_id ): array {
		return array_map( 'intval', pwmlang_get_post_translations( $attachment_id ) );
	}

	public function observed( int $attachment_id ): bool {
		return '' !== pwmlang_get_post_language( $attachment_id );
	}

	public function recheck_internal_attachment( int $attachment_id ): void {
		do_action( 'add_attachment', $attachment_id );
	}
}
