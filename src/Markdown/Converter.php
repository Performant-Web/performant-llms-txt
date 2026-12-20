<?php
/**
 * Turns a page's HTML into Markdown (SPEC F4, first half: text, headings, paragraphs, links, images).
 *
 * What WordPress 6.8's WP_HTML_Tag_Processor does (read in wp-includes/html-api/, SPEC §15.4):
 * - next_token() walks every token in order and returns false at the end of the input or at a
 *   token that is incomplete, so a cut input simply stops early.
 * - get_token_type() gives '#tag', '#text', '#comment' and others; we use the first two.
 * - get_token_name() gives the tag name in upper case; is_tag_closer() tells `</p>` from `<p>`.
 * - get_modifiable_text() on a '#text' token returns the text with character references decoded.
 * - The contents of script, style, textarea, title and similar come with the opening tag, not as
 *   '#text' tokens, so they are never seen as text.
 * - get_attribute() returns decoded values, true for an attribute without a value, null if absent.
 *
 * Lists, quotes, code and tables are not handled here (#43): they fall under "any other tag".
 *
 * @package Performant\LlmsTxt
 */

namespace Performant\LlmsTxt\Markdown;

use WP_HTML_Tag_Processor;
use WP_Http;

/**
 * One pass over the tokens; no regular expressions over HTML, no DOM, no library.
 */
final class Converter {

	private const DROPPED = array( 'script', 'style', 'noscript', 'template', 'iframe', 'svg', 'math', 'canvas', 'video', 'audio', 'object', 'embed', 'form', 'button', 'input', 'select', 'textarea', 'nav' );

	// No closing token follows these: the tag processor reads their contents and end tag as part of the opener.
	private const VOID = array( 'input', 'embed', 'script', 'style', 'textarea', 'iframe' );

	private const BLOCKS = array( 'p', 'div', 'section', 'article', 'main', 'aside', 'header', 'footer', 'figure', 'figcaption', 'details', 'summary', 'address', 'dl', 'dt', 'dd' );
	private const LINKS  = array( 'http', 'https', 'mailto', 'tel' );
	private const IMAGES = array( 'http', 'https' );

	/**
	 * Finished blocks.
	 *
	 * @var string[]
	 */
	private array $blocks = array();

	/**
	 * The inline text of the block being read.
	 *
	 * @var string
	 */
	private string $buf = '';

	/**
	 * Open strong, em and a elements: key, buffer position, address.
	 *
	 * @var array<int,array{key:string,pos:int,href:?string}>
	 */
	private array $marks = array();

	/**
	 * Heading level being read, 0 outside a heading.
	 *
	 * @var int
	 */
	private int $heading = 0;

	/**
	 * How many dropped elements are open.
	 *
	 * @var int
	 */
	private int $skip = 0;

	/**
	 * The permalink that relative addresses are made absolute against.
	 *
	 * @var string
	 */
	private string $base;

	/**
	 * Use convert().
	 *
	 * @param string $base The permalink.
	 */
	private function __construct( string $base ) {
		$this->base = $base;
	}

	/**
	 * Convert HTML to Markdown: no blank line at the start, never two in a row, one final newline.
	 *
	 * @param string $html The HTML.
	 * @param string $base The post's permalink.
	 * @return string
	 */
	public static function convert( string $html, string $base ): string {
		$walker = new self( $base );
		$walker->walk( $html );
		return $walker->blocks ? implode( "\n\n", $walker->blocks ) . "\n" : '';
	}

	/**
	 * Escape plain text so it never turns into Markdown.
	 *
	 * @param string $text Decoded text.
	 * @return string
	 */
	public static function text( string $text ): string {
		return self::escape( trim( self::collapse( $text ) ), true );
	}

