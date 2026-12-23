<?php
/**
 * The robots.txt half of the live check (SPEC F6, second table).
 *
 * @package Performant\LlmsTxt
 */

namespace Performant\LlmsTxt;

use Performant\LlmsTxt\Robots\Rules;

/**
 * Where robots.txt is asked for, how the answer is read, and the fix texts. LiveCheck makes the request and stores.
 */
final class RobotsCheck {

	private const BEGIN = '# begin performant llms.txt';
	private const END   = '# end performant llms.txt';

	/**
	 * `<scheme>://<host>[:<port>]/robots.txt` at the root of the home URL's host.
	 */
	public static function url(): string {
		$home = (array) wp_parse_url( home_url() );
		$port = isset( $home['port'] ) ? ':' . $home['port'] : '';
		return ( $home['scheme'] ?? 'http' ) . '://' . ( $home['host'] ?? '' ) . $port . '/robots.txt';
	}

	/**
	 * First match wins (SPEC F6, lines 3 to 7).
	 *
	 * @param array<string,mixed>|\WP_Error $response The answer.
	 * @return array{0:string,1:string} State and detail.
	 */
	public static function classify( $response ): array {
		if ( is_wp_error( $response ) ) {
			return array( 'failed', $response->get_error_message() );
		}
		$code = (int) wp_remote_retrieve_response_code( $response );
		if ( 401 === $code || 407 === $code ) {
			return array( 'failed', (string) $code );
		}
		if ( 200 === $code ) {
			$outside = self::outside_tokens( (string) wp_remote_retrieve_body( $response ) );
			if ( null !== $outside ) {
				return array( 'live', implode( ', ', $outside ) );
			}
		}
		$path = (string) wp_parse_url( home_url(), PHP_URL_PATH );
		if ( '' !== trim( $path, '/' ) ) {
			return array( 'not_root', self::url() );
		}
		$file = LiveCheck::file_in_way( 'robots.txt' );
		if ( $file ) {
			return array( 'file', $file['path'] );
		}
		return array( 'missing', (string) $code );
	}

	/**
	 * Null when our block is not complete in the text; otherwise the ticked tokens that also have a
	 * `User-agent:` line outside the block. Field names and tokens ignore letter case (RFC 9309).
	 *
	 * @param string $body The robots.txt text.
	 * @return string[]|null
	 */
	private static function outside_tokens( string $body ): ?array {
		$tokens = array();
		foreach ( Rules::keys() as $key ) {
			$tokens[ strtolower( Bots::LIST[ $key ]['token'] ) ] = Bots::LIST[ $key ]['token'];
		}
		$lines  = array_map( 'trim', explode( "\n", str_replace( "\r\n", "\n", $body ) ) );
		$inside = array();
		$other  = array();
		$state  = 'before';
		$denied = false;
		foreach ( $lines as $line ) {
			$lower = strtolower( $line );
			if ( 'before' === $state && self::BEGIN === $lower ) {
				$state = 'in';
				continue;
			}
			if ( 'in' === $state && self::END === $lower ) {
				$state = 'after';
				continue;
			}
			$agent = preg_match( '/^user-agent\s*:\s*(.*)$/i', $line, $m ) ? strtolower( trim( $m[1] ) ) : null;
			if ( null === $agent || ! isset( $tokens[ $agent ] ) ) {
				$denied = $denied || ( 'in' === $state && 'Disallow: /' === $line );
				continue;
			}
			if ( 'in' === $state ) {
				$inside[ $agent ] = true;
			} else {
				$other[ $agent ] = true;
			}
		}
		if ( 'after' !== $state || ! $denied || count( $inside ) !== count( $tokens ) ) {
			return null;
		}
		return array_values( array_intersect_key( $tokens, $other ) );
	}

	/**
	 * The fix of a robots.txt state; the block itself comes beside it.
	 *
	 * @param string $state  live, not_root, file or missing.
	 * @param string $detail The stored detail.
	 */
	public static function fix( string $state, string $detail ): string {
		switch ( $state ) {
			case 'live':
				/* translators: %s: the bot tokens, comma-separated. */
				return '' === $detail ? '' : sprintf( __( 'robots.txt also has rules for %s from somewhere else. Crawlers combine both.', 'performant-llms-txt' ), $detail );
			case 'not_root':
				/* translators: %s: the address of robots.txt at the root. */
				return sprintf( __( 'Crawlers read robots.txt only at %s, which this WordPress does not answer. Add these lines there:', 'performant-llms-txt' ), $detail );
			case 'file':
				return __( "The web server answers with that file, so WordPress's robots.txt is never used. Add these lines to it:", 'performant-llms-txt' );
			case 'missing':
				return __( 'Another plugin or the server makes robots.txt and leaves these rules out. Add these lines there:', 'performant-llms-txt' );
		}
		return '';
	}
}
