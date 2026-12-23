<?php
/**
 * The safe HTTP wrapper (CORE C7): requests the owner started, to the site itself, logged without paths.
 *
 * @package Performant\LlmsTxt
 */

namespace Performant\LlmsTxt\Core;

/**
 * One GET through wp_safe_remote_get(), with bounded retries and one event-log entry per attempt.
 */
final class Http {

	/**
	 * Waits between retries; tests replace it.
	 *
	 * @var callable
	 */
	public static $sleep = 'sleep';

	/**
	 * Fetch a URL.
	 *
	 * @param string              $url  The address.
	 * @param array<string,mixed> $args purpose (required), timeout, retries, redirection, limit_response_size.
	 * @return array<string,mixed>|\WP_Error
	 */
	public static function get( string $url, array $args ) {
		$purpose = (string) ( $args['purpose'] ?? '' );
		$retries = max( 0, (int) ( $args['retries'] ?? 0 ) );
		$request = array(
			'timeout'             => (int) ( $args['timeout'] ?? 10 ),
			'redirection'         => (int) ( $args['redirection'] ?? 0 ),
			'limit_response_size' => (int) ( $args['limit_response_size'] ?? 512 * KB_IN_BYTES ),
			'cookies'             => array(),
			'user-agent'          => 'PerformantLlmsTxt/' . PERFLLMS_VERSION,
		);
		$host    = (string) wp_parse_url( $url, PHP_URL_HOST );
		$attempt = 0;
		do {
			$started  = microtime( true );
			$response = wp_safe_remote_get( $url, $request );
			$status   = is_wp_error( $response ) ? 0 : (int) wp_remote_retrieve_response_code( $response );
			$entry    = array(
				'purpose' => $purpose,
				'host'    => $host,
				'status'  => $status,
				'ms'      => (int) round( ( microtime( true ) - $started ) * 1000 ),
			);
			if ( is_wp_error( $response ) ) {
				$entry['error'] = $response->get_error_message();
			}
			Events::record( 'http', $entry );
			$retry = ( is_wp_error( $response ) || $status >= 500 ) && $attempt < $retries;
			if ( $retry ) {
				++$attempt;
				call_user_func( self::$sleep, $attempt );
			}
		} while ( $retry );
		return $response;
	}
}