	/**
	 * The token walk.
	 *
	 * @param string $html The HTML.
	 */
	private function walk( string $html ): void {
		$p = new WP_HTML_Tag_Processor( $html );
		while ( $p->next_token() ) {
			$type = $p->get_token_type();
			if ( '#text' === $type ) {
				if ( 0 === $this->skip ) {
					$this->add_text( (string) $p->get_modifiable_text() );
				}
			} elseif ( '#tag' === $type ) {
				$name = strtolower( (string) $p->get_token_name() );
				if ( $this->dropped( $p, $name ) ) {
					continue;
				}
				if ( $p->is_tag_closer() ) {
					$this->close( $name );
				} else {
					$this->open( $p, $name );
				}
			}
		}
		$this->flush();
	}

	/**
	 * Track dropped elements; true while inside one (or on its tag).
	 *
	 * @param WP_HTML_Tag_Processor $p    The processor.
	 * @param string                $name Lower-case tag name.
	 * @return bool
	 */
	private function dropped( WP_HTML_Tag_Processor $p, string $name ): bool {
		if ( in_array( $name, self::DROPPED, true ) ) {
			if ( $p->is_tag_closer() ) {
				$this->skip = max( 0, $this->skip - 1 );
			} elseif ( ! in_array( $name, self::VOID, true ) && ! ( in_array( $name, array( 'svg', 'math' ), true ) && $p->has_self_closing_flag() ) ) {
				++$this->skip;
			}
			return true;
		}
		return $this->skip > 0;
	}

	/**
	 * An opening tag.
	 *
	 * @param WP_HTML_Tag_Processor $p    The processor.
	 * @param string                $name Lower-case tag name.
	 */
	private function open( WP_HTML_Tag_Processor $p, string $name ): void {
		if ( 1 === preg_match( '/^h([1-6])$/', $name, $m ) ) {
			$this->flush();
			$this->heading = (int) $m[1];
		} elseif ( 'p' === $name ) {
			$this->flush();
		} elseif ( 'br' === $name ) {
			$this->add_break();
		} elseif ( 'hr' === $name ) {
			$this->flush();
			$this->blocks[] = '---';
		} elseif ( 'a' === $name ) {
			$this->marks[] = array(
				'key'  => 'a',
				'pos'  => strlen( $this->buf ),
				'href' => $this->has_open_link() ? null : $this->address( $p->get_attribute( 'href' ), self::LINKS ),
			);
		} elseif ( 'img' === $name ) {
			$this->add_image( $p );
		} elseif ( in_array( $name, array( 'strong', 'b', 'em', 'i' ), true ) ) {
			$this->marks[] = array(
				'key'  => in_array( $name, array( 'strong', 'b' ), true ) ? 'strong' : 'em',
				'pos'  => strlen( $this->buf ),
				'href' => null,
			);
		}
	}

	/**
	 * A closing tag.
	 *
	 * @param string $name Lower-case tag name.
	 */
	private function close( string $name ): void {
		if ( 1 === preg_match( '/^h[1-6]$/', $name ) ) {
			$this->flush();
		} elseif ( in_array( $name, self::BLOCKS, true ) ) {
			$this->flush();
		} elseif ( 'a' === $name ) {
			$this->close_mark( 'a' );
		} elseif ( in_array( $name, array( 'strong', 'b' ), true ) ) {
			$this->close_mark( 'strong' );
		} elseif ( in_array( $name, array( 'em', 'i' ), true ) ) {
			$this->close_mark( 'em' );
		}
	}

	/**
	 * Finish the open mark of this key: wrap what was read since it opened.
	 *
	 * @param string $key strong, em or a.
	 */
	private function close_mark( string $key ): void {
		for ( $i = count( $this->marks ) - 1; $i >= 0; --$i ) {
			if ( $this->marks[ $i ]['key'] !== $key ) {
				continue;
			}
			$mark        = $this->marks[ $i ];
			$this->marks = array_slice( $this->marks, 0, $i );
			$inner       = substr( $this->buf, $mark['pos'] );
			$core        = trim( $inner, " \n" );
			$this->buf   = substr( $this->buf, 0, $mark['pos'] );
			if ( '' === $core ) {
				$this->buf .= '' === $inner ? '' : ' ';
				return;
			}
			$lead  = substr( $inner, 0, (int) strpos( $inner, $core ) );
			$trail = substr( $inner, strlen( $lead ) + strlen( $core ) );
			if ( 'a' === $key ) {
				$wrapped = null === $mark['href'] ? $core : '[' . $core . '](' . $mark['href'] . ')';
			} else {
				$wrapped = ( 'strong' === $key ? '**' : '*' ) . $core . ( 'strong' === $key ? '**' : '*' );
			}
			$this->buf .= $lead . $wrapped . $trail;
			return;
		}
	}

