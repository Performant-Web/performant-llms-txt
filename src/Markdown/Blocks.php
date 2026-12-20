<?php
/**
 * Markdown text for SPEC F4: escaping, addresses, marks, and the block containers (lists, quotes, code, tables).
 *
 * @package Performant\LlmsTxt
 */

namespace Performant\LlmsTxt\Markdown;

use WP_Http;

/**
 * Pure string helpers for Converter: no state, the same text in gives the same Markdown out.
 *
 * @internal
 */
final class Blocks {

	/**
	 * Collapse white space to single spaces.
	 *
	 * @param string $text Text.
	 * @return string
	 */
	public static function collapse( string $text ): string {
		return (string) preg_replace( '/[ \t\n\r\f]+/', ' ', $text );
	}

	/**
	 * Backslash the characters that make Markdown, and a line's first character if it would start a block.
	 *
	 * @param string $text       Collapsed text.
	 * @param bool   $line_start Whether the text starts a line.
	 * @return string
	 */
	public static function escape( string $text, bool $line_start ): string {
		$text = (string) preg_replace( '/([\\\\`*_\[\]<])/', '\\\\$1', $text );
		if ( $line_start ) {
			$text = (string) preg_replace( '/^(\d+)\./', '$1\\\\.', $text );
			$text = (string) preg_replace( '/^([#>+\-])/', '\\\\$1', $text );
		}
		return $text;
	}

	/**
	 * The absolute, encoded address, or null when the scheme is not allowed.
	 *
	 * @param mixed    $value   The attribute value.
	 * @param string[] $schemes Allowed schemes.
	 * @param string   $base    The permalink that relative addresses are made absolute against.
	 * @return string|null
	 */
	public static function address( $value, array $schemes, string $base ): ?string {
		if ( ! is_string( $value ) ) {
			return null;
		}
		// Browsers ignore white space and control characters inside a scheme, so we do too.
		$check = preg_replace( '/[\x00-\x20\x7f]+/', '', $value );
		$url   = trim( $value, "\x00..\x20\x7f" );
		if ( null === $check || '' === $check ) {
			return null;
		}
		if ( 1 === preg_match( '/^([a-z][a-z0-9+.\-]*):/i', $check, $m ) ) {
			if ( ! in_array( strtolower( $m[1] ), $schemes, true ) ) {
				return null;
			}
		} else {
			$url = WP_Http::make_absolute_url( $url, $base );
		}
		return str_replace( array( ' ', ')' ), array( '%20', '%29' ), $url );
	}

	/**
	 * Wrap what a strong, em or a held; spaces at its edges stay outside the mark.
	 *
	 * @param string      $inner What was read since the mark opened.
	 * @param string      $key   strong, em or a.
	 * @param string|null $href  The link's address; null for a link without a usable one.
	 * @return string
	 */
	public static function mark( string $inner, string $key, ?string $href ): string {
		$core = trim( $inner, " \n" );
		if ( '' === $core ) {
			return '' === $inner ? '' : ' ';
		}
		$lead  = substr( $inner, 0, (int) strpos( $inner, $core ) );
		$trail = substr( $inner, strlen( $lead ) + strlen( $core ) );
		if ( 'a' === $key ) {
			$wrapped = null === $href ? $core : '[' . $core . '](' . $href . ')';
		} else {
			$wrapped = ( 'strong' === $key ? '**' : '*' ) . $core . ( 'strong' === $key ? '**' : '*' );
		}
		return $lead . $wrapped . $trail;
	}

	/**
	 * Inline code: single backticks, or double with a space inside each when the text has a backtick.
	 *
	 * @param string $text Decoded text; line breaks are already gone.
	 * @return string
	 */
	public static function code_span( string $text ): string {
		return false === strpos( $text, '`' ) ? '`' . $text . '`' : '`` ' . $text . ' ``';
	}

	/**
	 * A fenced code block: three backticks, or one more than the longest run inside the text.
	 *
	 * @param string $text Decoded text, as it is.
	 * @return string
	 */
	public static function fence( string $text ): string {
		$longest = 0;
		if ( preg_match_all( '/`+/', $text, $runs ) ) {
			foreach ( $runs[0] as $run ) {
				$longest = max( $longest, strlen( $run ) );
			}
		}
		$fence = str_repeat( '`', max( 3, $longest + 1 ) );
		// The text's own final line break ends its last line; it is not doubled.
		return $fence . "\n" . $text . ( "\n" === substr( $text, -1 ) ? '' : "\n" ) . $fence;
	}

	/**
	 * Start every line with `> `; a blank line becomes `>`.
	 *
	 * @param string $text The quote's blocks joined by blank lines.
	 * @return string
	 */
	public static function quote( string $text ): string {
		$lines = explode( "\n", $text );
		foreach ( $lines as $i => $line ) {
			$lines[ $i ] = '' === $line ? '>' : '> ' . $line;
		}
		return implode( "\n", $lines );
	}

	/**
	 * List items: `- ` or `1. `, later lines of an item indented four spaces.
	 *
	 * @param string[] $items   The items' text, lines joined by "\n".
	 * @param bool     $ordered Whether the list is an ol.
	 * @return string
	 */
	public static function items( array $items, bool $ordered ): string {
		$out = array();
		foreach ( array_values( $items ) as $i => $item ) {
			$lines = explode( "\n", $item );
			foreach ( $lines as $n => $line ) {
				if ( 0 === $n ) {
					$lines[ $n ] = ( $ordered ? ( $i + 1 ) . '. ' : '- ' ) . $line;
				} elseif ( '' !== $line ) {
					$lines[ $n ] = '    ' . $line;
				}
			}
			$out[] = implode( "\n", $lines );
		}
		return implode( "\n", $out );
	}

	/**
	 * One table cell: line breaks become spaces and `|` is escaped.
	 *
	 * @param string $text The cell's text.
	 * @return string
	 */
	public static function cell( string $text ): string {
		$text = str_replace( array( "  \n", "\n" ), ' ', $text );
		return str_replace( '|', '\\|', trim( $text ) );
	}

	/**
	 * Rows of finished cells as table lines, with the `| --- |` line after the first row.
	 *
	 * @param array<int,string[]> $rows Rows of cells.
	 * @return string
	 */
	public static function table( array $rows ): string {
		$lines = array();
		foreach ( $rows as $i => $cells ) {
			$lines[] = '| ' . implode( ' | ', $cells ) . ' |';
			if ( 0 === $i ) {
				$lines[] = '|' . str_repeat( ' --- |', count( $cells ) );
			}
		}
		return implode( "\n", $lines );
	}
}
