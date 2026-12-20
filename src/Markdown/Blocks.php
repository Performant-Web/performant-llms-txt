<?php
/**
 * Markdown text for the block containers of SPEC F4: lists, quotes, code and tables.
 *
 * @package Performant\LlmsTxt
 */

namespace Performant\LlmsTxt\Markdown;

/**
 * Pure string helpers for Converter: they get finished Markdown text and wrap it.
 *
 * @internal
 */
final class Blocks {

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
		return $fence . "\n" . $text . "\n" . $fence;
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