	/**
	 * Whether an `a` is already open (a link inside a link is plain text).
	 *
	 * @return bool
	 */
	private function has_open_link(): bool {
		foreach ( $this->marks as $mark ) {
			if ( 'a' === $mark['key'] ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Append text read from the page.
	 *
	 * @param string $text Decoded text.
	 */
	private function add_text( string $text ): void {
		$text = self::collapse( $text );
		if ( '' === $this->buf || ' ' === substr( $this->buf, -1 ) || "\n" === substr( $this->buf, -1 ) ) {
			$text = ltrim( $text, ' ' );
		}
		if ( '' === $text ) {
			return;
		}
		$this->buf .= self::escape( $text, '' === $this->buf || "\n" === substr( $this->buf, -1 ) );
	}

	/**
	 * A line break: two spaces and a newline.
	 */
	private function add_break(): void {
		if ( '' === trim( $this->buf, " \n" ) ) {
			return;
		}
		$this->buf = rtrim( $this->buf, ' ' ) . "  \n";
	}

	/**
	 * An image with alt text and a usable address.
	 *
	 * @param WP_HTML_Tag_Processor $p The processor, on the img tag.
	 */
	private function add_image( WP_HTML_Tag_Processor $p ): void {
		$alt = $p->get_attribute( 'alt' );
		$src = $this->address( $p->get_attribute( 'src' ), self::IMAGES );
		if ( ! is_string( $alt ) || null === $src ) {
			return;
		}
		$alt = trim( self::collapse( $alt ) );
		if ( '' === $alt ) {
			return;
		}
		$this->buf .= '![' . self::escape( $alt, false ) . '](' . $src . ')';
	}

	/**
	 * The absolute, encoded address, or null when the scheme is not allowed.
	 *
	 * @param mixed    $value   The attribute value.
	 * @param string[] $schemes Allowed schemes.
	 * @return string|null
	 */
	private function address( $value, array $schemes ): ?string {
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
			$url = WP_Http::make_absolute_url( $url, $this->base );
		}
		return str_replace( array( ' ', ')' ), array( '%20', '%29' ), $url );
	}

	/**
	 * End the block being read: write it out and forget open marks.
	 */
	private function flush(): void {
		$text        = trim( $this->buf, " \n" );
		$this->buf   = '';
		$this->marks = array();
		if ( $this->heading > 0 ) {
			$level         = $this->heading;
			$this->heading = 0;
			$text          = trim( str_replace( "  \n", ' ', $text ) );
			if ( '' !== $text ) {
				$this->blocks[] = str_repeat( '#', $level ) . ' ' . $text;
			}
		} elseif ( '' !== $text ) {
			$this->blocks[] = $text;
		}
	}

	/**
	 * Collapse white space to single spaces.
	 *
	 * @param string $text Text.
	 * @return string
	 */
	private static function collapse( string $text ): string {
		return (string) preg_replace( '/[ \t\n\r\f]+/', ' ', $text );
	}

	/**
	 * Backslash the characters that make Markdown, and a line's first character if it would start a block.
	 *
	 * @param string $text       Collapsed text.
	 * @param bool   $line_start Whether the text starts a line.
	 * @return string
	 */
	private static function escape( string $text, bool $line_start ): string {
		$text = (string) preg_replace( '/([\\\\`*_\[\]<])/', '\\\\$1', $text );
		if ( $line_start ) {
			$text = (string) preg_replace( '/^(\d+)\./', '$1\\\\.', $text );
			$text = (string) preg_replace( '/^([#>+\-])/', '\\\\$1', $text );
		}
		return $text;
	}
}
