<?php
/**
 * The event log (CORE C6): build failures and other events, capped by age and count.
 *
 * @package Performant\LlmsTxt
 */

namespace Performant\LlmsTxt\Core;

/**
 * Records and reads `perfllms_events`: one JSON list, trimmed on every write. Not autoloaded.
 */
final class Events {

	public const OPTION = 'perfllms_events';

	private const MAX_ENTRIES   = 1000;
	private const RETENTION     = 30 * DAY_IN_SECONDS;
	private const MAX_MESSAGE   = 500;
	private const MAX_STRING    = 200;
	private const DEFAULT_LIMIT = 20;

	/**
	 * Log an event that went fine.
	 *
	 * @param string               $type Short name, e.g. `build`.
	 * @param array<string,scalar> $data Scalar details; arrays and objects are dropped.
	 */
	public static function record( string $type, array $data = array() ): void {
		self::append( $type, 'ok', '', $data );
	}

	/**
	 * Log a failure.
	 *
	 * @param string               $type    Short name, e.g. `build`.
	 * @param string               $message Plain-words message; cut to 500 characters.
	 * @param array<string,scalar> $data    Scalar details; arrays and objects are dropped.
	 */
	public static function failure( string $type, string $message, array $data = array() ): void {
		self::append( $type, 'failure', $message, $data );
	}

	/**
	 * The latest entries, newest first by time, then by the order they were written.
	 *
	 * @param int $limit How many to return.
	 * @return array<int,array<string,mixed>>
	 */
	public static function recent( int $limit = self::DEFAULT_LIMIT ): array {
		$indexed = array();
		foreach ( self::stored() as $position => $entry ) {
			$indexed[] = array( $entry, $position );
		}
		usort(
			$indexed,
			static function ( array $a, array $b ): int {
				$by_time = strcmp( (string) $b[0]['time'], (string) $a[0]['time'] );
				return 0 !== $by_time ? $by_time : $b[1] <=> $a[1];
			}
		);
		return array_slice( array_column( $indexed, 0 ), 0, max( 0, $limit ) );
	}

	/**
	 * Add one entry, drop what is too old or over the cap, and save.
	 *
	 * @param string               $type    Event type.
	 * @param string               $result  `ok` or `failure`.
	 * @param string               $message Message, cut to 500 characters.
	 * @param array<string,scalar> $data    Details.
	 */
	private static function append( string $type, string $result, string $message, array $data ): void {
		$entries   = self::stored();
		$entries[] = array(
			'time'    => gmdate( 'Y-m-d\TH:i:s\Z' ),
			'type'    => self::cut( $type, self::MAX_STRING ),
			'result'  => $result,
			'message' => self::cut( $message, self::MAX_MESSAGE ),
			'data'    => self::scalars( $data ),
		);
		// ISO 8601 UTC strings sort as text, so no date parsing is needed here.
		$cutoff = gmdate( 'Y-m-d\TH:i:s\Z', time() - self::RETENTION );

		$entries = array_values( array_filter( $entries, static fn( array $e ): bool => strcmp( (string) $e['time'], $cutoff ) >= 0 ) );
		$entries = array_slice( $entries, -self::MAX_ENTRIES );
		update_option( self::OPTION, wp_json_encode( $entries ), false );
	}

	/**
	 * The stored list, or an empty list when missing or not a JSON list of entries.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	private static function stored(): array {
		$raw = get_option( self::OPTION, '' );
		if ( ! is_string( $raw ) ) {
			return array();
		}
		$data = json_decode( $raw, true );
		return is_array( $data ) ? array_values( array_filter( $data, 'is_array' ) ) : array();
	}

	/**
	 * Keep scalar values only, strings cut to 200 characters.
	 *
	 * @param array<mixed> $data Details as given.
	 * @return array<string,scalar>
	 */
	private static function scalars( array $data ): array {
		$clean = array();
		foreach ( $data as $key => $value ) {
			if ( is_string( $value ) ) {
				$clean[ (string) $key ] = self::cut( $value, self::MAX_STRING );
			} elseif ( is_int( $value ) || is_float( $value ) || is_bool( $value ) ) {
				$clean[ (string) $key ] = $value;
			}
		}
		return $clean;
	}

	/**
	 * A string cut to the given number of characters.
	 *
	 * @param string $text Text to cut.
	 * @param int    $max  Longest allowed length, in characters.
	 */
	private static function cut( string $text, int $max ): string {
		return mb_substr( $text, 0, $max );
	}
}
