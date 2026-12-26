<?php
/**
 * Decides whether a request is for llms.txt (SPEC F3).
 *
 * @package Performant\LlmsTxt
 */

namespace Performant\LlmsTxt;

use Performant\LlmsTxt\LlmsTxt\Store;
use WP_Post;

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
		if ( self::should_record( $method, $answer['status'] ) ) {
			$agent = isset( $_SERVER['HTTP_USER_AGENT'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ) : '';
			Reads::record( $answer['headers']['X-Performant-Llms'] ?? '', $answer['object_id'], $answer['status'], $agent );
		}
		exit;
	}

	/**
	 * Whether a served answer counts as a read: a GET that got the body or a 304. A HEAD renders nothing, so it is not a read.
	 *
	 * @param string $method The request method.
	 * @param int    $status The status of the answer.
	 */
	public static function should_record( string $method, int $status ): bool {
		return 'GET' === $method && in_array( $status, array( 200, 304 ), true );
	}

	/**
	 * The answer for a request, or null when it is not ours.
	 *
	 * @param string               $method          The request method.
	 * @param string               $request_uri     The REQUEST_URI.
	 * @param array<string,string> $request_headers The request headers.
	 * @return array{status:int,headers:array<string,string>,body:string,object_id:int}|null
	 */
	public static function answer_for( string $method, string $request_uri, array $request_headers ): ?array {
		if ( 'GET' !== $method && 'HEAD' !== $method ) {
			return null;
		}
		if ( '' === (string) get_option( 'permalink_structure' ) ) {
			return null;
		}
		$path = self::path( $request_uri );
		if ( '1' === (string) get_option( 'perfllms_llms_on' ) && self::home_path() . 'llms.txt' === $path ) {
			return self::file_answer( $method, $request_headers );
		}
		if ( self::home_path() . 'llms-full.txt' === $path && Store::full_on() ) {
			return self::full_answer( $method, $request_headers );
		}
		if ( '1' === (string) get_option( 'perfllms_md_on' ) && '.md' === substr( $path, -3 ) ) {
			return self::copy_answer( $path, $method, $request_headers );
		}
		return null;
	}

	/**
	 * The copy address of a post: the permalink without its final slash plus `.md`; `/index.md` for the front page.
	 *
	 * @param WP_Post $post The post.
	 */
	public static function copy_url( WP_Post $post ): string {
		if ( 'page' === get_option( 'show_on_front' ) && (int) get_option( 'page_on_front' ) === $post->ID ) {
			return untrailingslashit( home_url() ) . '/index.md';
		}
		return untrailingslashit( (string) get_permalink( $post ) ) . '.md';
	}

	/**
	 * The answer for a path ending in .md, or null when no listed post has that copy address.
	 *
	 * @param string               $path            The decoded request path.
	 * @param string               $method          GET or HEAD.
	 * @param array<string,string> $request_headers The request headers.
	 * @return array{status:int,headers:array<string,string>,body:string,object_id:int}|null
	 */
	private static function copy_answer( string $path, string $method, array $request_headers ): ?array {
		$post = self::find_post( substr( $path, 0, -3 ) );
		if ( null === $post || ! Listed::is_listed( $post ) ) {
			return null;
		}
		if ( self::copy_url( $post ) !== self::home_origin() . $path ) {
			return null;
		}
		return Responder::copy( $post, $method, $request_headers ) + array( 'object_id' => $post->ID );
	}

	/**
	 * The post a copy path (without `.md`) names, or null.
	 *
	 * @param string $rest The path without `.md`.
	 */
	private static function find_post( string $rest ): ?WP_Post {
		if ( self::home_path() . 'index' === $rest ) {
			$front = 'page' === get_option( 'show_on_front' ) ? (int) get_option( 'page_on_front' ) : 0;
			return $front > 0 ? get_post( $front ) : null;
		}
		$id = url_to_postid( self::home_origin() . $rest );
		return $id > 0 ? get_post( $id ) : null;
	}

	/**
	 * The answer for llms.txt, or null when there is no servable file.
	 *
	 * @param string               $method          GET or HEAD.
	 * @param array<string,string> $request_headers The request headers.
	 * @return array{status:int,headers:array<string,string>,body:string,object_id:int}|null
	 */
	private static function file_answer( string $method, array $request_headers ): ?array {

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
		) + array( 'object_id' => 0 );
	}

	/**
	 * The answer for llms-full.txt, or null when the stored text is missing or held.
	 *
	 * @param string               $method          GET or HEAD.
	 * @param array<string,string> $request_headers The request headers.
	 * @return array{status:int,headers:array<string,string>,body:string,object_id:int}|null
	 */
	private static function full_answer( string $method, array $request_headers ): ?array {
		$file = Store::get_full();
		if ( null === $file || ! empty( $file['full_held'] ) ) {
			return null;
		}
		return Responder::text(
			(string) ( $file['body'] ?? '' ),
			'text/plain; charset=utf-8',
			'full',
			(int) ( $file['full_built'] ?? 0 ),
			null,
			$method,
			$request_headers
		) + array( 'object_id' => 0 );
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

	/**
	 * The home URL's scheme and host (and port), without a path.
	 */
	private static function home_origin(): string {
		$parts = wp_parse_url( home_url() );
		$port  = isset( $parts['port'] ) ? ':' . $parts['port'] : '';
		return ( $parts['scheme'] ?? 'http' ) . '://' . ( $parts['host'] ?? '' ) . $port;
	}
}
