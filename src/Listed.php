<?php
/**
 * What is listed (SPEC F1): the reasons, the left-out list and the batch query.
 *
 * @package Performant\LlmsTxt
 */

namespace Performant\LlmsTxt;

use Performant\LlmsTxt\Core\Settings;
use Performant\LlmsTxt\SeoPlugins\Others;
use RuntimeException;
use WP_Error;
use WP_Post;

/**
 * Decides whether a post may appear in llms.txt or get a copy.
 */
final class Listed {

	private const BATCH_SIZE = 200;
	private const MAX_LEFT   = 1000;

	/**
	 * The first failing F1 reason for a post, or `listed`.
	 *
	 * @param WP_Post $post The post.
	 */
	public static function reason( WP_Post $post ): string {
		$object = get_post_type_object( $post->post_type );
		if ( ! in_array( $post->post_type, self::types(), true ) || ! $object || ! $object->public ) {
			return 'type';
		}
		if ( (int) get_option( 'page_for_posts' ) === (int) $post->ID ) {
			return 'posts_page';
		}
		if ( 'publish' !== $post->post_status ) {
			return 'status';
		}
		if ( '' !== (string) $post->post_password ) {
			return 'password';
		}
		if ( in_array( (int) $post->ID, self::left_out(), true ) ) {
			return 'left_out';
		}
		return self::passes_soft_lines( $post ) ? 'listed' : self::soft_reason( $post );
	}

	/**
	 * Whether the post is listed.
	 *
	 * @param WP_Post $post The post.
	 */
	public static function is_listed( WP_Post $post ): bool {
		return 'listed' === self::reason( $post );
	}

	/**
	 * The "Shown as" text of a reason.
	 *
	 * @param string $reason A reason from F1.
	 */
	public static function label( string $reason ): string {
		$labels = array(
			'not_found'  => __( 'No page found', 'performant-llms-txt' ),
			'type'       => __( 'Its post type is not chosen', 'performant-llms-txt' ),
			'posts_page' => __( 'The page that shows your latest posts', 'performant-llms-txt' ),
			'status'     => __( 'Not published', 'performant-llms-txt' ),
			'password'   => __( 'Password protected', 'performant-llms-txt' ),
			'left_out'   => __( 'Left out by you', 'performant-llms-txt' ),
			'noindex'    => __( 'Set to noindex in your SEO plugin', 'performant-llms-txt' ),
			'catalog'    => __( 'Hidden in your shop\'s catalog', 'performant-llms-txt' ),
			'restricted' => __( 'Restricted by LifterLMS', 'performant-llms-txt' ),
			'filter'     => __( 'Left out by a filter', 'performant-llms-txt' ),
			'listed'     => __( 'Listed', 'performant-llms-txt' ),
		);
		return $labels[ $reason ] ?? $reason;
	}

	/**
	 * Post types that can be chosen: public, not attachment. Name => plural label.
	 *
	 * @return array<string,string>
	 */
	public static function type_choices(): array {
		$choices = array();
		foreach ( get_post_types( array( 'public' => true ), 'objects' ) as $name => $object ) {
			if ( 'attachment' !== $name ) {
				$choices[ $name ] = $object->labels->name;
			}
		}
		ksort( $choices );
		return $choices;
	}

	/**
	 * Find a page by ID (digits) or address. Nothing is requested from the address.
	 *
	 * @param string $input An ID or an address.
	 */
	public static function find( string $input ): ?WP_Post {
		$input = trim( $input );
		if ( '' === $input ) {
			return null;
		}
		$id   = ctype_digit( $input ) ? (int) $input : (int) url_to_postid( $input );
		$post = $id > 0 ? get_post( $id ) : null;
		return $post instanceof WP_Post ? $post : null;
	}

	/**
	 * The reason for the page the owner names: `not_found` or an F1 reason.
	 *
	 * @param string $input An ID or an address.
	 */
	public static function explain( string $input ): string {
		$post = self::find( $input );
		return $post ? self::reason( $post ) : 'not_found';
	}

	/**
	 * Add a page to the left-out list.
	 *
	 * @param string $input An ID or an address.
	 * @return array{left_out:int[],changed:bool}|WP_Error
	 */
	public static function leave_out( string $input ) {
		$post = self::find( $input );
		if ( ! $post ) {
			return new WP_Error( 'perfllms_not_found', __( 'No page was found for that address or ID.', 'performant-llms-txt' ), array( 'status' => 400 ) );
		}
		$list = self::left_out();
		if ( in_array( (int) $post->ID, $list, true ) ) {
			return array(
				'left_out' => $list,
				'changed'  => false,
			);
		}
		if ( count( $list ) >= self::MAX_LEFT ) {
			return new WP_Error( 'perfllms_left_out_full', __( 'The list holds 1,000 pages, the most it can. Put one back first, or use the `perfllms_is_listed` filter.', 'performant-llms-txt' ), array( 'status' => 409 ) );
		}
		$list[] = (int) $post->ID;
		return self::save( $list );
	}

	/**
	 * Take a page off the left-out list.
	 *
	 * @param int $id Post ID.
	 * @return array{left_out:int[],changed:bool}|WP_Error
	 */
	public static function put_back( int $id ) {
		$list = self::left_out();
		if ( ! in_array( $id, $list, true ) ) {
			return new WP_Error( 'perfllms_not_left_out', __( 'That page is not on the left-out list.', 'performant-llms-txt' ), array( 'status' => 404 ) );
		}
		return self::save( array_values( array_diff( $list, array( $id ) ) ) );
	}

