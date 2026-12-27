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
 * Trait providing common REST controller functionality.
 */
trait REST_Controller_Trait {

	/**
	 * Handle exception by logging server-side and returning a generic WP_Error.
	 *
	 * Never exposes raw exception messages, file paths, or line numbers to REST clients.
	 *
	 * @param \Throwable $e          The exception.
	 * @param string     $error_code Error code for the WP_Error.
	 * @return WP_Error
	 */
	protected function handle_exception( \Throwable $e, string $error_code ): WP_Error {
		if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
			// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- Records server-side diagnostics when WP_DEBUG is active without exposing details to clients.
			error_log(
				sprintf(
					'[PressWOW Social Image] REST exception (%s): %s in %s:%d',
					$error_code,
					$e->getMessage(),
					$e->getFile(),
					$e->getLine()
				)
			);
		}

		return new WP_Error(
			$error_code,
			__( 'An unexpected error occurred while processing the request.', 'presswow-socialimage' ),
			array( 'status' => 500 )
		);
	}

	/**
	 * Create a REST error response.
	 *
	 * @param string $code    Error code.
	 * @param string $message Error message.
	 * @param int    $status  HTTP status code.
	 * @return WP_Error
	 */
	protected function error( string $code, string $message, int $status = 400 ): WP_Error {
		return new WP_Error( $code, $message, array( 'status' => $status ) );
	}
}
