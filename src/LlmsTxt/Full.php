<?php
/**
 * The text of llms-full.txt: the listed pages' copies in one file (SPEC F12).
 *
 * @package Performant\LlmsTxt
 */

namespace Performant\LlmsTxt\LlmsTxt;

use Performant\LlmsTxt\Listed;
use Performant\LlmsTxt\Markdown\Renderer;

/**
 * Builds the text in resumable steps. The state is plain arrays and strings, so a job can keep it between batches.
 */
final class Full {

	/** Most bytes of one page's part. */
	public const PAGE_BYTES = 65536;

	/** Most pages in one batch. */
	public const BATCH = 10;

	private const STOP_LINE = '(This copy stops here. The page is longer.)';

	/**
	 * The initial state, from the finished entry list.
	 *
	 * @param array<string,mixed> $build The Builder's finished state.
	 * @return array<string,mixed>
	 */
	public static function start( array $build ): array {
		$head = '# ' . $build['title'] . "\n\n";
		if ( '' !== (string) $build['summary'] ) {
			$head .= '> ' . $build['summary'] . "\n\n";
		}
		return array(
			'ids'    => array_values( array_map( 'intval', (array) ( $build['ids'] ?? array() ) ) ),
			'next'   => 0,
			'body'   => $head,
			'pages'  => 0,
			'max'    => max( 1, (int) apply_filters( 'perfllms_max_full_bytes', 1048576 ) ), // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals
			'capped' => false,
			'done'   => false,
		);
	}

	/**
	 * Add up to ten pages, or fewer when the deadline comes first.
	 *
	 * @param array<string,mixed> $state    State from start() or an earlier step().
	 * @param float               $deadline A microtime() float.
	 * @return array<string,mixed> The new state; `handled` is how many pages this step looked at.
	 */
	public static function step( array $state, float $deadline ): array {
		$handled = 0;
		while ( ! $state['done'] && $handled < self::BATCH && microtime( true ) < $deadline ) {
			if ( ! isset( $state['ids'][ $state['next'] ] ) ) {
				$state['done'] = true;
				break;
			}
			$part = self::part( (int) $state['ids'][ $state['next'] ] );
			++$state['next'];
			++$handled;
			if ( null === $part ) {
				continue;
			}
			if ( strlen( $state['body'] ) + strlen( $part ) > $state['max'] ) {
				$state['capped'] = true;
				$state['done']   = true;
				break;
			}
			$state['body'] .= $part;
			++$state['pages'];
		}
		if ( ! isset( $state['ids'][ $state['next'] ] ) ) {
			$state['done'] = true;
		}
		$state['handled'] = $handled;
		return $state;
	}

	/**
	 * The record for Store::replace_full().
	 *
	 * @param array<string,mixed> $state A finished state.
	 * @return array<string,mixed>
	 */
	public static function finish( array $state ): array {
		return array(
			'body'   => rtrim( (string) $state['body'] ) . "\n",
			'pages'  => (int) $state['pages'],
			'capped' => (bool) $state['capped'],
		);
	}

	/**
	 * One page's part, or null when the page is gone or no longer listed.
	 *
	 * @param int $id The post ID.
	 */
	private static function part( int $id ): ?string {
		$post = get_post( $id );
		if ( ! $post || ! Listed::is_listed( $post ) ) {
			return null;
		}
		$user    = get_current_user_id();
		$had     = array_key_exists( 'post', $GLOBALS );
		$current = $GLOBALS['post'] ?? null;
		try {
			$copy = Renderer::copy( $post );
		} finally {
			wp_set_current_user( $user );
			if ( $had ) {
				$GLOBALS['post'] = $current; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
			} else {
				$GLOBALS['post'] = null; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
			}
		}
		return "---\n\n" . self::limit( $copy ) . "\n";
	}

	/**
	 * A copy cut to the last whole line inside 64 KB, with the stop line.
	 *
	 * @param string $copy The copy.
	 */
	public static function limit( string $copy ): string {
		if ( strlen( $copy ) <= self::PAGE_BYTES ) {
			return $copy;
		}
		$room = self::PAGE_BYTES - strlen( "\n\n" . self::STOP_LINE . "\n" );
		$head = mb_strcut( $copy, 0, $room, 'UTF-8' );
		if ( "\n" !== substr( $copy, strlen( $head ), 1 ) ) {
			$last = strrpos( $head, "\n" );
			if ( false !== $last ) {
				$head = substr( $head, 0, $last );
			}
		}
		return rtrim( $head ) . "\n\n" . self::STOP_LINE . "\n";
	}
}
