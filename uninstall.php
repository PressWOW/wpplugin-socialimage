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

$pwsocimg_delete_in_batches = static function ( array $query_args, callable $deleter ): void {
	$batch_size = 100;
	$args       = array_merge(
		array(
			'post_status'            => 'any',
			'posts_per_page'         => $batch_size,
			'fields'                 => 'ids',
			'no_found_rows'          => true,
			'update_post_meta_cache' => false,
			'update_post_term_cache' => false,
			'suppress_filters'       => true,
		),
		$query_args
	);

	do {
		$ids         = get_posts( $args );
		$batch_count = count( $ids );
		$deleted     = 0;

		foreach ( $ids as $id ) {
			if ( $deleter( (int) $id ) instanceof WP_Post ) {
				++$deleted;
			}
		}
	} while ( $batch_count === $batch_size && $deleted > 0 );
};

$pwsocimg_cleanup_site = static function () use ( $pwsocimg_delete_in_batches ): void {
	delete_option( 'pwsocimg_settings' );

	$pwsocimg_delete_in_batches(
		array( 'post_type' => 'pwsocimg_template' ),
		static fn( int $id ): mixed => wp_delete_post( $id, true )
	);

	$pwsocimg_delete_in_batches(
		array(
			'post_type'  => 'attachment',
			// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Bounded uninstall cleanup targeting plugin-generated attachments only.
			'meta_query' => array(
				array(
					'key'   => '_pwsocimg_generated',
					'value' => '1',
				),
			),
		),
		static fn( int $id ): mixed => wp_delete_attachment( $id, true )
	);

	foreach (
		array(
			'_pwsocimg_generated_id',
			'_pwsocimg_hash',
			'_pwsocimg_template_id',
			'_pwsocimg_headline',
			'_pwsocimg_generated',
			'_pwsocimg_config',
			'_pwsocimg_post_types',
		) as $meta_key
	) {
		delete_post_meta_by_key( $meta_key );
	}

	$base_dir = wp_upload_dir()['basedir'];
	$dir      = '' !== $base_dir ? trailingslashit( $base_dir ) . 'pwsocimg' : '';
	if ( '' !== $dir && is_dir( $dir ) && array( '.', '..' ) === scandir( $dir ) ) {
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir -- Removes empty plugin directory on uninstall when no files remain.
		rmdir( $dir );
	}
};

if ( is_multisite() ) {
	foreach (
		get_sites(
			array(
				'fields' => 'ids',
				'number' => 0,
			)
		) as $pwsocimg_site_id
	) {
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
