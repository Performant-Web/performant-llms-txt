<?php
/**
 * What SEOPress and All in One SEO say about a post (SPEC F9, §15.7).
 *
 * @package Performant\LlmsTxt
 */

namespace Performant\LlmsTxt\SeoPlugins;

use WP_Post;
use WP_Term;

/**
 * Reads SEOPress's and AIOSEO's stored values; calls none of their code.
 */
final class Others {

	/**
	 * AIOSEO rows primed for a batch, by post ID; false when the post has none.
	 *
	 * @var array<int,\stdClass|false>
	 */
	private static $rows = array();

	/**
	 * Whether SEOPress is active.
	 */
	public static function seopress(): bool {
		return defined( 'SEOPRESS_VERSION' );
	}

	/**
	 * Whether All in One SEO is active.
	 */
	public static function aioseo(): bool {
		return defined( 'AIOSEO_VERSION' );
	}

	/**
	 * Reads the batch's AIOSEO rows in one query. Nothing runs when AIOSEO is inactive.
	 *
	 * @param int[] $ids Post IDs.
	 */
	public static function prime( array $ids ): void {
		self::$rows = array();
		$ids        = array_values( array_unique( array_filter( array_map( 'intval', $ids ) ) ) );
		if ( ! $ids || ! self::aioseo() ) {
			return;
		}
		self::$rows = array_fill_keys( $ids, false );
		foreach ( self::fetch( $ids ) as $row ) {
			self::$rows[ (int) $row->post_id ] = $row;
		}
	}

	/**
	 * Whether SEOPress or AIOSEO marks the post, or its post type, noindex.
	 *
	 * @param WP_Post $post The post.
	 */
	public static function noindex( WP_Post $post ): bool {
		return ( self::seopress() && self::seopress_noindex( $post ) ) || ( self::aioseo() && self::aioseo_noindex( $post ) );
	}

	/**
	 * Whether SEOPress or AIOSEO marks the term, or its whole taxonomy, noindex (F13, §15.9).
	 *
	 * @param WP_Term $term The term.
	 */
	public static function term_noindex( WP_Term $term ): bool {
		return ( self::seopress() && self::seopress_term_noindex( $term ) ) || ( self::aioseo() && self::aioseo_term_noindex( $term ) );
	}

	/**
	 * The post's own description: SEOPress's, then AIOSEO's; '' when none is usable.
	 *
	 * @param WP_Post $post The post.
	 */
	public static function description( WP_Post $post ): string {
		if ( self::seopress() ) {
			$value = get_post_meta( $post->ID, '_seopress_titles_desc', true );
			// %%variable%% would be built from the post's content (F2 step 4): not used.
			if ( is_string( $value ) && '' !== trim( $value ) && ! preg_match( '/%%/', $value ) ) {
				return $value;
			}
		}
		if ( self::aioseo() ) {
			$row   = self::row( $post->ID );
			$value = $row && is_string( $row->description ?? null ) ? $row->description : '';
			// AIOSEO's #tags are the same kind of variable.
			if ( '' !== trim( $value ) && ! preg_match( '/#[a-z_]+/', $value ) ) {
				return $value;
			}
		}
		return '';
	}

	/**
	 * Whether the plugin's post-type option has a shape we can read (no query of ours).
	 *
	 * @param string $plugin `seopress` or `aioseo`.
	 */
	public static function understood( string $plugin ): bool {
		if ( 'seopress' === $plugin ) {
			$option = get_option( 'seopress_titles_option_name', false );
			return false === $option || is_array( $option );
		}
		$option = get_option( 'aioseo_options_dynamic', false );
		return false === $option || ( is_string( $option ) && is_array( json_decode( $option, true ) ) );
	}

