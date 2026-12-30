<?php
/**
 * Term archives and the posts page in llms.txt (SPEC F13).
 *
 * @package Performant\LlmsTxt
 */

namespace Performant\LlmsTxt;

use Performant\LlmsTxt\Core\Settings;
use Performant\LlmsTxt\LlmsTxt\Builder;
use WP_Error;
use WP_Post;
use WP_Term;

/**
 * The stored setting, the choice of terms and the entries of the `## Archives` section.
 */
final class Archives {

	public const MAX_PER_TAXONOMY = 200;

	/**
	 * The defaults.
	 *
	 * @return array{on:bool,taxonomies:string[],per_taxonomy:int,posts_page:bool}
	 */
	public static function defaults(): array {
		return array(
			'on'           => false,
			'taxonomies'   => array(),
			'per_taxonomy' => 50,
			'posts_page'   => false,
		);
	}

	/**
	 * The stored setting, defaults filled in.
	 *
	 * @return array{on:bool,taxonomies:string[],per_taxonomy:int,posts_page:bool}
	 */
	public static function get(): array {
		/**
		 * The validator keeps the stored value in this shape.
		 *
		 * @var array{on:bool,taxonomies:string[],per_taxonomy:int,posts_page:bool} $value
		 */
		$value = Settings::value( 'archives' );
		return $value;
	}

	/**
	 * Check the given value: a settings validator. Taxonomy names are checked against the registry only when saving (see Rest).
	 *
	 * @param mixed $raw The stored or given value.
	 * @return array{on:bool,taxonomies:string[],per_taxonomy:int,posts_page:bool}|WP_Error
	 */
	public static function sanitize( $raw ) {
		$message = __( 'The archives setting is not valid.', 'performant-llms-txt' );
		if ( ! is_array( $raw ) ) {
			return self::invalid( $message );
		}
		$value = array_merge( self::defaults(), $raw );
		if ( ! is_bool( $value['on'] ) || ! is_bool( $value['posts_page'] ) || ! is_array( $value['taxonomies'] ) ) {
			return self::invalid( $message );
		}
		foreach ( $value['taxonomies'] as $name ) {
			if ( ! is_string( $name ) || '' === $name ) {
				return self::invalid( $message );
			}
		}
		$per = $value['per_taxonomy'];
		if ( ! is_int( $per ) || $per < 1 || $per > self::MAX_PER_TAXONOMY ) {
			return self::invalid( __( 'Terms per taxonomy must be between 1 and 200.', 'performant-llms-txt' ) );
		}
		return array(
			'on'           => $value['on'],
			'taxonomies'   => array_values( array_unique( $value['taxonomies'] ) ),
			'per_taxonomy' => $per,
			'posts_page'   => $value['posts_page'],
		);
	}

	/**
	 * The first name that is not a public taxonomy, or null.
	 *
	 * @param string[] $names Taxonomy names.
	 */
	public static function not_public( array $names ): ?string {
		foreach ( $names as $name ) {
			$object = taxonomy_exists( $name ) ? get_taxonomy( $name ) : false;
			if ( ! $object || ! $object->public ) {
				return $name;
			}
		}
		return null;
	}

	/**
	 * Public taxonomies the owner can pick: name to label. Post formats are not archives owners mean to list.
	 *
	 * @return array<string,string>
	 */
	public static function choices(): array {
		$choices = array();
		foreach ( get_taxonomies( array( 'public' => true ), 'objects' ) as $name => $object ) {
			if ( 'post_format' !== $name ) {
				$choices[ $name ] = (string) $object->labels->name;
			}
		}
		return $choices;
	}

	/**
	 * Taxonomies to list, ticked ones that still exist and are public, A to Z by name.
	 *
	 * @return string[]
	 */
	public static function taxonomies(): array {
		$names = array();
		foreach ( self::get()['taxonomies'] as $name ) {
			$object = taxonomy_exists( $name ) ? get_taxonomy( $name ) : false;
			if ( $object && $object->public ) {
				$names[] = $name;
			}
		}
		usort( $names, 'strcmp' );
		return $names;
	}

