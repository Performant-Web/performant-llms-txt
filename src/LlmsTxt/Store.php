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

	public const OPTION      = 'perfllms_file';
	public const FULL_OPTION = 'perfllms_full_file';
	public const FULL_ON     = 'perfllms_full_on';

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
		$keys   = array( 'built', 'types', 'total', 'capped', 'copies', 'full', 'full_pages' );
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
		$info               = array_intersect_key( $stored, array_flip( $keys ) );
		$info['full']       = (bool) ( $record['full'] ?? false );
		$info['full_pages'] = (int) ( $record['full_pages'] ?? 0 );
		do_action( 'perfllms_built', $info ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals
	}

	/**
	 * The stored full text, or null. Never autoloaded; only the llms.txt tab and a request for llms-full.txt read it.
	 *
	 * @return array<string,mixed>|null
	 */
	public static function get_full(): ?array {
		$record = get_option( self::FULL_OPTION, null );
		return is_array( $record ) ? $record : null;
	}

	/**
	 * Replace the stored full text, written whole (SPEC F12).
	 *
	 * @param array<string,mixed> $record Keys body, pages, capped and the mode in `full`.
	 */
	public static function replace_full( array $record ): void {
		$capped = (bool) ( $record['capped'] ?? false );
		update_option(
			self::FULL_OPTION,
			array(
				'body'        => (string) ( $record['body'] ?? '' ),
				'full'        => (string) ( $record['full'] ?? 'preview' ),
				'full_built'  => time(),
				'full_count'  => (int) ( $record['pages'] ?? 0 ),
				'full_capped' => $capped,
				'full_held'   => false,
			),
			false
		);
		// The status header reads this one flag, so it never loads the text.
		State::update( array( 'full_capped' => $capped ) );
	}

	/**
	 * Hold the stored full text: it is not served until the next build replaces it (SPEC F12).
	 */
	public static function hold_full(): void {
		$record = self::get_full();
		if ( null === $record || ! empty( $record['full_held'] ) ) {
			return;
		}
		$record['full_held'] = true;
		update_option( self::FULL_OPTION, $record, false );
	}

	/**
	 * Whether llms-full.txt is published. One autoloaded flag, so a request for it costs no query when it is off.
	 */
	public static function full_on(): bool {
		return '1' === (string) get_option( self::FULL_ON );
	}

	/**
	 * Whether a file is published that the refresh must keep current: llms.txt or llms-full.txt.
	 */
	public static function publishing(): bool {
		return self::full_on() || '1' === (string) get_option( 'perfllms_llms_on' );
	}

	/**
	 * Delete the stored full text.
	 */
	public static function delete_full(): void {
		delete_option( self::FULL_OPTION );
		update_option( self::FULL_ON, '0', true );
		State::update( array( 'full_capped' => false ) );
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
