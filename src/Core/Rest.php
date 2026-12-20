<?php
/**
 * The REST base (CORE C4): routes that always check the capability, and one error shape.
 *
 * @package Performant\LlmsTxt
 */

namespace Performant\LlmsTxt\Core;

use WP_Error;

/**
 * Registers routes under `performant-llms/v1`. The nonce is WordPress's own REST cookie check
 * (`X-WP-Nonce`, action `wp_rest`): a cookie request without a valid nonce counts as logged out.
 */
final class Rest {

	public const NAMESPACE = 'performant-llms/v1';

	/**
	 * Register one route. The permission callback is set here and cannot be overridden.
	 *
	 * @param string              $route Route, relative to the namespace.
	 * @param string              $methods HTTP method.
	 * @param callable            $callback Handler.
	 * @param array<string,mixed> $args Argument definitions (JSON schema).
	 */
	public static function route( string $route, string $methods, callable $callback, array $args = array() ): void {
		register_rest_route(
			self::NAMESPACE,
			'/' . ltrim( $route, '/' ),
			array(
				'methods'             => $methods,
				'callback'            => $callback,
				'permission_callback' => array( self::class, 'can' ),
				'args'                => $args,
			)
		);
	}

	/**
	 * Whether the current user may use the routes.
	 *
	 * @return true|WP_Error
	 */
	public static function can() {
		/**
		 * The capability needed for the plugin's screen and routes.
		 *
		 * @param string $capability Default `manage_options`.
		 */
		$capability = (string) apply_filters( 'perfllms_capability', 'manage_options' );
		if ( current_user_can( $capability ) ) {
			return true;
		}
		return self::error( 'rest_forbidden', __( 'Sorry, you are not allowed to do that.', 'performant-llms-txt' ), rest_authorization_required_code() );
	}

	/**
	 * An error in the one shape: code, message, data.status.
	 *
	 * @param string $code Error code.
	 * @param string $message Plain-words message.
	 * @param int    $status HTTP status.
	 */
	public static function error( string $code, string $message, int $status ): WP_Error {
		return new WP_Error( $code, $message, array( 'status' => $status ) );
	}
}
