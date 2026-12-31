<?php
/**
 * The status header's lines (SPEC F8): the first matching line, top to bottom.
 *
 * @package Performant\LlmsTxt
 */

namespace Performant\LlmsTxt;

use Performant\LlmsTxt\Core\State;
use Performant\LlmsTxt\LlmsTxt\Store;
use Performant\LlmsTxt\Robots\Rules;

/**
 * Chooses the one line the admin screen shows above its tabs. Milestone 1 lines only.
 */
final class Status {

	/**
	 * Guide links by line key. Empty until a guide page exists; every URL must be on performantweb.com.
	 *
	 * @var array<string,string>
	 */
	public const GUIDES = array();

	/**
	 * The line to show now: colour, text, fix and guide (empty strings when none).
	 *
	 * Reads the state and the stored file once each. Grey is the fallback, so there is always a line.
	 *
	 * @param array<string,array<string,mixed>>|null $states The live states when the caller has them, to save a second read.
	 * @return array{colour:string,text:string,fix:string,guide:string,key:string}
	 */
	public static function header( ?array $states = null ): array {
		$state  = State::get();
		$record = Store::get();

		$table_error = (string) ( $state['table_error'] ?? '' );
		if ( '' !== $table_error ) {
			return self::line(
				'red',
				/* translators: %s: the database error. */
				sprintf( __( "The plugin's table could not be created: %s. Reads are not counted; everything else works.", 'performant-llms-txt' ), $table_error ),
				'',
				'table_error'
			);
		}

		$on    = '1' === (string) get_option( 'perfllms_llms_on' );
		$md_on = '1' === (string) get_option( 'perfllms_md_on' );
		if ( ( $on || $md_on ) && '' === (string) get_option( 'permalink_structure' ) ) {
			return self::line(
				'red',
				__( 'Permalinks are set to Plain, so WordPress never receives requests for llms.txt or .md addresses.', 'performant-llms-txt' ),
				__( 'Settings → Permalinks: choose any structure other than Plain', 'performant-llms-txt' ),
				'plain'
			);
		}

		$build_error = (string) ( $state['build_error'] ?? '' );
		if ( '' !== $build_error ) {
			return self::build_failed_line( $build_error, ! empty( $record['held'] ) );
		}

		$states = $states ?? LiveCheck::states();
		$bots   = count( Rules::keys() );
		$live   = array(
			'llms'   => $on ? LiveCheck::stored( 'llms' ) : self::off(),
			'md'     => $md_on ? $states['md'] : self::off(),
			'robots' => $bots ? $states['robots'] : self::off(),
			'full'   => Store::full_on() ? $states['full'] : self::off(),
		);
		return self::live_line( $live, $record ) ?? self::quiet_line( $on, $md_on, $bots, $live, $record );
	}

