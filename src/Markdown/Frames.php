<?php
/**
 * The converter's stack of frames for lists, quotes and tables (SPEC F4).
 *
 * Each container starts a fresh set of blocks and, when it closes, hands its finished text to the
 * frame around it. Inside a table cell, blocks are only text: lists, quotes, code and tables there
 * open no frame, and their text joins the cell with single spaces.
 *
 * @package Performant\LlmsTxt
 */

namespace Performant\LlmsTxt\Markdown;

use Closure;

/**
 * Frames and the finished blocks of each; Converter reads the text and calls in at container tags.
 *
 * @internal
 */
final class Frames {

	private const TABLE_TAGS = array( 'table', 'tr', 'td', 'th', 'caption' );

	/**
	 * Open strong, em and a elements of the block being read: key, buffer position, address.
	 *
	 * @var array<int,array{key:string,pos:int,href:?string}>
	 */
	public array $marks = array();

	/**
	 * Heading level being read, 0 outside a heading.
	 *
	 * @var int
	 */
	public int $heading = 0;

	/**
	 * Finished blocks of the current frame.
	 *
	 * @var string[]
	 */
	private array $blocks = array();

	/**
	 * Kind of each finished block: 'text' for inline text, 'block' for lists, quotes, code and tables.
	 *
	 * @var string[]
	 */
	private array $kinds = array();

	/**
	 * What the current frame is: root, list, li, quote, table or cell.
	 *
	 * @var string
	 */
	private string $type = 'root';

	/**
	 * Extra state of the current frame (a list's items, a table's rows).
	 *
	 * @var array<string,mixed>
	 */
	private array $data = array();

	/**
	 * The frames around the current one.
	 *
	 * @var array<int,array{0:string,1:string[],2:string[],3:array<int,array{key:string,pos:int,href:?string}>,4:int,5:array<string,mixed>}>
	 */
	private array $stack = array();

	/**
	 * How many tables are open inside a cell; their tags change no row or cell.
	 *
	 * @var int
	 */
	private int $inner_tables = 0;

	/**
	 * Start at the root frame.
	 *
	 * @param Closure $flush Ends the block being read (Converter::flush(), which calls add_block()).
	 */
	public function __construct( private Closure $flush ) {
	}

	/**
	 * Close every open frame and return the root's blocks.
	 *
	 * @return string[]
	 */
	public function finish(): array {
		( $this->flush )();
		while ( $this->stack ) {
			$this->pop_frame();
		}
		return $this->blocks;
	}

	/**
	 * Add a finished block; in a list item or a cell, text after text joins it with a space.
	 *
	 * @param string $text Finished Markdown.
	 * @param string $kind 'text' or 'block'.
	 */
	public function add_block( string $text, string $kind ): void {
		$last = count( $this->blocks ) - 1;
		if ( 'text' === $kind && $last >= 0 && 'text' === $this->kinds[ $last ] && in_array( $this->type, array( 'li', 'cell' ), true ) ) {
			$this->blocks[ $last ] .= ' ' . $text;
			return;
		}
		$this->blocks[] = $text;
		$this->kinds[]  = $kind;
	}

	/**
	 * Whether a table cell is open: blocks inside it are only text.
	 *
	 * @return bool
	 */
	public function in_cell(): bool {
		return 'cell' === $this->type || in_array( 'cell', array_column( $this->stack, 0 ), true );
	}

	/**
	 * Opening tags of lists, quotes, pre and tables; true when handled.
	 *
	 * @param string $name Lower-case tag name.
	 * @return bool
	 */
	public function open_container( string $name ): bool {
		if ( $this->inner_table_tag( $name, false ) ) {
			return true;
		}
		if ( 'tr' === $name || 'td' === $name || 'th' === $name ) {
			if ( 'cell' === $this->type ) {
				$this->pop_frame();
			}
			if ( 'table' !== $this->type ) {
				( $this->flush )();
			} elseif ( 'tr' === $name ) {
				$this->new_row();
			} else {
				$this->push_frame( 'cell' );
			}
			return true;
		}
		if ( ! in_array( $name, array( 'ul', 'ol', 'li', 'blockquote', 'pre', 'table', 'caption' ), true ) ) {
			return false;
		}
		if ( 'li' === $name && 'li' === $this->type ) {
			$this->pop_frame();
		}
		( $this->flush )();
		if ( 'caption' === $name && 'table' === $this->type ) {
			$this->push_frame( 'cell', array( 'caption' => true ) );
		} elseif ( 'li' === $name && 'list' === $this->type ) {
			$this->push_frame( 'li' );
		} elseif ( ! $this->in_cell() ) {
			$this->open_block( $name );
		}
		return true;
	}

	/**
	 * Closing tags of lists, quotes and tables; true when handled.
	 *
	 * @param string $name Lower-case tag name.
	 * @return bool
	 */
	public function close_container( string $name ): bool {
		$targets = array(
			'ul'         => array( 'list', '' ),
			'ol'         => array( 'list', '' ),
			'li'         => array( 'li', 'list' ),
			'blockquote' => array( 'quote', '' ),
			'table'      => array( 'table', '' ),
			'tr'         => array( 'cell', 'table' ),
			'td'         => array( 'cell', 'table' ),
			'th'         => array( 'cell', 'table' ),
			'caption'    => array( 'cell', 'table' ),
		);
		if ( ! isset( $targets[ $name ] ) ) {
			return false;
		}
		if ( $this->inner_table_tag( $name, true ) ) {
			return true;
		}
		if ( ! $this->in_cell() || in_array( $name, array( 'tr', 'td', 'th', 'caption' ), true ) ) {
			$this->close_to( $targets[ $name ][0], $targets[ $name ][1] );
		}
		if ( 'tr' === $name && 'table' === $this->type ) {
			$this->new_row();
		}
		( $this->flush )();
		return true;
	}