	/**
	 * Up to 200 listed posts of one type, newest modified first.
	 *
	 * @param string $type Post type.
	 * @param int    $page Page number from 1.
	 * @return array{posts:WP_Post[],more:bool}
	 * @throws RuntimeException On a database error.
	 */
	public static function batch( string $type, int $page ): array {
		$object = get_post_type_object( $type );
		if ( ! in_array( $type, self::types(), true ) || ! $object || ! $object->public ) {
			return array(
				'posts' => array(),
				'more'  => false,
			);
		}
		$offset = ( max( 1, $page ) - 1 ) * self::BATCH_SIZE;
		$rows   = self::query( array( $type ), self::BATCH_SIZE + 1, $offset );
		$more   = count( $rows ) > self::BATCH_SIZE;
		$rows   = array_slice( $rows, 0, self::BATCH_SIZE );
		if ( $rows && 'none' !== SeoPlugins::detected() ) {
			update_meta_cache( 'post', wp_list_pluck( $rows, 'ID' ) );
			Others::prime( wp_list_pluck( $rows, 'ID' ) );
		}
		if ( $rows ) {
			Integrations::prime( $type, wp_list_pluck( $rows, 'ID' ) );
		}
		$posts = self::soft_filter( $rows );
		return array(
			'posts' => $posts,
			'more'  => $more,
		);
	}

	/**
	 * The most recently modified listed post across the chosen types.
	 *
	 * @throws RuntimeException On a database error.
	 */
	public static function newest(): ?WP_Post {
		$types = array_values( array_filter( self::types(), 'is_post_type_viewable' ) );
		if ( ! $types ) {
			return null;
		}
		$posts = self::soft_filter( self::query( $types, self::BATCH_SIZE, 0 ) );
		return $posts ? $posts[0] : null;
	}

	/**
	 * Chosen post types.
	 *
	 * @return string[]
	 */
	private static function types(): array {
		return (array) Settings::value( 'types' );
	}

	/**
	 * The left-out IDs.
	 *
	 * @return int[]
	 */
	private static function left_out(): array {
		return array_map( 'intval', (array) Settings::value( 'left_out' ) );
	}

	/**
	 * Store the list.
	 *
	 * @param int[] $ids IDs.
	 * @return array{left_out:int[],changed:bool}|WP_Error
	 */
	private static function save( array $ids ) {
		$saved = Settings::update( array( 'left_out' => $ids ) );
		if ( is_wp_error( $saved ) ) {
			return $saved;
		}
		return array(
			'left_out' => $saved['left_out'],
			'changed'  => true,
		);
	}

	/**
	 * Whether the post passes the `noindex` and `filter` lines.
	 *
	 * @param WP_Post $post The post.
	 */
	private static function passes_soft_lines( WP_Post $post ): bool {
		return '' === self::soft_reason( $post );
	}

	/**
	 * The failing reason among lines 7 to 10, or an empty string.
	 *
	 * @param WP_Post $post The post.
	 */
	private static function soft_reason( WP_Post $post ): string {
		if ( SeoPlugins::noindex( $post ) ) {
			return 'noindex';
		}
		if ( Integrations::catalog_hidden( $post ) ) {
			return 'catalog';
		}
		if ( Integrations::restricted( $post ) ) {
			return 'restricted';
		}
		return apply_filters( 'perfllms_is_listed', true, $post ) ? '' : 'filter'; // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals
	}

	/**
	 * Keep the posts that pass the `noindex` and `filter` lines.
	 *
	 * @param WP_Post[] $posts Posts.
	 * @return WP_Post[]
	 */
	private static function soft_filter( array $posts ): array {
		return array_values( array_filter( $posts, array( self::class, 'passes_soft_lines' ) ) );
	}

	/**
	 * The one query: published, no password, not left out, not the posts page.
	 *
	 * @param string[] $types  Post types.
	 * @param int      $limit  Rows.
	 * @param int      $offset Rows to skip.
	 * @return WP_Post[]
	 * @throws RuntimeException On a database error.
	 */
	private static function query( array $types, int $limit, int $offset ): array {
		global $wpdb;
		$excluded = array_values( array_unique( array_filter( array_merge( self::left_out(), array( (int) get_option( 'page_for_posts' ) ) ) ) ) );
		$args     = $types;
		$sql      = "SELECT * FROM {$wpdb->posts} WHERE post_type IN (" . implode( ',', array_fill( 0, count( $types ), '%s' ) ) . ") AND post_status = 'publish' AND post_password = ''";
		if ( $excluded ) {
			$sql .= ' AND ID NOT IN (' . implode( ',', array_fill( 0, count( $excluded ), '%d' ) ) . ')';
			$args = array_merge( $args, $excluded );
		}
		$sql   .= ' ORDER BY post_modified_gmt DESC, ID DESC LIMIT %d OFFSET %d';
		$args[] = $limit;
		$args[] = $offset;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL, WordPress.DB.PreparedSQLPlaceholders
		$rows = $wpdb->get_results( $wpdb->prepare( $sql, $args ) );
		if ( '' !== $wpdb->last_error ) {
			throw new RuntimeException( $wpdb->last_error ); // phpcs:ignore WordPress.Security.EscapeOutput
		}
		return array_map(
			static function ( $row ) {
				$post     = new WP_Post( $row );
				$post->ID = (int) $post->ID;
				return $post;
			},
			(array) $rows
		);
	}
}
