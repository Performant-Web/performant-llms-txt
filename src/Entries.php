<?php
/**
 * Own titles and notes for pages in llms.txt (SPEC F10).
 *
 * @package Performant\LlmsTxt
 */

namespace Performant\LlmsTxt;

use Performant\LlmsTxt\Core\Settings;
use WP_Error;
use WP_Post;

/**
 * The stored overrides (post ID => title and note) and their checks.
 */
final class Entries {

	public const MAX       = 500;
	public const MAX_NOTE  = 300;
	public const MAX_TITLE = 200;

	/**
	 * The overrides in saved order.
	 *
	 * @return array<int,array{title:string,note:string}>
	 */
	public static function get(): array {
		return (array) Settings::value( 'entries' );
	}

	/**
	 * The override for a post: empty strings when none.
	 *
	 * @param WP_Post $post The post.
	 * @return array{title:string,note:string}
	 */
	public static function override( WP_Post $post ): array {
		return self::cached()[ (int) $post->ID ] ?? array(
			'title' => '',
			'note'  => '',
		);
	}

	/**
	 * The list for the build loop: validated again only when the stored option changed.
	 *
	 * @return array<int,array{title:string,note:string}>
	 */
	private static function cached(): array {
		static $raw    = null;
		static $cached = array();
		$now           = get_option( Settings::OPTION, '' );
		if ( $now !== $raw ) {
			$raw    = $now;
			$cached = self::get();
		}
		return $cached;
	}

	/**
	 * Check the stored value: a settings validator. Values are cleaned; a bad shape is an error.
	 *
	 * @param mixed $raw The stored or given value.
	 * @return array<int,array{title:string,note:string}>|WP_Error
	 */
	public static function sanitize( $raw ) {
		if ( ! is_array( $raw ) || count( $raw ) > self::MAX ) {
			return self::invalid( __( 'The titles and notes must be a list of up to 500 pages.', 'performant-llms-txt' ) );
		}
		$clean = array();
		foreach ( $raw as $id => $row ) {
			if ( ! is_array( $row ) || (int) $id < 1 || ! is_string( $row['title'] ?? '' ) || ! is_string( $row['note'] ?? '' ) ) {
				return self::invalid( __( 'The titles and notes must be a list of up to 500 pages.', 'performant-llms-txt' ) );
			}
			$clean[ (int) $id ] = array(
				'title' => self::clean( (string) ( $row['title'] ?? '' ) ),
				'note'  => self::clean( (string) ( $row['note'] ?? '' ) ),
			);
		}
		return $clean;
	}

	/**
	 * Store a title and note for a page; an ID already on the list is replaced.
	 *
	 * @param string $page  An address or ID.
	 * @param string $title The title.
	 * @param string $note  The note.
	 * @return array<int,array{title:string,note:string}>|WP_Error The list.
	 */
	public static function save( string $page, string $title, string $note ) {
		$post = Listed::find( $page );
		if ( ! $post ) {
			return new WP_Error( 'perfllms_not_found', __( 'No page was found for that address or ID.', 'performant-llms-txt' ), array( 'status' => 400 ) );
		}
		$title = self::clean( $title );
		$note  = self::clean( $note );
		$error = self::check( $title, $note );
		if ( $error ) {
			return $error;
		}
		$list = self::get();
		$id   = (int) $post->ID;
		if ( ! isset( $list[ $id ] ) && count( $list ) >= self::MAX ) {
			return new WP_Error( 'perfllms_entries_full', __( 'The list holds 500 pages, the most it can. Remove one first, or use the `perfllms_entry` filter.', 'performant-llms-txt' ), array( 'status' => 409 ) );
		}
		$list[ $id ] = compact( 'title', 'note' );
		return self::store( $list );
	}

	/**
	 * Take a page's override away.
	 *
	 * @param int $id Post ID.
	 * @return array<int,array{title:string,note:string}>|WP_Error The list.
	 */
	public static function remove( int $id ) {
		$list = self::get();
		if ( ! isset( $list[ $id ] ) ) {
			return new WP_Error( 'perfllms_no_entry', __( 'This page has no changed title or note.', 'performant-llms-txt' ), array( 'status' => 404 ) );
		}
		unset( $list[ $id ] );
		return self::store( $list );
	}

	/**
	 * Drop the override of a post deleted for good.
	 *
	 * @param int $id Post ID.
	 */
	public static function forget( int $id ): void {
		if ( isset( self::get()[ $id ] ) ) {
			self::remove( $id );
		}
	}

	/**
	 * The error for a title or note that is too long or both empty, or null.
	 *
	 * @param string $title Cleaned title.
	 * @param string $note  Cleaned note.
	 */
	private static function check( string $title, string $note ): ?WP_Error {
		if ( mb_strlen( $title ) > self::MAX_TITLE ) {
			return self::invalid( __( 'The title can be 200 characters at most.', 'performant-llms-txt' ) );
		}
		if ( mb_strlen( $note ) > self::MAX_NOTE ) {
			return self::invalid( __( 'The note can be 300 characters at most.', 'performant-llms-txt' ) );
		}
		if ( '' === $title && '' === $note ) {
			return self::invalid( __( 'Give a title, a note, or both.', 'performant-llms-txt' ) );
		}
		return null;
	}

	/**
	 * Store the list.
	 *
	 * @param array<int,array{title:string,note:string}> $rows The list.
	 * @return array<int,array{title:string,note:string}>|WP_Error
	 */
	private static function store( array $rows ) {
		$saved = Settings::update( array( 'entries' => $rows ) );
		return is_wp_error( $saved ) ? $saved : $saved['entries'];
	}

	/**
	 * Tags removed, character references decoded, white space collapsed.
	 *
	 * @param string $text Raw text.
	 */
	private static function clean( string $text ): string {
		$text = html_entity_decode( wp_strip_all_tags( $text ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
		return trim( (string) preg_replace( '/\s+/u', ' ', $text ) );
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
