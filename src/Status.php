<?php
/**
 * The status header's lines (SPEC F8): the first matching line, top to bottom.
 *
 * @package Performant\LlmsTxt
 */

namespace Performant\LlmsTxt;

use Performant\LlmsTxt\Core\State;
use Performant\LlmsTxt\LlmsTxt\Store;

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
	 * @return array{colour:string,text:string,fix:string,guide:string}
	 */
	public static function header(): array {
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

		$on = '1' === (string) get_option( 'perfllms_llms_on' );
		if ( $on && '' === (string) get_option( 'permalink_structure' ) ) {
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

		$live = $on ? LiveCheck::stored( 'llms' ) : array(
			'state'  => '',
			'detail' => '',
		);
		if ( in_array( $live['state'], array( 'file', 'other', 'not_found', 'failed' ), true ) ) {
			return self::line(
				'amber',
				/* translators: %s: the state as shown, e.g. Not reachable. */
				sprintf( __( 'llms.txt is not live: %s.', 'performant-llms-txt' ), LiveCheck::label( $live['state'] ) ),
				LiveCheck::fix( 'llms', $live['state'], $live['detail'] ),
				'not_live'
			);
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

		if ( $on && null !== $record && 0 === (int) ( $record['total'] ?? 0 ) ) {
			return self::line(
				'amber',
				__( 'llms.txt lists no page.', 'performant-llms-txt' ),
				__( 'Choose post types on this tab, or publish a page.', 'performant-llms-txt' ),
				'no_page'
			);
		}

		if ( $on && 'unchecked' === $live['state'] ) {
			return self::line(
				'amber',
				__( 'Not checked since the last change.', 'performant-llms-txt' ),
				__( 'Check live files', 'performant-llms-txt' ),
				'unchecked'
			);
		}

		if ( $on && 'live' === $live['state'] ) {
			$total = (int) ( $record['total'] ?? 0 );
			return self::line(
				'green',
				sprintf(
					/* translators: 1: number of pages, 2: the date the file was built. */
					_n( 'llms.txt is live with %1$s page, built %2$s.', 'llms.txt is live with %1$s pages, built %2$s.', $total, 'performant-llms-txt' ),
					number_format_i18n( $total ),
					(string) wp_date( (string) get_option( 'date_format' ), (int) ( $record['built'] ?? 0 ) )
				),
				'',
				'live'
			);
		}

		if ( $on ) {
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
	 * The amber line for a failed build. A held file is not answering, which the text says.
	 *
	 * @param string $error  The build error.
	 * @param bool   $held   Whether the stored file is held.
	 * @return array{colour:string,text:string,fix:string,guide:string}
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
	 * @return array{colour:string,text:string,fix:string,guide:string}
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
		);
	}
}