	/**
	 * SEOPress: post meta `yes`, else the type's setting.
	 *
	 * @param WP_Post $post The post.
	 */
	private static function seopress_noindex( WP_Post $post ): bool {
		if ( 'yes' === get_post_meta( $post->ID, '_seopress_robots_index', true ) ) {
			return true;
		}
		$option = get_option( 'seopress_titles_option_name' );
		$type   = is_array( $option ) ? ( $option['seopress_titles_single_titles'][ $post->post_type ] ?? null ) : null;
		return is_array( $type ) && ! empty( $type['noindex'] );
	}

	/**
	 * SEOPress: term meta `yes`, else the taxonomy's `noindex` in the titles option.
	 *
	 * @param WP_Term $term The term.
	 */
	private static function seopress_term_noindex( WP_Term $term ): bool {
		if ( 'yes' === get_term_meta( $term->term_id, '_seopress_robots_index', true ) ) {
			return true;
		}
		$option = get_option( 'seopress_titles_option_name' );
		$tax    = is_array( $option ) ? ( $option['seopress_titles_tax_titles'][ $term->taxonomy ] ?? null ) : null;
		return is_array( $tax ) && ! empty( $tax['noindex'] );
	}

	/**
	 * AIOSEO (free has no per-term store): the taxonomy's settings, hidden or robots meta noindex.
	 *
	 * @param WP_Term $term The term.
	 */
	private static function aioseo_term_noindex( WP_Term $term ): bool {
		$option = get_option( 'aioseo_options_dynamic' );
		$option = is_string( $option ) ? json_decode( $option, true ) : null;
		$tax    = is_array( $option ) ? ( $option['searchAppearance']['taxonomies'][ $term->taxonomy ] ?? null ) : null;
		if ( ! is_array( $tax ) ) {
			return false;
		}
		if ( isset( $tax['show'] ) && false === $tax['show'] ) {
			return true;
		}
		$meta = $tax['advanced']['robotsMeta'] ?? null;
		return is_array( $meta ) && empty( $meta['default'] ) && ! empty( $meta['noindex'] );
	}

	/**
	 * AIOSEO: the post's own row, else the type's robots meta.
	 *
	 * @param WP_Post $post The post.
	 */
	private static function aioseo_noindex( WP_Post $post ): bool {
		$row = self::row( $post->ID );
		if ( $row && ! (int) $row->robots_default && (int) $row->robots_noindex ) {
			return true;
		}
		if ( $row && ! (int) $row->robots_default ) {
			return false;
		}
		$option = get_option( 'aioseo_options_dynamic' );
		$option = is_string( $option ) ? json_decode( $option, true ) : null;
		$meta   = is_array( $option ) ? ( $option['searchAppearance']['postTypes'][ $post->post_type ]['advanced']['robotsMeta'] ?? null ) : null;
		return is_array( $meta ) && empty( $meta['default'] ) && ! empty( $meta['noindex'] );
	}

	/**
	 * The post's AIOSEO row: primed, else read now (one query).
	 *
	 * @param int $id Post ID.
	 * @return \stdClass|false
	 */
	private static function row( int $id ) {
		if ( array_key_exists( $id, self::$rows ) ) {
			return self::$rows[ $id ];
		}
		$found = self::fetch( array( $id ) );
		return $found ? $found[0] : false;
	}

	/**
	 * One query for the rows; a missing table gives none and no error.
	 *
	 * @param int[] $ids Post IDs.
	 * @return \stdClass[]
	 */
	private static function fetch( array $ids ): array {
		global $wpdb;
		$table  = $wpdb->prefix . 'aioseo_posts';
		$marks  = implode( ',', array_fill( 0, count( $ids ), '%d' ) );
		$quiet  = $wpdb->suppress_errors( true );
		$result = $wpdb->get_results( $wpdb->prepare( "SELECT post_id, robots_default, robots_noindex, description FROM `{$table}` WHERE post_id IN ({$marks})", $ids ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.DirectDatabaseQuery
		$wpdb->suppress_errors( $quiet );
		return is_array( $result ) ? $result : array();
	}
}
