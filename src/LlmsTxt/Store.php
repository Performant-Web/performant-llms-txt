<?php
/**
 * The stored llms.txt, its counts and its flags (SPEC F2, §9).
 *
 * @package Performant\LlmsTxt
 */

namespace Performant\LlmsTxt\LlmsTxt;

use Performant\LlmsTxt\Core\State;

/**
 * Keeps the finished file in `perfllms_file` and the stale flag and last error in `perfllms_state`.
 */
final class Store {

	public const OPTION = 'perfllms_file';

	/**
	 * The stored record, or null when there is none.
	 *
	 * @return array<string,mixed>|null
	 */
	public static function get(): ?array {
		$record = get_option( self::OPTION, null );
		return is_array( $record ) ? $record : null;
	}

	/**
	 * Replace the stored file with a new build. The file is not held.
	 *
	 * @param array<string,mixed> $record Keys built, types, total, capped, copies and body.
	 */
	public static function replace( array $record ): void {
		$keys   = array( 'built', 'types', 'total', 'capped', 'copies' );
		$stored = array(
			'body'   => (string) ( $record['body'] ?? '' ),
			'built'  => (int) ( $record['built'] ?? time() ),
			'types'  => (array) ( $record['types'] ?? array() ),
			'total'  => (int) ( $record['total'] ?? 0 ),
			'capped' => (bool) ( $record['capped'] ?? false ),
			'copies' => (bool) ( $record['copies'] ?? false ),
			'held'   => false,
		);
		update_option( self::OPTION, $stored, false );
		do_action( 'perfllms_built', array_intersect_key( $stored, array_flip( $keys ) ) ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals
	}

	/**
	 * Hold the stored file: it is not served until the next build replaces it (SPEC F3). Changes nothing else.
	 */
	public static function hold(): void {
		$record = self::get();
		if ( null === $record || ! empty( $record['held'] ) ) {
			return;
		}
		$record['held'] = true;
		update_option( self::OPTION, $record, false );
	}

	/**
	 * Whether the file is flagged out of date.
	 */
	public static function is_stale(): bool {
		return (bool) State::value( 'stale', false );
	}

	/**
	 * Flag the file out of date. Writes only when not already flagged.
	 */
	public static function flag_stale(): void {
		if ( ! self::is_stale() ) {
			State::update( array( 'stale' => true ) );
		}
	}

	/**
	 * Clear the out-of-date flag.
	 */
	public static function clear_stale(): void {
		State::update( array( 'stale' => false ) );
	}

	/**
	 * The last build error, or an empty string.
	 */
	public static function error(): string {
		return (string) State::value( 'build_error', '' );
	}

	/**
	 * Record a build error.
	 *
	 * @param string $error The message.
	 */
	public static function set_error( string $error ): void {
		State::update( array( 'build_error' => $error ) );
	}

	/**
	 * Clear the build error.
	 */
	public static function clear_error(): void {
		State::update( array( 'build_error' => '' ) );
	}
}
