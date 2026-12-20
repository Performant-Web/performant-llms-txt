<?php
/**
 * Decides whether a request is for llms.txt (SPEC F3).
 *
 * @package Performant\LlmsTxt
 */

namespace Performant\LlmsTxt;

use Performant\LlmsTxt\LlmsTxt\Store;

/**
 * Answers `<home path>llms.txt` from the stored file; everything else is left to WordPress.
 */
final class Router {

	/**
	 * Hook the router.
	 */
	public static function init(): void {
		add_action( 'wp_loaded', array( self::class, 'serve' ) );
	}

	/**
	 * The wp_loaded callback: answer and end the request, or do nothing.
	 */
	public static function serve(): void {
		$method = isset( $_SERVER['REQUEST_METHOD'] ) ? strtoupper( sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) ) : '';
		$uri    = isset( $_SERVER['REQUEST_URI'] ) ? wp_unslash( $_SERVER['REQUEST_URI'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Only compared, never output.

		$headers = array();
		foreach ( array(
			'If-None-Match'     => 'HTTP_IF_NONE_MATCH',
			'If-Modified-Since' => 'HTTP_IF_MODIFIED_SINCE',
		) as $name => $key ) {
			if ( isset( $_SERVER[ $key ] ) ) {
				$headers[ $name ] = sanitize_text_field( wp_unslash( $_SERVER[ $key ] ) );
			}
		}

		$answer = self::answer_for( $method, (string) $uri, $headers );
		if ( null === $answer ) {
			return;
		}
		Responder::send( $answer );
		exit;
	}

	/**
	 * The answer for a request, or null when it is not ours.
	 *
	 * @param string               $method          The request method.
	 * @param string               $request_uri     The REQUEST_URI.
	 * @param array<string,string> $request_headers The request headers.
	 * @return array{status:int,headers:array<string,string>,body:string}|null
	 */
	public static function answer_for( string $method, string $request_uri, array $request_headers ): ?array {
		if ( 'GET' !== $method && 'HEAD' !== $method ) {
			return null;
		}
		if ( '' === (string) get_option( 'permalink_structure' ) ) {
			return null;
		}
		if ( '1' !== (string) get_option( 'perfllms_llms_on' ) || self::path( $request_uri ) !== self::home_path() . 'llms.txt' ) {
			return null;
		}

		$file = Store::get();
		if ( null === $file || ! empty( $file['held'] ) ) {
			return null;
		}
		return Responder::text(
			(string) ( $file['body'] ?? '' ),
			'text/plain; charset=utf-8',
			'llms',
			(int) ( $file['built'] ?? 0 ),
			null,
			$method,
			$request_headers
		);
	}

	/**
	 * The request path without its query string, decoded.
	 *
	 * @param string $request_uri The REQUEST_URI.
	 */
	private static function path( string $request_uri ): string {
		$parts = explode( '?', $request_uri, 2 );
		return rawurldecode( $parts[0] );
	}

	/**
	 * The home URL's path, with a trailing slash.
	 */
	private static function home_path(): string {
		$path = wp_parse_url( home_url( '/' ), PHP_URL_PATH );
		return is_string( $path ) && '' !== $path ? $path : '/';
	}
}
