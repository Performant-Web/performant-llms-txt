<?php
/**
 * The run-state store (CORE C2): one option, one JSON object.
 *
 * @package Performant\LlmsTxt
 */

namespace Performant\LlmsTxt\Core;

/**
 * Reads and writes `perfllms_state`: `stale`, `build_error`, `table_error` (later `trim_day`, `live`). Not autoloaded.
 */
final class State {

	public const OPTION = 'perfllms_state';

	/**
	 * The whole state.
	 *
	 * @return array<string,mixed>
	 */
	public static function get(): array {
		$raw = get_option( self::OPTION, '' );
		if ( ! is_string( $raw ) ) {
			return array();
		}
		$data = json_decode( $raw, true );
		return is_array( $data ) ? $data : array();
	}

	/**
	 * One key.
	 *
	 * @param string $key     State key.
	 * @param mixed  $fallback Returned when the key is not set.
	 * @return mixed
	 */
	public static function value( string $key, $fallback = null ) {
		$state = self::get();
		return array_key_exists( $key, $state ) ? $state[ $key ] : $fallback;
	}

	/**
	 * Merge top-level keys into the state. Writes only when something changed.
	 *
	 * @param array<string,mixed> $changes Keys to set.
	 */
	public static function update( array $changes ): void {
		$state = self::get();
		$next  = array_merge( $state, $changes );
		if ( $next === $state ) {
			return;
		}
		update_option( self::OPTION, wp_json_encode( $next ), false );
	}
}
