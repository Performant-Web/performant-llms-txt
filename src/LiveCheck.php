<?php
/**
 * The stored live state of each feature (SPEC F6). The checks themselves come later.
 *
 * @package Performant\LlmsTxt
 */

namespace Performant\LlmsTxt;

use Performant\LlmsTxt\Core\State;

/**
 * Keeps `live` in `perfllms_state`: a map from llms, md and robots to state, detail and time.
 */
final class LiveCheck {

	public const FEATURES = array( 'llms', 'md', 'robots' );

	/**
	 * Set a feature's stored state to `unchecked`.
	 *
	 * @param string $feature llms, md or robots.
	 */
	public static function mark_unchecked( string $feature ): void {
		if ( ! in_array( $feature, self::FEATURES, true ) ) {
			return;
		}
		$live             = (array) State::value( 'live', array() );
		$live[ $feature ] = array(
			'state'  => 'unchecked',
			'detail' => '',
			'time'   => time(),
		);
		State::update( array( 'live' => $live ) );
	}

	/**
	 * A feature's stored state, or `unchecked` when none is stored.
	 *
	 * @param string $feature llms, md or robots.
	 * @return array{state:string,detail:string,time:int}
	 */
	public static function stored( string $feature ): array {
		$live = (array) State::value( 'live', array() );
		$one  = isset( $live[ $feature ] ) && is_array( $live[ $feature ] ) ? $live[ $feature ] : array();
		return array(
			'state'  => (string) ( $one['state'] ?? 'unchecked' ),
			'detail' => (string) ( $one['detail'] ?? '' ),
			'time'   => (int) ( $one['time'] ?? 0 ),
		);
	}
}
