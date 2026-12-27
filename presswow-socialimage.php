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

// Prevent direct access.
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

/**
 * Check the product-specific GD requirement.
 *
 * @return bool True when GD is available.
 */
function pwsocimg_check_product_requirements(): bool {
	if ( extension_loaded( 'gd' ) ) {
		return true;
	}

	add_action(
		'admin_notices',
		static function (): void {
			printf(
				'<div class="notice notice-error"><p>%s</p></div>',
				esc_html__( 'PressWOW Social Image requires the PHP GD extension.', 'presswow-socialimage' )
			);
		}
	);

	return false;
}

/**
 * Check plugin requirements.
 *
 * @return bool True if requirements are met.
 */
function pwsocimg_check_requirements(): bool {
	return \PressWOW\SocialImage\Generated\Plugin_Kernel::check_requirements( 'pwsocimg_check_product_requirements' );
}

/**
 * Load Composer autoloader.
 *
 * @return bool True if autoloader loaded successfully.
 */
function pwsocimg_load_autoloader(): bool {
	return \PressWOW\SocialImage\Generated\Plugin_Kernel::load_autoloader();
}

/**
 * Initialize the plugin.
 *
 * @return void
 */
function pwsocimg_init(): void {
	\PressWOW\SocialImage\Generated\Plugin_Kernel::boot( null, 'pwsocimg_check_product_requirements' );
}
add_action( 'plugins_loaded', 'pwsocimg_init' );

/**
 * Initialize the generated PressWOW Console update client.
 *
 * @return void
 */
function pwsocimg_init_update_checker(): void {
	\PressWOW\SocialImage\Generated\Plugin_Kernel::init_update_checker();
}
add_action( 'init', 'pwsocimg_init_update_checker' );

/**
 * Plugin activation hook.
 *
 * Intentionally a no-op because the plugin registers no public rewrite rules
 * or scheduled cron hooks.
 *
 * @return void
 */
function pwsocimg_activate(): void {
}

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

/**
 * Suppress Polylang media duplication for font file uploads.
 *
 * Polylang Pro duplicates every new attachment across languages via
 * the `add_attachment` hook. Font files are internal to this plugin
 * and must not be duplicated. This callback runs first during the
 * successfully inserted font's own lifecycle, empties only that active
 * hook dispatch, and restores the global hook immediately. Failed inserts
 * never reach it, and nested attachment inserts retain their own lifecycle.
 *
 * @param mixed $attachment_id Attachment post ID.
 * @return void
 */
function pwsocimg_suppress_font_attachment_callbacks( mixed $attachment_id ): void {
	if ( ! is_numeric( $attachment_id ) ) {
		return;
	}

	$id = (int) $attachment_id;
	if ( $id <= 0 || 'font/sfnt' !== get_post_mime_type( $id ) ) {
		return;
	}

	global $wp_filter;
	if ( ! isset( $wp_filter['add_attachment'] ) || ! is_object( $wp_filter['add_attachment'] ) ) {
		return;
	}

	$saved = clone $wp_filter['add_attachment'];
	remove_all_actions( 'add_attachment' );
	// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- The active dispatch remains empty while future and nested attachment lifecycles use the restored callbacks.
	$wp_filter['add_attachment'] = $saved;
}
add_action( 'add_attachment', 'pwsocimg_suppress_font_attachment_callbacks', PHP_INT_MIN, 1 );

/**
 * Plugin deactivation hook.
 *
 * Intentionally a no-op because the plugin registers no public rewrite rules
 * or scheduled cron hooks.
 *
 * @return void
 */
function pwsocimg_deactivate(): void {
}

\PressWOW\SocialImage\Generated\Plugin_Kernel::register_lifecycle_hooks( 'pwsocimg_activate', 'pwsocimg_deactivate' );
