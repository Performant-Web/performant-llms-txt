<?php
/**
 * Hand-written sections and links to other sites in llms.txt (SPEC F11).
 *
 * @package Performant\LlmsTxt
 */

namespace Performant\LlmsTxt;

use Performant\LlmsTxt\Core\Settings;
use Performant\LlmsTxt\LlmsTxt\Builder;
use WP_Error;

/**
 * The stored sections (a list of heading and links) and their checks. Nothing here requests an address.
 */
final class Sections {

	public const MAX_SECTIONS = 5;
	public const MAX_LINKS    = 50;
	public const MAX_HEADING  = 100;
	public const MAX_TITLE    = 200;
	public const MAX_URL      = 2000;
	public const MAX_NOTE     = 300;

	/**
	 * The stored sections in the owner's order.
	 *
	 * @return array<int,array{heading:string,links:array<int,array{title:string,url:string,note:string}>}>
	 */
	public static function get(): array {
		return (array) Settings::value( 'sections' );
	}

	/**
	 * The blocks the build writes: sections with no link dropped, links cut to the room left under the cap.
	 *
	 * @param int $cap The link cap of the file.
	 * @return array{blocks:string[],links:int,cut:bool}
	 */
	public static function blocks( int $cap ): array {
		$blocks = array();
		$used   = 0;
		$cut    = false;
		foreach ( self::get() as $section ) {
			$lines = array();
			foreach ( $section['links'] as $link ) {
				if ( $used >= $cap ) {
					$cut = true;
					break;
				}
				$lines[] = Builder::format( $link['title'], $link['url'], $link['note'] );
				++$used;
			}
			if ( $lines ) {
				$blocks[] = '## ' . Builder::flat( $section['heading'] );
				$blocks[] = implode( "\n", $lines );
			}
		}
		return array(
			'blocks' => $blocks,
			'links'  => $used,
			'cut'    => $cut,
		);
	}

	/**
	 * Check the given value: a settings validator. A bad value is an error naming the field; nothing is cleaned silently except text.
	 *
	 * @param mixed $raw The stored or given value.
	 * @return array<int,array{heading:string,links:array<int,array{title:string,url:string,note:string}>}>|WP_Error
	 */
	public static function sanitize( $raw ) {
		if ( ! is_array( $raw ) ) {
			return self::invalid( __( 'The sections must be a list.', 'performant-llms-txt' ), 'sections' );
		}
		if ( count( $raw ) > self::MAX_SECTIONS ) {
			return self::invalid( __( 'Up to 5 sections.', 'performant-llms-txt' ), 'sections' );
		}
		$clean = array();
		foreach ( array_values( $raw ) as $i => $section ) {
			$row = self::section( $section, $i );
			if ( is_wp_error( $row ) ) {
				return $row;
			}
			$clean[] = $row;
		}
		return $clean;
	}

	/**
	 * One section.
	 *
	 * @param mixed $section The given section.
	 * @param int   $i       Its 0-based place.
	 * @return array{heading:string,links:array<int,array{title:string,url:string,note:string}>}|WP_Error
	 */
	private static function section( $section, int $i ) {
		$field = 'sections[' . $i . ']';
		$label = sprintf(
			/* translators: %d: section number. */
			__( 'Section %d', 'performant-llms-txt' ),
			$i + 1
		);
		if ( ! is_array( $section ) || ! is_string( $section['heading'] ?? '' ) || ! is_array( $section['links'] ?? array() ) ) {
			return self::invalid( $label . ': ' . __( 'this is not a section.', 'performant-llms-txt' ), $field );
		}
		$heading = self::clean( (string) ( $section['heading'] ?? '' ) );
		if ( '' === $heading ) {
			return self::invalid( $label . ': ' . __( 'the heading is empty.', 'performant-llms-txt' ), $field . '.heading' );
		}
		if ( mb_strlen( $heading ) > self::MAX_HEADING ) {
			return self::invalid( $label . ': ' . __( 'the heading can be 100 characters at most.', 'performant-llms-txt' ), $field . '.heading' );
		}
		$links = array_values( (array) ( $section['links'] ?? array() ) );
		if ( count( $links ) > self::MAX_LINKS ) {
			return self::invalid( $label . ': ' . __( 'up to 50 links.', 'performant-llms-txt' ), $field . '.links' );
		}
		$rows = array();
		foreach ( $links as $j => $link ) {
			$row = self::link( $link, $label, $field, $j );
			if ( is_wp_error( $row ) ) {
				return $row;
			}
			$rows[] = $row;
		}
		return array(
			'heading' => $heading,
			'links'   => $rows,
		);
	}

	/**
	 * One link.
	 *
	 * @param mixed  $link  The given link.
	 * @param string $label "Section n".
	 * @param string $field The section's field path.
	 * @param int    $j     The link's 0-based place.
	 * @return array{title:string,url:string,note:string}|WP_Error
	 */
	private static function link( $link, string $label, string $field, int $j ) {
		$field .= '.links[' . $j . ']';
		$label  = sprintf(
			/* translators: 1: "Section n", 2: link number. */
			__( '%1$s, link %2$d', 'performant-llms-txt' ),
			$label,
			$j + 1
		) . ': ';
		foreach ( array( 'title', 'url', 'note' ) as $key ) {
			if ( ! is_array( $link ) || ! is_string( $link[ $key ] ?? '' ) ) {
				return self::invalid( $label . __( 'this is not a link.', 'performant-llms-txt' ), $field );
			}
		}
		$title = self::clean( (string) ( $link['title'] ?? '' ) );
		$note  = self::clean( (string) ( $link['note'] ?? '' ) );
		$url   = trim( (string) ( $link['url'] ?? '' ) );
		if ( '' === $title ) {
			return self::invalid( $label . __( 'the title is empty.', 'performant-llms-txt' ), $field . '.title' );
		}
		if ( mb_strlen( $title ) > self::MAX_TITLE ) {
			return self::invalid( $label . __( 'the title can be 200 characters at most.', 'performant-llms-txt' ), $field . '.title' );
		}
		if ( mb_strlen( $note ) > self::MAX_NOTE ) {
			return self::invalid( $label . __( 'the note can be 300 characters at most.', 'performant-llms-txt' ), $field . '.note' );
		}
		$parts = wp_parse_url( $url );
		$ok    = is_array( $parts ) && in_array( $parts['scheme'] ?? '', array( 'http', 'https' ), true ) && ! empty( $parts['host'] );
		if ( ! $ok || strlen( $url ) > self::MAX_URL ) {
			return self::invalid( $label . __( 'the address must start with http:// or https:// and be 2,000 characters at most.', 'performant-llms-txt' ), $field . '.url' );
		}
		return array(
			'title' => $title,
			'url'   => esc_url_raw( $url ),
			'note'  => $note,
		);
	}

	/**
	 * Replace the whole list.
	 *
	 * @param mixed $sections The given list.
	 * @return array<int,mixed>|WP_Error The saved list.
	 */
	public static function save( $sections ) {
		$saved = Settings::update( array( 'sections' => $sections ) );
		return is_wp_error( $saved ) ? $saved : $saved['sections'];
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
	 * The validation error, with the field in its data.
	 *
	 * @param string $message Plain-words message.
	 * @param string $field   The field path.
	 */
	private static function invalid( string $message, string $field ): WP_Error {
		return new WP_Error(
			'perfllms_invalid',
			$message,
			array(
				'status' => 400,
				'field'  => $field,
			)
		);
	}
}
