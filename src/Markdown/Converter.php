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
 * Lists, quotes and tables (second half) keep a stack of frames, in Frames.
 *
 * @package Performant\LlmsTxt
 */

namespace Performant\LlmsTxt\Markdown;

use Closure;
use WP_HTML_Tag_Processor;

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

	// Inline tags and the mark each one makes.
	private const MARKS = array(
		'a'      => 'a',
		'strong' => 'strong',
		'b'      => 'strong',
		'em'     => 'em',
		'i'      => 'em',
	);

	/**
	 * The frames of lists, quotes and tables, with their blocks, marks and heading level.
	 *
	 * @var Frames
	 */
	private Frames $frames;

	/**
	 * The inline text of the block being read.
	 *
	 * @var string
	 */
	private string $buf = '';

	/**
	 * How many dropped elements are open.
	 *
	 * @var int
	 */
	private int $skip = 0;

	/**
	 * Text of the pre or code being read, null outside one; tags inside are ignored.
	 *
	 * @var string|null
	 */
	private ?string $raw = null;

	/**
	 * 'pre' or 'code' while $raw is set.
	 *
	 * @var string
	 */
	private string $raw_kind = '';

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
		$this->base   = $base;
		$this->frames = new Frames( Closure::fromCallable( array( $this, 'flush' ) ) );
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
		$blocks = $walker->walk( $html );
		return $blocks ? implode( "\n\n", $blocks ) . "\n" : '';
	}

	/**
	 * Escape plain text so it never turns into Markdown.
	 *
	 * @param string $text Decoded text.
	 * @return string
	 */
	public static function text( string $text ): string {
		return Blocks::escape( trim( Blocks::collapse( $text ) ), true );
	}

	/**
	 * The token walk.
	 *
	 * @param string $html The HTML.
	 * @return string[] The finished blocks.
	 */
	private function walk( string $html ): array {
		$p = new WP_HTML_Tag_Processor( $html );
		while ( $p->next_token() ) {
			$type = $p->get_token_type();
			if ( '#text' === $type ) {
				if ( 0 === $this->skip && null !== $this->raw ) {
					$this->raw .= (string) $p->get_modifiable_text();
				} elseif ( 0 === $this->skip ) {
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
		$this->finish_raw();
		return $this->frames->finish();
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
		if ( null !== $this->raw ) {
			return;
		}
		if ( 'code' === $name ) {
			$this->start_raw( 'code' );
			return;
		}
		if ( $this->frames->open_container( $name ) ) {
			if ( 'pre' === $name && ! $this->frames->in_cell() ) {
				$this->start_raw( 'pre' );
			}
			return;
		}
		if ( 1 === preg_match( '/^h([1-6])$/', $name, $m ) ) {
			$this->flush();
			$this->frames->heading = (int) $m[1];
		} elseif ( 'p' === $name ) {
			$this->flush();
		} elseif ( 'br' === $name ) {
			$this->add_break();
		} elseif ( 'hr' === $name ) {
			$this->flush();
			$this->frames->add_block( '---', 'block' );
		} elseif ( 'img' === $name ) {
			$this->add_image( $p );
		} elseif ( isset( self::MARKS[ $name ] ) ) {
			// A link inside a link is plain text.
			$link                  = 'a' === $name && ! in_array( 'a', array_column( $this->frames->marks, 'key' ), true );
			$this->frames->marks[] = array(
				'key'  => self::MARKS[ $name ],
				'pos'  => strlen( $this->buf ),
				'href' => $link ? Blocks::address( $p->get_attribute( 'href' ), self::LINKS, $this->base ) : null,
			);
		}
	}

	/**
	 * A closing tag.
	 *
	 * @param string $name Lower-case tag name.
	 */
	private function close( string $name ): void {
		if ( null !== $this->raw ) {
			if ( $name === $this->raw_kind ) {
				$this->finish_raw();
			}
			return;
		}
		if ( 'pre' === $name || 1 === preg_match( '/^h[1-6]$/', $name ) || in_array( $name, self::BLOCKS, true ) ) {
			$this->flush();
		} elseif ( 'code' !== $name && ! $this->frames->close_container( $name ) && isset( self::MARKS[ $name ] ) ) {
			$this->close_mark( self::MARKS[ $name ] );
		}
	}

	/**
	 * Finish the open mark of this key: wrap what was read since it opened.
	 *
	 * @param string $key strong, em or a.
	 */
	private function close_mark( string $key ): void {
		for ( $i = count( $this->frames->marks ) - 1; $i >= 0; --$i ) {
			if ( $this->frames->marks[ $i ]['key'] !== $key ) {
				continue;
			}
			$mark                = $this->frames->marks[ $i ];
			$this->frames->marks = array_slice( $this->frames->marks, 0, $i );
			$this->buf           = substr( $this->buf, 0, $mark['pos'] ) . Blocks::mark( substr( $this->buf, $mark['pos'] ), $key, $mark['href'] );
			return;
		}
	}

	/**
	 * Append text read from the page.
	 *
	 * @param string $text Decoded text.
	 */
	private function add_text( string $text ): void {
		$text = Blocks::collapse( $text );
		if ( '' === $this->buf || ' ' === substr( $this->buf, -1 ) || "\n" === substr( $this->buf, -1 ) ) {
			$text = ltrim( $text, ' ' );
		}
		if ( '' === $text ) {
			return;
		}
		$this->buf .= Blocks::escape( $text, '' === $this->buf || "\n" === substr( $this->buf, -1 ) );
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
		$src = Blocks::address( $p->get_attribute( 'src' ), self::IMAGES, $this->base );
		if ( ! is_string( $alt ) || null === $src ) {
			return;
		}
		$alt = trim( Blocks::collapse( $alt ) );
		if ( '' === $alt ) {
			return;
		}
		$this->buf .= '![' . Blocks::escape( $alt, false ) . '](' . $src . ')';
	}

	/**
	 * End the block being read: write it out and forget open marks.
	 */
	private function flush(): void {
		$text                  = trim( $this->buf, " \n" );
		$this->buf             = '';
		$this->frames->marks   = array();
		$level                 = $this->frames->heading;
		$this->frames->heading = 0;
		if ( $level > 0 ) {
			$text = trim( str_replace( "  \n", ' ', $text ) );
			if ( '' !== $text ) {
				$this->frames->add_block( str_repeat( '#', $level ) . ' ' . $text, 'text' );
			}
		} elseif ( '' !== $text ) {
			$this->frames->add_block( $text, 'text' );
		}
	}

	/**
	 * Start reading a pre or code: tags inside are ignored until it closes.
	 *
	 * @param string $kind 'pre' or 'code'.
	 */
	private function start_raw( string $kind ): void {
		$this->raw      = '';
		$this->raw_kind = $kind;
	}

	/**
	 * The end of a pre or code: write its text out.
	 */
	private function finish_raw(): void {
		if ( null === $this->raw ) {
			return;
		}
		$text      = $this->raw;
		$kind      = $this->raw_kind;
		$this->raw = null;
		if ( 'pre' === $kind ) {
			if ( '' !== trim( $text ) ) {
				$this->frames->add_block( Blocks::fence( $text ), 'block' );
			}
			return;
		}
		$text = (string) preg_replace( '/[\r\n]+/', ' ', $text );
		if ( '' !== trim( $text ) ) {
			$this->buf .= Blocks::code_span( $text );
		}
	}
}
