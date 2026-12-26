<?php
/**
 * Listed posts to the llms.txt text, in resumable steps (SPEC F2).
 *
 * @package Performant\LlmsTxt
 */

namespace Performant\LlmsTxt\LlmsTxt;

use Performant\LlmsTxt\Archives;
use Performant\LlmsTxt\Core\Settings;
use Performant\LlmsTxt\Entries;
use Performant\LlmsTxt\Listed;
use Performant\LlmsTxt\Router;
use Performant\LlmsTxt\Sections;
use Performant\LlmsTxt\SeoPlugins;
use WP_Post;

/**
 * The state is plain arrays and strings, so a job can keep it in an option between batches.
 */
final class Builder {

	private const NOTE_MAX = 200;

	/**
	 * The initial state.
	 *
	 * @return array<string,mixed>
	 */
	public static function start(): array {
		$summary = self::line( (string) Settings::value( 'summary' ) );
		if ( '' === $summary ) {
			$summary = self::line( (string) get_option( 'blogdescription' ) );
		}
		$title = self::line( (string) get_option( 'blogname' ) );
		if ( '' === $title ) {
			$title = (string) wp_parse_url( home_url(), PHP_URL_HOST );
		}
		$cap   = max( 1, (int) apply_filters( 'perfllms_max_links', 2000 ) ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals
		$extra = Sections::blocks( $cap );
		return array(
			'title'       => $title,
			'summary'     => $summary,
			'types'       => self::ordered_types(),
			'per_section' => (int) Settings::value( 'per_section' ),
			'copies'      => '1' === (string) get_option( 'perfllms_md_on' ),
			'cap'         => $cap,
			'blocks'      => array(),
			'extra'       => $extra['blocks'],
			'counts'      => array(),
			'total'       => $extra['links'],
			'read'        => 0,
			'capped'      => $extra['cut'],
			'index'       => 0,
			'page'        => 1,
			'lines'       => array(),
			'ids'         => array(),
			'cut'         => false,
			'done'        => false,
		);
	}

	/**
	 * Read batches until `$max_posts` posts, the deadline, or the end.
	 *
	 * @param array<string,mixed> $state     State from start() or an earlier step().
	 * @param int                 $max_posts Posts to read in this step, at least.
	 * @param float               $deadline  A microtime() float.
	 * @return array{state:array<string,mixed>,done:bool}
	 */
	public static function step( array $state, int $max_posts, float $deadline ): array {
		$read = 0;
		while ( ! $state['done'] && $read < $max_posts && microtime( true ) < $deadline ) {
			if ( ! isset( $state['types'][ $state['index'] ] ) ) {
				$state['done'] = true;
				break;
			}
			$batch = Listed::batch( $state['types'][ $state['index'] ]['name'], (int) $state['page'] );
			$read += count( $batch['posts'] );

			$state['read'] += count( $batch['posts'] );

			$state = self::take( $state, $batch['posts'], $batch['more'] );
		}
		return array(
			'state' => $state,
			'done'  => (bool) $state['done'],
		);
	}

	/**
	 * The record for Store::replace().
	 *
	 * @param array<string,mixed> $state A finished state.
	 * @return array<string,mixed>
	 */
	public static function finish( array $state ): array {
		$blocks = array( '# ' . $state['title'] );
		if ( '' !== $state['summary'] ) {
			$blocks[] = '> ' . $state['summary'];
		}
		$state  = self::archives( $state );
		$blocks = array_merge( $blocks, $state['blocks'], $state['extra'] ?? array(), $state['archives'] ?? array() );
		$body   = (string) apply_filters( 'perfllms_file', implode( "\n\n", $blocks ) . "\n" ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals
		return array(
			'body'   => $body,
			'built'  => time(),
			'types'  => $state['counts'],
			'total'  => (int) $state['total'],
			'capped' => (bool) $state['capped'],
			'copies' => ! empty( $state['copies'] ),
		);
	}

	/**
	 * The `## Archives` block (SPEC F13): after everything else, in the room the cap leaves.
	 *
	 * @param array<string,mixed> $state A finished state.
	 * @return array<string,mixed>
	 */
	private static function archives( array $state ): array {
		if ( ! Archives::get()['on'] ) {
			return $state;
		}
		$room   = max( 0, (int) $state['cap'] - (int) $state['total'] );
		$result = 0 === $room ? array(
			'lines' => array(),
			'cut'   => false,
		) : Archives::lines( $room );
		if ( $result['cut'] ) {
			$state['capped'] = true;
		}
		if ( $result['lines'] ) {
			$state['archives'] = array( '## ' . __( 'Archives', 'performant-llms-txt' ), implode( "\n", $result['lines'] ) );
			$state['total']   += count( $result['lines'] );
		}
		return $state;
	}

	/**
	 * Run the whole build in this process.
	 *
	 * @return array<string,mixed>
	 */
	public static function build(): array {
		$state = self::start();
		do {
			$result = self::step( $state, PHP_INT_MAX, INF );
			$state  = $result['state'];
		} while ( ! $result['done'] );
		return self::finish( $state );
	}

	/**
	 * Add one batch of posts to the current section and move on when it ends.
	 *
	 * @param array<string,mixed> $state State.
	 * @param WP_Post[]           $posts The batch.
	 * @param bool                $more  Whether the type has more rows.
	 * @return array<string,mixed>
	 */
	private static function take( array $state, array $posts, bool $more ): array {
		foreach ( $posts as $post ) {
			if ( self::full( $state ) ) {
				return self::stop( $state );
			}
			$line = self::entry( $post, ! empty( $state['copies'] ) );
			if ( null !== $line ) {
				$state['lines'][] = $line;
				$state['ids'][]   = $post->ID;
				++$state['total'];
			}
		}
		if ( $more && ! self::full( $state ) ) {
			++$state['page'];
			return $state;
		}
		if ( $more ) {
			return self::stop( $state );
		}
		$state = self::close( $state );
		if ( $state['total'] >= $state['cap'] && $state['index'] < count( $state['types'] ) ) {
			$state['capped'] = true;
			$state['done']   = true;
		}
		return $state;
	}

	/**
	 * Stop the current section: it was cut. The build ends when the cap is the reason.
	 *
	 * @param array<string,mixed> $state State.
	 * @return array<string,mixed>
	 */
	private static function stop( array $state ): array {
		$state['cut'] = true;
		if ( $state['total'] >= $state['cap'] ) {
			$state['capped'] = true;
			$state['done']   = true;
		}
		return self::close( $state );
	}

	/**
	 * Whether the section or the file has no room for another entry.
	 *
	 * @param array<string,mixed> $state State.
	 */
	private static function full( array $state ): bool {
		return count( $state['lines'] ) >= $state['per_section'] || $state['total'] >= $state['cap'];
	}

	/**
	 * Write the section's blocks and go to the next type.
	 *
	 * @param array<string,mixed> $state State.
	 * @return array<string,mixed>
	 */
	private static function close( array $state ): array {
		$count = count( $state['lines'] );
		if ( $count > 0 ) {
			$state['blocks'][] = '## ' . $state['types'][ $state['index'] ]['label'];
			if ( $state['cut'] ) {
				/* translators: %d: number of entries in the section. */
				$state['blocks'][] = sprintf( __( 'The %d most recently updated.', 'performant-llms-txt' ), $count );
			}
			$state['blocks'][] = implode( "\n", $state['lines'] );

			$name                     = $state['types'][ $state['index'] ]['name'];
			$state['counts'][ $name ] = $count;
		}
		$state['lines'] = array();
		$state['cut']   = false;
		$state['page']  = 1;
		++$state['index'];
		if ( $state['index'] >= count( $state['types'] ) ) {
			$state['done'] = true;
		}
		return $state;
	}

	/**
	 * One entry line, or null when a filter dropped it.
	 *
	 * @param WP_Post $post   The post.
	 * @param bool    $copies Whether entries link to the Markdown copies (F4).
	 */
	private static function entry( WP_Post $post, bool $copies ): ?string {
		$url   = $copies ? Router::copy_url( $post ) : (string) get_permalink( $post );
		$title = self::line( $post->post_title );
		if ( '' === $title ) {
			$title = (string) wp_parse_url( $url, PHP_URL_PATH );
		}
		$note = self::line( SeoPlugins::description( $post ) );
		if ( '' === $note ) {
			$note = self::line( $post->post_excerpt );
		}
		$own = Entries::override( $post );
		if ( '' !== $own['title'] ) {
			$title = $own['title'];
		}
		if ( '' !== $own['note'] ) {
			$note = $own['note'];
		}
		$entry = apply_filters( 'perfllms_entry', compact( 'title', 'url', 'note' ), $post ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals
		if ( ! is_array( $entry ) || empty( $entry['url'] ) ) {
			return null;
		}
		return self::format( (string) ( $entry['title'] ?? '' ), (string) $entry['url'], (string) ( $entry['note'] ?? '' ) );
	}

	/**
	 * One entry line in F2 step 4's format: escaped title, address, and a note cut at 200 characters.
	 *
	 * @param string $title The title.
	 * @param string $url   The address.
	 * @param string $note  The note.
	 */
	public static function format( string $title, string $url, string $note ): string {
		$title = str_replace( array( '[', ']' ), array( '\[', '\]' ), self::flat( $title ) );
		$line  = '- [' . $title . '](' . self::flat( $url ) . ')';
		$note  = self::cut( self::flat( $note ) );
		return '' === $note ? $line : $line . ': ' . $note;
	}

	/**
	 * Cut a note at a word to 200 characters with an ellipsis.
	 *
	 * @param string $note The note.
	 */
	private static function cut( string $note ): string {
		if ( mb_strlen( $note ) <= self::NOTE_MAX ) {
			return $note;
		}
		$head = mb_substr( $note, 0, self::NOTE_MAX - 1 );
		$last = mb_strrpos( $head, ' ' );
		if ( false !== $last && $last > 0 ) {
			$head = mb_substr( $head, 0, $last );
		}
		return rtrim( $head ) . '…';
	}

	/**
	 * Tags removed, character references decoded, white space collapsed.
	 *
	 * @param string $text Raw text.
	 */
	private static function line( string $text ): string {
		return self::flat( html_entity_decode( wp_strip_all_tags( $text ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ) );
	}

	/**
	 * Line breaks and runs of white space become one space.
	 *
	 * @param string $text Text.
	 */
	public static function flat( string $text ): string {
		return trim( (string) preg_replace( '/\s+/u', ' ', $text ) );
	}

	/**
	 * Chosen types in section order: page, post, then the rest by name.
	 *
	 * @return array<int,array{name:string,label:string}>
	 */
	private static function ordered_types(): array {
		$chosen = array_values( array_unique( array_map( 'strval', (array) Settings::value( 'types' ) ) ) );
		$rest   = array_diff( $chosen, array( 'page', 'post' ) );
		sort( $rest );
		$ordered = array_merge( array_intersect( array( 'page', 'post' ), $chosen ), $rest );
		$result  = array();
		foreach ( $ordered as $name ) {
			$object = get_post_type_object( $name );
			if ( $object ) {
				$result[] = array(
					'name'  => $name,
					'label' => (string) $object->labels->name,
				);
			}
		}
		return $result;
	}
}
