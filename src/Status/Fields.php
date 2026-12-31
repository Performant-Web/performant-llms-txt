<?php
/**
 * The diagnostics block's content and the Site Health section (SPEC F8, CORE C8): the Plugin fields.
 *
 * @package Performant\LlmsTxt
 */

namespace Performant\LlmsTxt\Status;

use Performant\LlmsTxt\Core\Diagnostics;
use Performant\LlmsTxt\Core\Settings;
use Performant\LlmsTxt\Core\State;
use Performant\LlmsTxt\Integrations;
use Performant\LlmsTxt\Jobs;
use Performant\LlmsTxt\Lifecycle;
use Performant\LlmsTxt\LiveCheck;
use Performant\LlmsTxt\LlmsTxt\Store;
use Performant\LlmsTxt\SeoPlugins;
use Performant\LlmsTxt\SeoPlugins\Others;
use Performant\LlmsTxt\Status;

/**
 * Builds the Plugin fields of the copy-diagnostics block and the Site Health → Info section. Kept apart from the
 * status header so each file has one job; the header's line and these fields read the same state.
 */
final class Fields {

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
		$header   = $header ?? Status::header( $states );
		$fields   = array(
			'Plugin version'  => PERFLLMS_VERSION,
			'DB version'      => (string) get_option( 'perfllms_db_version', '' ),
			'llms.txt'        => self::on_off( '1' === (string) get_option( 'perfllms_llms_on' ) ),
			'Markdown copies' => self::on_off( '1' === (string) get_option( 'perfllms_md_on' ) ),
			'AI bot rules'    => self::on_off( (bool) $blocked ),
			'llms-full.txt'   => self::on_off( Store::full_on() ),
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
			'SEO plugin'                => self::seo_plugins(),
			'Integrations'              => self::integrations(),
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
	 * The detected SEO plugins; SEOPress or AIOSEO with an option we cannot read says so.
	 */
	private static function seo_plugins(): string {
		$detected = SeoPlugins::detected();
		foreach ( array( 'seopress', 'aioseo' ) as $key ) {
			if ( false !== strpos( $detected, $key ) && ! Others::understood( $key ) ) {
				$detected = str_replace( $key, $key . ' (detected, value not understood)', $detected );
			}
		}
		return $detected;
	}

	/**
	 * The detected shop and course plugins; one whose values we cannot read says so.
	 */
	private static function integrations(): string {
		$found = array();
		foreach ( Integrations::detected() as $key ) {
			$found[] = Integrations::understood( $key ) ? $key : $key . ' (detected, value not understood)';
		}
		return $found ? implode( ', ', $found ) : 'none';
	}
}
