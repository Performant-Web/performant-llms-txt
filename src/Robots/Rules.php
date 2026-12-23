<?php
/**
 * The AI bot block in robots.txt (SPEC F5).
 *
 * @package Performant\LlmsTxt
 */

namespace Performant\LlmsTxt\Robots;

use Performant\LlmsTxt\Bots;
use Performant\LlmsTxt\Core\Settings;

/**
 * Adds one `User-agent:` line per ticked bot and one `Disallow: /` to WordPress's robots.txt.
 */
final class Rules {

	public const PRIORITY = 99;

	/**
	 * Hook the robots_txt filter. It only runs on a robots.txt request, so pages pay nothing.
	 */
	public static function register(): void {
		add_filter( 'robots_txt', array( self::class, 'filter' ), self::PRIORITY, 2 );
	}

	/**
	 * The robots_txt filter.
	 *
	 * @param string $output The text so far.
	 * @param mixed  $is_public The site's "Discourage search engines" setting; it does not change what we add.
	 */
	public static function filter( $output, $is_public = '1' ): string {
		unset( $is_public );
		$output = (string) $output;
		$keys   = self::keys();
		if ( ! $keys ) {
			return $output;
		}
		return rtrim( $output, "\r\n" ) . "\n\n" . self::block( $keys );
	}

	/**
	 * The ticked keys that are on the list, in the list's order.
	 *
	 * @return string[]
	 */
	public static function keys(): array {
		$blocked = (array) Settings::value( 'blocked' );
		return array_values( array_intersect( Bots::keys(), $blocked ) );
	}

	/**
	 * The block for the given keys. Tokens come only from Bots::LIST (SPEC §13).
	 *
	 * @param string[] $keys Keys of the list, in its order.
	 */
	public static function block( array $keys ): string {
		$block = "# BEGIN Performant LLMs.txt\n";
		foreach ( $keys as $key ) {
			$block .= 'User-agent: ' . Bots::LIST[ $key ]['token'] . "\n";
		}
		return $block . "Disallow: /\n# END Performant LLMs.txt\n";
	}
}