	/**
	 * Entries in order: the posts page, then each taxonomy's terms. At most `$room` of them.
	 *
	 * @param int $room Links the cap still allows.
	 * @return array{lines:string[],cut:bool}
	 */
	public static function lines( int $room ): array {
		$setting = self::get();
		$lines   = array();
		$cut     = false;
		$all     = array();
		if ( $setting['posts_page'] ) {
			$page = self::posts_page();
			if ( $page ) {
				$all[] = self::entry( $page );
			}
		}
		foreach ( self::taxonomies() as $taxonomy ) {
			foreach ( self::terms( $taxonomy, (int) $setting['per_taxonomy'] ) as $term ) {
				$all[] = self::entry( $term );
			}
		}
		foreach ( $all as $line ) {
			if ( null === $line ) {
				continue;
			}
			if ( count( $lines ) >= $room ) {
				$cut = true;
				break;
			}
			$lines[] = $line;
		}
		return array(
			'lines' => $lines,
			'cut'   => $cut,
		);
	}

	/**
	 * The page chosen to show the latest posts, when it is published.
	 */
	private static function posts_page(): ?WP_Post {
		$id   = (int) get_option( 'page_for_posts' );
		$page = $id > 0 ? get_post( $id ) : null;
		return ( $page && 'publish' === $page->post_status && '' === $page->post_password ) ? $page : null;
	}

	/**
	 * Terms with posts, most posts first then by name: one query for the taxonomy.
	 *
	 * @param string $taxonomy The taxonomy.
	 * @param int    $limit    Most terms.
	 * @return WP_Term[]
	 */
	private static function terms( string $taxonomy, int $limit ): array {
		global $wpdb;
		$ids = $wpdb->get_col( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->prepare(
				"SELECT tt.term_id FROM {$wpdb->term_taxonomy} tt INNER JOIN {$wpdb->terms} t ON t.term_id = tt.term_id WHERE tt.taxonomy = %s AND tt.count > 0 ORDER BY tt.count DESC, t.name ASC LIMIT %d", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$taxonomy,
				$limit
			)
		);
		$ids = array_map( 'intval', (array) $ids );
		if ( ! $ids ) {
			return array();
		}
		_prime_term_caches( $ids ); // Fills the cache so get_term() adds no query.
		$terms = array();
		foreach ( $ids as $id ) {
			$term = get_term( $id, $taxonomy );
			if ( $term instanceof WP_Term && ! SeoPlugins::term_noindex( $term ) && apply_filters( 'perfllms_is_listed_term', true, $term ) ) { // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals
				$terms[] = $term;
			}
		}
		return $terms;
	}

	/**
	 * One entry line, or null when a filter dropped it.
	 *
	 * @param WP_Term|WP_Post $item The term or the posts page.
	 */
	private static function entry( $item ): ?string {
		if ( $item instanceof WP_Post ) {
			$entry = array(
				'title' => $item->post_title,
				'url'   => (string) get_permalink( $item ),
				'note'  => '',
			);
		} else {
			$link  = get_term_link( $item );
			$entry = array(
				'title' => $item->name,
				'url'   => is_wp_error( $link ) ? '' : (string) $link,
				'note'  => $item->description,
			);
		}
		$entry['title'] = self::text( (string) $entry['title'] );
		$entry['note']  = self::text( (string) $entry['note'] );
		$entry          = apply_filters( 'perfllms_archive_entry', $entry, $item ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals
		if ( ! is_array( $entry ) || empty( $entry['url'] ) ) {
			return null;
		}
		return Builder::format( (string) ( $entry['title'] ?? '' ), (string) $entry['url'], (string) ( $entry['note'] ?? '' ) );
	}

	/**
	 * Tags removed, character references decoded, white space collapsed.
	 *
	 * @param string $text Raw text.
	 */
	private static function text( string $text ): string {
		return Builder::flat( html_entity_decode( wp_strip_all_tags( $text ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ) );
	}

	/**
	 * The validation error.
	 *
	 * @param string $message Plain-words message.
	 */
	private static function invalid( string $message ): WP_Error {
		return new WP_Error( 'perfllms_invalid', $message, array( 'status' => 400 ) );
	}
}