	/**
	 * The amber lines from not live to unchecked, in SPEC F8's order, or null when none applies.
	 *
	 * @param array<string,array<string,mixed>> $live   The llms, md, robots and full states ('' when off).
	 * @param array<string,mixed>|null          $record The stored file.
	 * @return array{colour:string,text:string,fix:string,guide:string,key:string}|null
	 */
	private static function live_line( array $live, ?array $record ): ?array {
		$names = array(
			'llms'   => __( 'llms.txt', 'performant-llms-txt' ),
			'md'     => __( 'Markdown copies', 'performant-llms-txt' ),
			'robots' => __( 'The AI bot rules', 'performant-llms-txt' ),
			'full'   => __( 'llms-full.txt', 'performant-llms-txt' ),
		);
		foreach ( $live as $feature => $one ) {
			if ( in_array( $one['state'], array( 'file', 'other', 'not_found', 'failed', 'not_root', 'missing' ), true ) ) {
				$fix = LiveCheck::fix( $feature, $one['state'], (string) $one['detail'] );
				if ( 'robots' === $feature && in_array( $one['state'], array( 'not_root', 'file', 'missing' ), true ) ) {
					// The block itself is on the AI bots tab; the header stays one line.
					$fix = trim( $fix . ' ' . __( 'See the AI bots tab.', 'performant-llms-txt' ) );
				}
				return self::line(
					'amber',
					/* translators: 1: the feature, llms.txt, Markdown copies, The AI bot rules or llms-full.txt, 2: the state as shown, e.g. Not reachable. */
					sprintf( __( '%1$s is not live: %2$s.', 'performant-llms-txt' ), $names[ $feature ], LiveCheck::label( $one['state'] ) ),
					$fix,
					'not_live'
				);
			}
		}

		if ( null !== $record && ! empty( $record['capped'] ) ) {
			return self::line(
				'amber',
				/* translators: %d: the link limit. */
				sprintf( __( 'llms.txt is at its limit of %d links, so some pages may not be listed.', 'performant-llms-txt' ), self::cap() ),
				__( 'Lower “Links per section”, choose fewer post types, or raise the limit with the perfllms_max_links filter.', 'performant-llms-txt' ),
				'cap'
			);
		}

		if ( State::value( 'full_capped', false ) ) {
			return self::line(
				'amber',
				/* translators: %s: the size limit, e.g. 1 MB. */
				sprintf( __( 'llms-full.txt is at its limit of %s, so some pages are not in it.', 'performant-llms-txt' ), size_format( max( 1, (int) apply_filters( 'perfllms_max_full_bytes', 1048576 ) ) ) ), // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals
				__( 'Choose fewer post types or lower Links per section, or raise the limit with the perfllms_max_full_bytes filter.', 'performant-llms-txt' ),
				'full_cap'
			);
		}

		if ( Store::full_on() && '' === (string) get_option( 'permalink_structure' ) ) {
			return self::line(
				'amber',
				__( 'llms-full.txt needs permalinks other than Plain.', 'performant-llms-txt' ),
				__( 'Settings → Permalinks: choose any structure other than Plain', 'performant-llms-txt' ),
				'full_plain'
			);
		}

		if ( '' !== $live['llms']['state'] && null !== $record && 0 === (int) ( $record['total'] ?? 0 ) ) {
			return self::line(
				'amber',
				__( 'llms.txt lists no page.', 'performant-llms-txt' ),
				__( 'Choose post types on this tab, or publish a page.', 'performant-llms-txt' ),
				'no_page'
			);
		}

		if ( 'empty' === $live['md']['state'] ) {
			return self::line(
				'amber',
				__( 'Markdown copies are on, but no page is listed.', 'performant-llms-txt' ),
				LiveCheck::fix( 'md', 'empty', '' ),
				'md_empty'
			);
		}

		if ( in_array( 'unchecked', array_column( $live, 'state' ), true ) ) {
			return self::line(
				'amber',
				__( 'Not checked since the last change.', 'performant-llms-txt' ),
				__( 'Check live files', 'performant-llms-txt' ),
				'unchecked'
			);
		}
		return null;
	}

