<?php
/**
 * Makes a post's Markdown copy as a logged-out visitor sees the page (SPEC F4).
 *
 * @package Performant\LlmsTxt
 */

namespace Performant\LlmsTxt\Markdown;

use WP_Post;

/**
 * The copy: the title and source lines, then the converted content, cut at 512 KB of HTML.
 */
final class Renderer {

	/**
	 * Most bytes of HTML that are converted (SPEC §10).
	 */
	public const MAX_BYTES = 524288;

	/**
	 * The line that ends a cut copy.
	 */
	private const STOP_LINE = '(This copy stops here. The page is longer.)';

	/**
	 * The Markdown copy of a post.
	 *
	 * @param WP_Post $post The post.
	 */
	public static function copy( WP_Post $post ): string {
		// Whoever asks, the page is rendered as a visitor sees it, so content hidden from visitors stays hidden.
		wp_set_current_user( 0 );
		$GLOBALS['post'] = $post; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Plugins read the global post in the_content.
		setup_postdata( $post );

		$permalink = get_permalink( $post );
		$html      = (string) apply_filters( 'the_content', $post->post_content ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Core hook.
		$cut       = strlen( $html ) > self::MAX_BYTES;
		if ( $cut ) {
			$html = substr( $html, 0, self::MAX_BYTES );
		}

		$body = '# ' . self::title( $post, (string) $permalink ) . "\n\nSource: " . $permalink . "\n\n" . Converter::convert( $html, (string) $permalink );
		if ( $cut ) {
			$body = rtrim( $body ) . "\n\n" . self::STOP_LINE . "\n";
		}
		$body = rtrim( $body ) . "\n";

		return (string) apply_filters( 'perfllms_markdown', $body, $post );
	}

	/**
	 * The escaped title; an empty one is replaced by the permalink's path.
	 *
	 * @param WP_Post $post      The post.
	 * @param string  $permalink The permalink.
	 */
	private static function title( WP_Post $post, string $permalink ): string {
		$title = wp_strip_all_tags( html_entity_decode( $post->post_title, ENT_QUOTES, 'UTF-8' ) );
		if ( '' === trim( $title ) ) {
			$path  = wp_parse_url( $permalink, PHP_URL_PATH );
			$title = is_string( $path ) ? $path : $permalink;
		}
		return Converter::text( $title );
	}
}
