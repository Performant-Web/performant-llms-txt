<?php
/**
 * What WooCommerce and LifterLMS say about a post (SPEC F14, §15.8).
 *
 * @package Performant\LlmsTxt
 */

namespace Performant\LlmsTxt;

use WP_Post;

/**
 * Reads WooCommerce's catalog visibility and LifterLMS's free-lesson flag from stored values; calls none of their code.
 */
final class Integrations {

	/**
	 * Whether WooCommerce is active.
	 */
	public static function woocommerce(): bool {
		return defined( 'WC_VERSION' );
	}

	/**
	 * Whether LifterLMS is active.
	 */
	public static function lifterlms(): bool {
		return defined( 'LLMS_PLUGIN_FILE' );
	}

	/**
	 * The active plugins this class reads: `woocommerce`, `lifterlms`.
	 *
	 * @return string[]
	 */
	public static function detected(): array {
		return array_values( array_filter( array( self::woocommerce() ? 'woocommerce' : '', self::lifterlms() ? 'lifterlms' : '' ) ) );
	}

	/**
	 * Whether what we read from the plugin is there (no query of ours).
	 *
	 * @param string $plugin `woocommerce` or `lifterlms`.
	 */
	public static function understood( string $plugin ): bool {
		if ( 'woocommerce' === $plugin ) {
			return taxonomy_exists( 'product_visibility' ) && post_type_exists( 'product' );
		}
		return post_type_exists( 'lesson' ) && post_type_exists( 'course' );
	}

	/**
	 * Reads the batch's terms or meta in one query per plugin; nothing runs when neither applies.
	 *
	 * @param string $type Post type of the batch.
	 * @param int[]  $ids  Post IDs.
	 */
	public static function prime( string $type, array $ids ): void {
		if ( ! $ids ) {
			return;
		}
		if ( 'product' === $type && self::woocommerce() && self::understood( 'woocommerce' ) ) {
			update_object_term_cache( $ids, 'product' );
		} elseif ( in_array( $type, array( 'course', 'lesson' ), true ) && self::lifterlms() ) {
			update_meta_cache( 'post', $ids );
		}
	}

	/**
	 * Whether the post is a product hidden from both the shop and search.
	 *
	 * @param WP_Post $post The post.
	 */
	public static function catalog_hidden( WP_Post $post ): bool {
		if ( 'product' !== $post->post_type || ! self::woocommerce() || ! self::understood( 'woocommerce' ) ) {
			return false;
		}
		$terms = get_the_terms( $post->ID, 'product_visibility' );
		if ( ! is_array( $terms ) ) {
			return false;
		}
		$slugs = wp_list_pluck( $terms, 'slug' );
		return in_array( 'exclude-from-catalog', $slugs, true ) && in_array( 'exclude-from-search', $slugs, true );
	}

	/**
	 * Whether the post is a lesson that is not free: a logged-out visitor may not open it.
	 *
	 * @param WP_Post $post The post.
	 */
	public static function restricted( WP_Post $post ): bool {
		if ( 'lesson' !== $post->post_type || ! self::lifterlms() || ! self::understood( 'lifterlms' ) ) {
			return false;
		}
		return 'yes' !== get_post_meta( $post->ID, '_llms_free_lesson', true );
	}
}
