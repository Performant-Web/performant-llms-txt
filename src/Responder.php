<?php
/**
 * Builds and sends the plain-text answers (SPEC F3).
 *
 * @package Performant\LlmsTxt
 */

namespace Performant\LlmsTxt;

use Performant\LlmsTxt\Markdown\Renderer;
use WP_Post;

/**
 * Turns a body into a status, headers and body, with 304 and HEAD handled. Shared with the copies.
 */
final class Responder {

	/**
	 * The answer for a text body.
	 *
	 * @param string               $body            The body.
	 * @param string               $content_type    The Content-Type value.
	 * @param string               $kind            The X-Performant-Llms value.
	 * @param int                  $modified        When the body was built (Unix time).
	 * @param string|null          $etag            The quoted ETag, or null to use the body's MD5.
	 * @param string               $method          GET or HEAD.
	 * @param array<string,string> $request_headers The request headers.
	 * @return array{status:int,headers:array<string,string>,body:string}
	 */
	public static function text( string $body, string $content_type, string $kind, int $modified, ?string $etag, string $method, array $request_headers ): array {
		$etag    = $etag ?? '"' . md5( $body ) . '"';
		$headers = array(
			'Content-Type'           => $content_type,
			'Last-Modified'          => gmdate( 'D, d M Y H:i:s', $modified ) . ' GMT',
			'ETag'                   => $etag,
			'X-Content-Type-Options' => 'nosniff',
			'X-Performant-Llms'      => $kind,
		);

		$request = array_change_key_case( $request_headers, CASE_LOWER );
		if ( self::not_modified( $etag, $modified, $request ) ) {
			return array(
				'status'  => 304,
				'headers' => $headers,
				'body'    => '',
			);
		}

		return array(
			'status'  => 200,
			'headers' => $headers,
			'body'    => 'HEAD' === $method ? '' : $body,
		);
	}

	/**
	 * The answer for a post's Markdown copy; the copy is made only when a body is sent.
	 *
	 * @param WP_Post              $post            The post.
	 * @param string               $method          GET or HEAD.
	 * @param array<string,string> $request_headers The request headers.
	 * @return array{status:int,headers:array<string,string>,body:string}
	 */
	public static function copy( WP_Post $post, string $method, array $request_headers ): array {
		$modified = (int) strtotime( $post->post_modified_gmt . ' UTC' );
		$headers  = array(
			'Content-Type'           => 'text/markdown; charset=utf-8',
			'Last-Modified'          => gmdate( 'D, d M Y H:i:s', $modified ) . ' GMT',
			'Link'                   => '<' . get_permalink( $post ) . '>; rel="canonical"',
			'X-Content-Type-Options' => 'nosniff',
			'X-Performant-Llms'      => 'md',
		);

		$request = array_change_key_case( $request_headers, CASE_LOWER );
		$since   = isset( $request['if-modified-since'] ) ? strtotime( (string) $request['if-modified-since'] ) : false;
		if ( false !== $since && $since >= $modified ) {
			return array(
				'status'  => 304,
				'headers' => $headers,
				'body'    => '',
			);
		}
		return array(
			'status'  => 200,
			'headers' => $headers,
			'body'    => 'HEAD' === $method ? '' : Renderer::copy( $post ),
		);
	}

	/**
	 * Whether the visitor already has this version.
	 *
	 * @param string               $etag     The current ETag.
	 * @param int                  $modified The build time.
	 * @param array<string,string> $request  Request headers, lower-case names.
	 */
	private static function not_modified( string $etag, int $modified, array $request ): bool {
		$none_match = isset( $request['if-none-match'] ) ? trim( (string) $request['if-none-match'] ) : '';
		if ( '' !== $none_match ) {
			foreach ( explode( ',', $none_match ) as $candidate ) {
				$candidate = trim( $candidate );
				if ( '*' === $candidate || $candidate === $etag || 'W/' . $etag === $candidate ) {
					return true;
				}
			}
			return false;
		}
		$since = isset( $request['if-modified-since'] ) ? strtotime( (string) $request['if-modified-since'] ) : false;
		return false !== $since && $since >= $modified;
	}

	/**
	 * Send an answer.
	 *
	 * @param array{status:int,headers:array<string,string>,body:string} $answer From text().
	 */
	public static function send( array $answer ): void {
		status_header( $answer['status'] );
		foreach ( $answer['headers'] as $name => $value ) {
			header( $name . ': ' . $value );
		}
		echo $answer['body']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Plain text, not HTML.
	}
}
