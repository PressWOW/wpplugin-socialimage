<?php
/**
 * Fast single-request E2E state reset endpoint for PressWOW Social Image.
 *
 * @package PressWOW\SocialImage\Tests
 */

declare( strict_types=1 );

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_action(
	'rest_api_init',
	static function (): void {
		register_rest_route(
			'pwsocimg-test/v1',
			'/reset',
			array(
				'methods'             => 'POST',
				'permission_callback' => static fn(): bool => current_user_can( 'manage_options' ),
				'callback'            => static function (): array {
					global $wpdb;

					// 1. Ensure the plugin and test theme are active (no-op when already active).
					if ( ! function_exists( 'is_plugin_active' ) ) {
						require_once ABSPATH . 'wp-admin/includes/plugin.php';
					}
					$plugin_file = 'presswow-socialimage/presswow-socialimage.php';
					if ( ! is_plugin_active( $plugin_file ) && file_exists( WP_PLUGIN_DIR . '/' . $plugin_file ) ) {
						activate_plugin( $plugin_file );
					}
					if ( 'theme' !== get_stylesheet() ) {
						switch_theme( 'theme' );
					}

					// 2. Remove files for attachments and any generated social images on disk.
					$attachment_ids = array_map(
						'intval',
						(array) $wpdb->get_col( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
							"SELECT ID FROM {$wpdb->posts} WHERE post_type = 'attachment'"
						)
					);
					foreach ( $attachment_ids as $attachment_id ) {
						$file = get_attached_file( $attachment_id );
						if ( is_string( $file ) && '' !== $file && is_file( $file ) ) {
							wp_delete_file( $file );
						}
					}

					$uploads      = wp_upload_dir();
					$pwsocimg_dir = trailingslashit( (string) ( $uploads['basedir'] ?? '' ) ) . 'pwsocimg';
					if ( is_dir( $pwsocimg_dir ) ) {
						$generated_files = glob( $pwsocimg_dir . '/*' );
						if ( is_array( $generated_files ) ) {
							foreach ( $generated_files as $generated_file ) {
								if ( is_file( $generated_file ) ) {
									wp_delete_file( $generated_file );
								}
							}
						}
					}

					// 3. Hard-delete all test posts, pages, templates, attachments, and revisions.
					$post_ids = array_map(
						'intval',
						(array) $wpdb->get_col( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
							"SELECT ID FROM {$wpdb->posts}
							WHERE post_type IN ( 'post', 'page', 'pwsocimg_template', 'attachment', 'revision' )"
						)
					);

					if ( array() !== $post_ids ) {
						$id_list = implode( ',', $post_ids );
						// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
						$wpdb->query( "DELETE FROM {$wpdb->postmeta} WHERE post_id IN ( {$id_list} )" );
						$wpdb->query( "DELETE FROM {$wpdb->term_relationships} WHERE object_id IN ( {$id_list} )" );
						$wpdb->query( "DELETE FROM {$wpdb->posts} WHERE ID IN ( {$id_list} )" );
						// phpcs:enable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared

						foreach ( $post_ids as $post_id ) {
							clean_post_cache( $post_id );
						}
					}

					// 4. Reset plugin settings option and flush object cache.
					delete_option( 'pwsocimg_settings' );
					wp_cache_flush();

					return array( 'reset' => true );
				},
			)
		);
	}
);