	/**
	 * Green when every feature that is on is live, else grey.
	 *
	 * @param bool                              $on     Whether llms.txt is on.
	 * @param bool                              $md_on  Whether Markdown copies are on.
	 * @param int                               $bots   How many AI bots are asked to stay away.
	 * @param array<string,array<string,mixed>> $live   The llms, md and robots states ('' when off).
	 * @param array<string,mixed>|null          $record The stored file.
	 * @return array{colour:string,text:string,fix:string,guide:string,key:string}
	 */
	private static function quiet_line( bool $on, bool $md_on, int $bots, array $live, ?array $record ): array {
		$llms_live = ! $on || 'live' === $live['llms']['state'];
		$md_live   = ! $md_on || 'live' === $live['md']['state'];
		$bots_live = ! $bots || 'live' === $live['robots']['state'];
		$full      = Store::full_on() ? Store::get_full() : null;
		if ( null !== $full && ! empty( $full['full_held'] ) ) {
			$full = null;
		}
		$full_live = null === $full || 'live' === $live['full']['state'];
		if ( ( $on || $md_on || $bots || null !== $full ) && $llms_live && $md_live && $bots_live && $full_live ) {
			$sentences = array();
			if ( $on ) {
				$total       = (int) ( $record['total'] ?? 0 );
				$sentences[] = sprintf(
					/* translators: 1: number of pages, 2: the date the file was built. */
					_n( 'llms.txt is live with %1$s page, built %2$s.', 'llms.txt is live with %1$s pages, built %2$s.', $total, 'performant-llms-txt' ),
					number_format_i18n( $total ),
					(string) wp_date( (string) get_option( 'date_format' ), (int) ( $record['built'] ?? 0 ) )
				);
			}
			if ( null !== $full ) {
				$count       = (int) ( $full['full_count'] ?? 0 );
				$sentences[] = sprintf(
					/* translators: 1: number of pages, 2: the date the file was built. */
					_n( 'llms-full.txt is published with %1$s page, built %2$s.', 'llms-full.txt is published with %1$s pages, built %2$s.', $count, 'performant-llms-txt' ),
					number_format_i18n( $count ),
					(string) wp_date( (string) get_option( 'date_format' ), (int) ( $full['full_built'] ?? 0 ) )
				);
			}
			if ( $md_on ) {
				$sentences[] = __( 'Markdown copies are live.', 'performant-llms-txt' );
			}
			if ( $bots ) {
				$sentences[] = sprintf(
					/* translators: %s: number of bots. */
					_n( '%s AI bot is asked to stay away.', '%s AI bots are asked to stay away.', $bots, 'performant-llms-txt' ),
					number_format_i18n( $bots )
				);
			}
			return self::line( 'green', implode( ' ', $sentences ), '', 'live' );
		}

		if ( $on || $md_on || $bots ) {
			return self::line( 'grey', __( 'llms.txt is on.', 'performant-llms-txt' ), '', 'on' );
		}

		return self::line(
			'grey',
			__( 'Nothing is published yet. Build a preview of llms.txt, or choose which AI bots may crawl.', 'performant-llms-txt' ),
			'',
			'nothing'
		);
	}

	/**
	 * The state of a feature that is off: no line applies to it.
	 *
	 * @return array{state:string,detail:string}
	 */
	private static function off(): array {
		return array(
			'state'  => '',
			'detail' => '',
		);
	}

	/**
	 * The amber line for a failed build. A held file is not answering, which the text says.
	 *
	 * @param string $error  The build error.
	 * @param bool   $held   Whether the stored file is held.
	 * @return array{colour:string,text:string,fix:string,guide:string,key:string}
	 */
	private static function build_failed_line( string $error, bool $held ): array {
		if ( $held ) {
			/* translators: %s: the build error. */
			$text = sprintf( __( 'The last rebuild failed: %s. llms.txt is not answering until a rebuild succeeds.', 'performant-llms-txt' ), $error );
		} else {
			/* translators: %s: the build error. */
			$text = sprintf( __( 'The last rebuild failed: %s. The earlier file is still in place.', 'performant-llms-txt' ), $error );
		}
		return self::line( 'amber', $text, '', 'build_failed' );
	}

	/**
	 * The link limit, read as the Builder reads it (its filter and its floor of one).
	 */
	private static function cap(): int {
		return max( 1, (int) apply_filters( 'perfllms_max_links', 2000 ) ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals
	}

	/**
	 * One line with its guide, looked up by key.
	 *
	 * @param string $colour red, amber or grey.
	 * @param string $text   The sentence.
	 * @param string $fix    The fix, or an empty string.
	 * @param string $key    The line's key in GUIDES.
	 * @return array{colour:string,text:string,fix:string,guide:string,key:string}
	 */
	private static function line( string $colour, string $text, string $fix, string $key ): array {
		// The map is empty today; the typed copy stops PHPStan reading it as a fixed empty array.
		/**
		 * The guide map, as a string map.
		 *
		 * @var array<string,string> $guides
		 */
		$guides = self::GUIDES;
		return array(
			'colour' => $colour,
			'text'   => $text,
			'fix'    => $fix,
			'guide'  => $guides[ $key ] ?? '',
			'key'    => $key,
		);
	}
}
