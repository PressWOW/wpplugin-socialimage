<?php
/**
 * Shared functionality for REST API controllers.
 *
 * @package PressWOW\SocialImage\REST
 */

declare( strict_types=1 );

namespace PressWOW\SocialImage\REST;

use WP_Error;

/**
 * Common REST error, schema argument builders, and redacted exception handling.
 */
trait REST_Controller_Trait {

	protected function handle_exception( \Throwable $e, string $error_code ): WP_Error {
		if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
			// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- Records server-side diagnostics when WP_DEBUG is active without exposing details to clients.
			error_log( sprintf( '[PressWOW Social Image] REST exception (%s): %s in %s:%d', $error_code, $e->getMessage(), $e->getFile(), $e->getLine() ) );
		}

		return $this->error( $error_code, __( 'An unexpected error occurred while processing the request.', 'presswow-socialimage' ), 500 );
	}

	protected function error( string $code, string $message, int $status = 400 ): WP_Error {
		return new WP_Error( $code, $message, array( 'status' => $status ) );
	}

	/**
	 * @param array<string, mixed> $extra Extra REST argument schema options.
	 * @return array<string, mixed>
	 */
	protected function arg( string $type, array $extra = array() ): array {
		return array_merge(
			array(
				'type'              => $type,
				'validate_callback' => 'rest_validate_request_arg',
			),
			$extra
		);
	}

	/** @return array<string, mixed> */
	protected function id_arg(): array {
		return $this->arg(
			'integer',
			array(
				'minimum'           => 1,
				'required'          => true,
				'sanitize_callback' => 'absint',
			)
		);
	}
}