	/**
	 * A table tag inside a cell: it only ends the text read so far; true when handled.
	 *
	 * @param string $name   Lower-case tag name.
	 * @param bool   $closer Whether it is a closing tag.
	 * @return bool
	 */
	private function inner_table_tag( string $name, bool $closer ): bool {
		if ( ! in_array( $name, self::TABLE_TAGS, true ) ) {
			return false;
		}
		if ( 'table' === $name && ! $closer && $this->in_cell() ) {
			++$this->inner_tables;
		} elseif ( 0 === $this->inner_tables ) {
			return false;
		} elseif ( 'table' === $name && $closer ) {
			--$this->inner_tables;
		}
		( $this->flush )();
		return true;
	}

	/**
	 * Start a list, quote or table outside any cell (a pre is Converter's).
	 *
	 * @param string $name ul, ol, blockquote, pre or table.
	 */
	private function open_block( string $name ): void {
		$data = array(
			'rows'    => array(),
			'row'     => array(),
			'caption' => '',
			'items'   => array(),
			'ordered' => 'ol' === $name,
		);
		$type = array(
			'blockquote' => 'quote',
			'table'      => 'table',
			'ul'         => 'list',
			'ol'         => 'list',
		);
		if ( isset( $type[ $name ] ) ) {
			$this->push_frame( $type[ $name ], $data );
		}
	}

	/**
	 * Close frames up to and including the nearest one of this type; nothing if a boundary comes first.
	 *
	 * @param string $target   Frame type to close.
	 * @param string $boundary Frame type the search must not cross, or ''.
	 */
	private function close_to( string $target, string $boundary ): void {
		$types = array( $this->type );
		foreach ( array_reverse( $this->stack ) as $frame ) {
			$types[] = $frame[0];
		}
		foreach ( $types as $depth => $type ) {
			if ( $type === $target ) {
				for ( $i = 0; $i <= $depth; $i++ ) {
					$this->pop_frame();
				}
				return;
			}
			if ( '' !== $boundary && $type === $boundary ) {
				return;
			}
		}
	}

	/**
	 * Start a new frame with no blocks.
	 *
	 * @param string              $type Frame type.
	 * @param array<string,mixed> $data Its extra state.
	 */
	private function push_frame( string $type, array $data = array() ): void {
		$this->stack[] = array( $this->type, $this->blocks, $this->kinds, $this->marks, $this->heading, $this->data );
		$this->type    = $type;
		$this->data    = $data;
		$this->blocks  = array();
		$this->kinds   = array();
		$this->marks   = array();
		$this->heading = 0;
	}

	/**
	 * End the current frame and hand its text to the frame around it.
	 */
	private function pop_frame(): void {
		( $this->flush )();
		$done = array( $this->type, $this->blocks, $this->data );
		$prev = array_pop( $this->stack );
		if ( null === $prev ) {
			return;
		}

		$this->type    = $prev[0];
		$this->blocks  = $prev[1];
		$this->kinds   = $prev[2];
		$this->marks   = $prev[3];
		$this->heading = $prev[4];
		$this->data    = $prev[5];
		$this->finish_frame( $done[0], $done[1], $done[2] );
	}

	/**
	 * What a finished frame adds to the one around it.
	 *
	 * @param string              $type   Frame type.
	 * @param string[]            $blocks Its finished blocks.
	 * @param array<string,mixed> $data   Its extra state.
	 */
	private function finish_frame( string $type, array $blocks, array $data ): void {
		if ( 'li' === $type ) {
			$item = implode( "\n", $blocks );
			if ( '' !== $item ) {
				$this->data['items'][] = $item;
			}
		} elseif ( 'cell' === $type ) {
			$text = implode( ' ', $blocks );
			if ( ! empty( $data['caption'] ) ) {
				$this->data['caption'] = trim( str_replace( "  \n", ' ', $text ) );
			} else {
				$this->data['row'][] = Blocks::cell( $text );
			}
		} elseif ( 'list' === $type && $data['items'] ) {
			$this->add_block( Blocks::items( $data['items'], $data['ordered'] ), 'block' );
		} elseif ( 'quote' === $type && $blocks ) {
			$this->add_block( Blocks::quote( implode( "\n\n", $blocks ) ), 'block' );
		} elseif ( 'table' === $type ) {
			$rows = $data['rows'];
			if ( $data['row'] ) {
				$rows[] = $data['row'];
			}
			if ( '' !== $data['caption'] ) {
				$this->add_block( $data['caption'], 'text' );
			}
			if ( $rows ) {
				$this->add_block( Blocks::table( $rows ), 'block' );
			}
		}
	}

	/**
	 * Start a table row: the one being read is kept if it has cells.
	 */
	private function new_row(): void {
		if ( $this->data['row'] ) {
			$this->data['rows'][] = $this->data['row'];
		}
		$this->data['row'] = array();
	}
}
