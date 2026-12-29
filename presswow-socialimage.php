<?php
/**
 * Plugin Name: PressWOW Social Image
 * Plugin URI: https://presswow.com/socialimage
 * Description: Generate optimized social media images with overlay and dynamic text from featured images.
 * Version: 4.2.0
 * Requires at least: 7.2
 * Requires PHP: 8.5
 * Author: PressWOW
 * Author URI: https://presswow.com
 * Update URI: https://console.presswow.com/plugins/presswow-socialimage
 * License: MIT
 * Copyright: Copyright (c) 2026 Stefanie Hetjens
 * Text Domain: presswow-socialimage
 * Domain Path: /languages
 *
 * @package PressWOW\SocialImage
 */

declare( strict_types=1 );

use PressWOW\SocialImage\Generated\Plugin_Kernel;
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// Plugin constants.
define( 'PWSOCIMG_VERSION', '4.2.0' );
define( 'PWSOCIMG_FILE', __FILE__ );
define( 'PWSOCIMG_PATH', plugin_dir_path( __FILE__ ) );
define( 'PWSOCIMG_URL', plugin_dir_url( __FILE__ ) );
define( 'PWSOCIMG_BASENAME', plugin_basename( __FILE__ ) );

require_once PWSOCIMG_PATH . 'src/Generated/Plugin_Kernel.php';

if ( extension_loaded( 'gd' ) ) {
	Plugin_Kernel::register_hooks();
} else {
	// Keep updates available while rendering is disabled.
	add_action( 'init', array( Plugin_Kernel::class, 'init_update_checker' ), 10, 0 );
	add_action(
		'admin_notices',
		static function (): void {
			wp_admin_notice(
				esc_html__( 'PressWOW Social Image requires the PHP GD extension.', 'presswow-socialimage' ),
				array( 'type' => 'error' )
			);
		}
	);
}
Plugin_Kernel::register_lifecycle_hooks( null, null );

/**
 * Identify attachments that are internal to PressWOW Social Image.
 *
 * @param int                  $attachment_id Attachment post ID.
 * @param array<string, mixed> $post_data     Complete attachment post data.
 * @return bool True for generated images and uploaded social-image fonts.
 */
function pwsocimg_is_internal_attachment( int $attachment_id, array $post_data ): bool {
	if ( 'attachment' !== ( $post_data['post_type'] ?? '' ) ) {
		return false;
	}

	if ( '1' === (string) get_post_meta( $attachment_id, '_pwsocimg_generated', true ) ) {
		return true;
	}

	return 'font/sfnt' === ( $post_data['post_mime_type'] ?? '' );
}

/**
 * Opt internal attachments out of PressWOW Multi-Language translations.
 *
 * @param mixed $translate     Existing translation decision.
 * @param mixed $attachment_id Attachment post ID.
 * @param mixed $post_data     Complete attachment post data.
 * @return bool Whether the attachment should receive translated records.
 */
function pwsocimg_should_translate_attachment( mixed $translate, mixed $attachment_id, mixed $post_data ): bool {
	if ( ! (bool) $translate ) {
		return false;
	}

	if ( ! is_numeric( $attachment_id ) || ! is_array( $post_data ) ) {
		return true;
	}

	return ! pwsocimg_is_internal_attachment( (int) $attachment_id, $post_data );
}
add_filter( 'pwmlang_should_translate_attachment', 'pwsocimg_should_translate_attachment', 10, 3 );
