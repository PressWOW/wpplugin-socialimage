<?php
/**
 * Uninstall handler for PressWOW Social Image.
 *
 * Removes plugin settings, template posts, generated attachments,
 * post metadata, and empty generated upload directories across single-site
 * and Multisite installations while preserving ordinary media and custom fonts.
 *
 * @package PressWOW\SocialImage
 */

declare( strict_types=1 );

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

$pwsocimg_cleanup_site = static function (): void {
	delete_option( 'pwsocimg_settings' );

	$pwsocimg_batch_size = 100;

	// Delete template posts in bounded batches.
	do {
		$pwsocimg_template_ids = get_posts(
			array(
				'post_type'              => 'pwsocimg_template',
				'post_status'            => 'any',
				'posts_per_page'         => $pwsocimg_batch_size,
				'fields'                 => 'ids',
				'no_found_rows'          => true,
				'update_post_meta_cache' => false,
				'update_post_term_cache' => false,
				'suppress_filters'       => true,
			)
		);

		$pwsocimg_batch_count      = count( $pwsocimg_template_ids );
		$pwsocimg_deleted_in_batch = 0;

		foreach ( $pwsocimg_template_ids as $pwsocimg_template_id ) {
			if ( wp_delete_post( (int) $pwsocimg_template_id, true ) instanceof WP_Post ) {
				++$pwsocimg_deleted_in_batch;
			}
		}
	} while ( $pwsocimg_batch_size === $pwsocimg_batch_count && $pwsocimg_deleted_in_batch > 0 );

	// Delete generated social-image attachments in bounded batches (preserve ordinary user media and custom fonts).
	do {
		$pwsocimg_attachment_ids = get_posts(
			array(
				'post_type'              => 'attachment',
				'post_status'            => 'any',
				'posts_per_page'         => $pwsocimg_batch_size,
				'fields'                 => 'ids',
				'no_found_rows'          => true,
				'update_post_meta_cache' => false,
				'update_post_term_cache' => false,
				'suppress_filters'       => true,
				// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Bounded uninstall cleanup targeting plugin-generated attachments only.
				'meta_query'             => array(
					array(
						'key'   => '_pwsocimg_generated',
						'value' => '1',
					),
				),
			)
		);

		$pwsocimg_batch_count      = count( $pwsocimg_attachment_ids );
		$pwsocimg_deleted_in_batch = 0;

		foreach ( $pwsocimg_attachment_ids as $pwsocimg_attachment_id ) {
			if ( wp_delete_attachment( (int) $pwsocimg_attachment_id, true ) instanceof WP_Post ) {
				++$pwsocimg_deleted_in_batch;
			}
		}
	} while ( $pwsocimg_batch_size === $pwsocimg_batch_count && $pwsocimg_deleted_in_batch > 0 );

	$pwsocimg_meta_keys = array(
		'_pwsocimg_generated_id',
		'_pwsocimg_hash',
		'_pwsocimg_template_id',
		'_pwsocimg_headline',
		'_pwsocimg_generated',
		'_pwsocimg_config',
		'_pwsocimg_post_types',
	);

	foreach ( $pwsocimg_meta_keys as $pwsocimg_meta_key ) {
		delete_post_meta_by_key( $pwsocimg_meta_key );
	}

	$pwsocimg_upload_dir = wp_upload_dir();
	$pwsocimg_base_dir   = $pwsocimg_upload_dir['basedir'];
	$pwsocimg_dir        = '' !== $pwsocimg_base_dir ? trailingslashit( $pwsocimg_base_dir ) . 'pwsocimg' : '';

	if ( '' !== $pwsocimg_dir && is_dir( $pwsocimg_dir ) ) {
		$pwsocimg_entries = scandir( $pwsocimg_dir );
		if ( array( '.', '..' ) === $pwsocimg_entries ) {
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir -- Removes empty plugin directory on uninstall when no files remain.
			rmdir( $pwsocimg_dir );
		}
	}
};

if ( is_multisite() ) {
	$pwsocimg_site_ids = get_sites(
		array(
			'fields' => 'ids',
			'number' => 0,
		)
	);

	foreach ( $pwsocimg_site_ids as $pwsocimg_site_id ) {
		switch_to_blog( (int) $pwsocimg_site_id );
		try {
			$pwsocimg_cleanup_site();
		} finally {
			restore_current_blog();
		}
	}
} else {
	$pwsocimg_cleanup_site();
}
