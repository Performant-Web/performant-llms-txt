<?php
/**
 * What SEO plugins say about a post (SPEC F1, §15.2).
 *
 * @package Performant\LlmsTxt
 */

namespace Performant\LlmsTxt;

use WP_Post;

/**
 * A stub until milestone 5 reads Yoast SEO and Rank Math: nothing is noindex, no description.
 */
final class SeoPlugins {

	/**
	 * Whether an SEO plugin marks the post, or its post type, noindex.
	 *
	 * @param WP_Post $post The post.
	 */
	public static function noindex( WP_Post $post ): bool {
		unset( $post );
		return false;
	}

	/**
	 * The description an SEO plugin holds for the post.
	 *
	 * @param WP_Post $post The post.
	 */
	public static function description( WP_Post $post ): string {
		unset( $post );
		return '';
	}
}
