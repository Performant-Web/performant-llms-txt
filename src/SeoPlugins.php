<?php
/**
 * What SEO plugins say about a post (SPEC F1, §15.2).
 *
 * @package Performant\LlmsTxt
 */

namespace Performant\LlmsTxt;

use Performant\LlmsTxt\SeoPlugins\Others;
use WP_Post;
use WP_Term;

/**
 * Reads Yoast SEO's and Rank Math's stored values; calls none of their code.
 */
final class SeoPlugins {

	/**
	 * The active plugins' keys in order (`yoast`, `rankmath`, `seopress`, `aioseo`) joined by `, `, or `none`.
	 */
	public static function detected(): string {
		$keys = array();
		foreach ( array(
			'yoast'    => self::yoast(),
			'rankmath' => self::rankmath(),
			'seopress' => Others::seopress(),
			'aioseo'   => Others::aioseo(),
		) as $key => $active ) {
			if ( $active ) {
				$keys[] = $key;
			}
		}
		return $keys ? implode( ', ', $keys ) : 'none';
	}

	/**
	 * Whether an active SEO plugin marks the post, or its post type, noindex.
	 *
	 * @param WP_Post $post The post.
	 */
	public static function noindex( WP_Post $post ): bool {
		return ( self::yoast() && self::yoast_noindex( $post ) ) || ( self::rankmath() && self::rankmath_noindex( $post ) ) || Others::noindex( $post );
	}

	/**
	 * Whether an active SEO plugin marks the term, or its taxonomy, noindex (F13, §15.9).
	 *
	 * @param WP_Term $term The term.
	 */
	public static function term_noindex( WP_Term $term ): bool {
		return ( self::yoast() && self::yoast_term_noindex( $term ) ) || ( self::rankmath() && self::rankmath_term_noindex( $term ) ) || Others::term_noindex( $term );
	}

	/**
	 * The post's own stored description: Yoast's, Rank Math's, SEOPress's, then AIOSEO's.
	 *
	 * @param WP_Post $post The post.
	 */
	public static function description( WP_Post $post ): string {
		$keys = array();
		if ( self::yoast() ) {
			$keys[] = array( '_yoast_wpseo_metadesc', '/%%/' );
		}
		if ( self::rankmath() ) {
			// Rank Math's variables are %name%; a lone % in a hand-written description is plain text.
			$keys[] = array( 'rank_math_description', '/%[A-Za-z0-9_]+%/' );
		}
		foreach ( $keys as $key ) {
			$value = get_post_meta( $post->ID, $key[0], true );
			// A replacement variable would be built from the post's content (F2 step 4): not used.
			if ( is_string( $value ) && '' !== trim( $value ) && ! preg_match( $key[1], $value ) ) {
				return $value;
			}
		}
		return Others::description( $post );
	}

	/**
	 * Whether Yoast SEO is active.
	 */
	private static function yoast(): bool {
		return defined( 'WPSEO_VERSION' );
	}

	/**
	 * Whether Rank Math is active.
	 */
	private static function rankmath(): bool {
		return defined( 'RANK_MATH_VERSION' );
	}

	/**
	 * Yoast: post meta 1 is noindex, 2 is indexed, otherwise the type's setting.
	 *
	 * @param WP_Post $post The post.
	 */
	private static function yoast_noindex( WP_Post $post ): bool {
		$meta = get_post_meta( $post->ID, '_yoast_wpseo_meta-robots-noindex', true );
		if ( '1' === (string) $meta ) {
			return true;
		}
		if ( '2' === (string) $meta ) {
			return false;
		}
		$titles = get_option( 'wpseo_titles' );
		return is_array( $titles ) && ! empty( $titles[ 'noindex-' . $post->post_type ] );
	}

	/**
	 * Rank Math: the post's robots array, else the type's, else the global one.
	 *
	 * @param WP_Post $post The post.
	 */
	private static function rankmath_noindex( WP_Post $post ): bool {
		$robots = get_post_meta( $post->ID, 'rank_math_robots', true );
		if ( is_array( $robots ) && $robots ) {
			return in_array( 'noindex', $robots, true );
		}
		$options = get_option( 'rank-math-options-titles' );
		if ( ! is_array( $options ) ) {
			return false;
		}
		$type = $post->post_type;
		if ( isset( $options[ "pt_{$type}_custom_robots" ] ) && 'on' === $options[ "pt_{$type}_custom_robots" ] ) {
			return self::has_noindex( $options[ "pt_{$type}_robots" ] ?? null );
		}
		return self::has_noindex( $options['robots_global'] ?? null );
	}

	/**
	 * Yoast: the term's `wpseo_noindex` (`noindex` or `index`), else the taxonomy's `noindex-tax-` setting.
	 *
	 * @param WP_Term $term The term.
	 */
	private static function yoast_term_noindex( WP_Term $term ): bool {
		$meta  = get_option( 'wpseo_taxonomy_meta' );
		$value = is_array( $meta ) && is_array( $meta[ $term->taxonomy ] ?? null ) ? ( $meta[ $term->taxonomy ][ $term->term_id ] ?? null ) : null;
		$value = is_array( $value ) ? ( $value['wpseo_noindex'] ?? 'default' ) : 'default';
		if ( 'noindex' === $value ) {
			return true;
		}
		if ( 'index' === $value ) {
			return false;
		}
		$titles = get_option( 'wpseo_titles' );
		return is_array( $titles ) && ! empty( $titles[ 'noindex-tax-' . $term->taxonomy ] );
	}

	/**
	 * Rank Math: the term's robots array if it has one, else the taxonomy's when custom robots is on.
	 *
	 * @param WP_Term $term The term.
	 */
	private static function rankmath_term_noindex( WP_Term $term ): bool {
		$robots = get_term_meta( $term->term_id, 'rank_math_robots', true );
		if ( is_array( $robots ) && $robots ) {
			return in_array( 'noindex', $robots, true );
		}
		$options = get_option( 'rank-math-options-titles' );
		$tax     = $term->taxonomy;
		if ( is_array( $options ) && isset( $options[ "tax_{$tax}_custom_robots" ] ) && 'on' === $options[ "tax_{$tax}_custom_robots" ] ) {
			return self::has_noindex( $options[ "tax_{$tax}_robots" ] ?? null );
		}
		return false;
	}

	/**
	 * Whether a stored list holds `noindex`; anything but an array does not.
	 *
	 * @param mixed $stored Stored value.
	 */
	private static function has_noindex( $stored ): bool {
		return is_array( $stored ) && in_array( 'noindex', $stored, true );
	}
}
