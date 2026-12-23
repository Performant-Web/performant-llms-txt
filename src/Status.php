<?php
/**
 * The status header's lines (SPEC F8): the first matching line, top to bottom.
 *
 * @package Performant\LlmsTxt
 */

namespace Performant\LlmsTxt;

use Performant\LlmsTxt\Core\Diagnostics;
use Performant\LlmsTxt\Core\Settings;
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
		);
		return self::live_line( $live, $record ) ?? self::quiet_line( $on, $md_on, $bots, $live, $record );
	}

	/**
	 * The diagnostics block's Plugin fields (SPEC F8, CORE C8), label to value. Nothing that could hold an address,
	 * a path, a title or the summary's text: counts, keys, times and yes/no only.
	 *
	 * @param array<string,array<string,mixed>>|null $states The live states, when the caller has them.
	 * @param array<string,string>|null              $header The header, when the caller has it.
	 * @return array<string,string>
	 */
	public static function diagnostics( ?array $states = null, ?array $header = null ): array {
		$settings = Settings::get();
		$blocked  = array_map( 'strval', (array) $settings['blocked'] );
		$record   = Store::get();
		$states   = $states ?? LiveCheck::states();
		$header   = $header ?? self::header( $states );
		$fields   = array(
			'Plugin version'  => PERFLLMS_VERSION,
			'DB version'      => (string) get_option( 'perfllms_db_version', '' ),
			'llms.txt'        => self::on_off( '1' === (string) get_option( 'perfllms_llms_on' ) ),
			'Markdown copies' => self::on_off( '1' === (string) get_option( 'perfllms_md_on' ) ),
			'AI bot rules'    => self::on_off( (bool) $blocked ),
		);
		foreach ( $states as $feature => $one ) {
			$time = $one['time'];
			$name = 'md' === $feature ? 'markdown' : $feature;

			$fields[ 'Live ' . $name ] = $one['state'] . ', ' . ( $time ? gmdate( 'Y-m-d\TH:i:s\Z', $time ) : 'never' );
		}
		if ( null === $record ) {
			$fields['File'] = 'no file built';
		} else {
			$fields['File entries']     = (string) (int) ( $record['total'] ?? 0 );
			$fields['File built UTC']   = gmdate( 'Y-m-d\TH:i:s\Z', (int) ( $record['built'] ?? 0 ) );
			$fields['File cap reached'] = Diagnostics::yes_no( ! empty( $record['capped'] ) );
		}
		return $fields + array(
			'Post types'                => implode( ', ', array_map( 'strval', (array) $settings['types'] ) ),
			'Left-out pages'            => (string) count( (array) $settings['left_out'] ),
			'Ticked bots'               => $blocked ? implode( ', ', $blocked ) : 'none',
			'Read rows'                 => self::read_rows(),
			'Permalinks Plain'          => Diagnostics::yes_no( '' === (string) get_option( 'permalink_structure' ) ),
			'SEO plugin'                => SeoPlugins::detected(),
			'llms.txt in site folder'   => Diagnostics::yes_no( null !== LiveCheck::file_in_way( 'llms.txt' ) ),
			'robots.txt in site folder' => Diagnostics::yes_no( null !== LiveCheck::file_in_way( 'robots.txt' ) ),
			'Keep data'                 => self::on_off( (bool) $settings['keep_data'] ),
			'Summary set'               => Diagnostics::yes_no( '' !== (string) $settings['summary'] ),
			'Status'                    => $header['colour'] . ' ' . $header['key'],
		);
	}

	/**
	 * The whole block, as the screen's foot shows it.
	 *
	 * @param array<string,array<string,mixed>>|null $states The live states, when the caller has them.
	 * @param array<string,string>|null              $header The header, when the caller has it.
	 */
	public static function diagnostics_text( ?array $states = null, ?array $header = null ): string {
		return Diagnostics::text( self::diagnostics( $states, $header ), Jobs::REFRESH );
	}

	/**
	 * Site Health → Info: add our section (the Plugin fields).
	 *
	 * @param mixed $info The sections so far.
	 * @return mixed
	 */
	public static function debug_information( $info ) {
		if ( ! is_array( $info ) ) {
			return $info;
		}
		$fields = array();
		foreach ( self::diagnostics() as $label => $value ) {
			$fields[ sanitize_key( str_replace( ' ', '_', $label ) ) ] = array(
				'label' => $label,
				'value' => $value,
			);
		}
		$info['performant-llms-txt'] = array(
			'label'  => __( 'Performant LLMs.txt', 'performant-llms-txt' ),
			'fields' => $fields,
		);
		return $info;
	}

	/**
	 * Rows in this site's reads table, or why there is no count (no query is made then).
	 */
	private static function read_rows(): string {
		$error = (string) State::value( 'table_error', '' );
		if ( '' !== $error ) {
			return 'table missing: ' . $error;
		}
		global $wpdb;
		$table = $wpdb->prefix . Lifecycle::TABLE;
		$quiet = $wpdb->suppress_errors( true );
		$count = $wpdb->get_var( "SELECT COUNT(*) FROM `{$table}`" ); // phpcs:ignore WordPress.DB
		$wpdb->suppress_errors( $quiet );
		return null === $count ? 'table missing' : (string) (int) $count;
	}

	/**
	 * On or off.
	 *
	 * @param bool $value The fact.
	 */
	private static function on_off( bool $value ): string {
		return $value ? 'on' : 'off';
	}

	/**
	 * The amber lines from not live to unchecked, in SPEC F8's order, or null when none applies.
	 *
	 * @param array<string,array<string,mixed>> $live   The llms, md and robots states ('' when off).
	 * @param array<string,mixed>|null          $record The stored file.
	 * @return array{colour:string,text:string,fix:string,guide:string,key:string}|null
	 */
	private static function live_line( array $live, ?array $record ): ?array {
		$names = array(
			'llms'   => __( 'llms.txt', 'performant-llms-txt' ),
			'md'     => __( 'Markdown copies', 'performant-llms-txt' ),
			'robots' => __( 'The AI bot rules', 'performant-llms-txt' ),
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
					/* translators: 1: the feature, llms.txt, Markdown copies or The AI bot rules, 2: the state as shown, e.g. Not reachable. */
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
		if ( ( $on || $md_on || $bots ) && $llms_live && $md_live && $bots_live ) {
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
