<?php
/**
 * The settings store (CORE C2): one option, one JSON object.
 *
 * @package Performant\LlmsTxt
 */

namespace Performant\LlmsTxt\Core;

use Performant\LlmsTxt\Archives;
use Performant\LlmsTxt\Bots;
use Performant\LlmsTxt\Entries;
use Performant\LlmsTxt\Sections;
use WP_Error;

/**
 * Reads and writes `perfllms_settings`, with defaults and validation. Not autoloaded.
 */
final class Settings {

	public const OPTION = 'perfllms_settings';

	private const MAX_LIST    = 1000;
	private const MAX_SUMMARY = 300;

	/**
	 * The defaults, one per key (SPEC §9).
	 *
	 * @return array<string,mixed>
	 */
	public static function defaults(): array {
		return array(
			'types'       => array( 'page', 'post' ),
			'per_section' => 100,
			'summary'     => '',
			'left_out'    => array(),
			'entries'     => array(),
			'sections'    => array(),
			'archives'    => Archives::defaults(),
			'full'        => 'off',
			'blocked'     => array(),
			'keep_data'   => false,
		);
	}

	/**
	 * Every key, defaults filled in. A stored key with a bad value reads as its default.
	 *
	 * @return array<string,mixed>
	 */
	public static function get(): array {
		$stored   = self::stored();
		$settings = self::defaults();
		foreach ( $settings as $key => $default ) {
			if ( array_key_exists( $key, $stored ) ) {
				$clean = self::validate( $key, self::readable( $key, $stored[ $key ] ) );
				if ( ! is_wp_error( $clean ) ) {
					$settings[ $key ] = $clean;
				}
			}
		}
		return $settings;
	}

	/**
	 * One setting.
	 *
	 * @param string $key Setting key.
	 * @return mixed Null for an unknown key.
	 */
	public static function value( string $key ) {
		return self::get()[ $key ] ?? null;
	}

	/**
	 * Validate and store the given keys: all of them or none.
	 *
	 * @param array<string,mixed> $changes Keys to change; unknown keys are ignored.
	 * @return array<string,mixed>|WP_Error The saved settings.
	 */
	public static function update( array $changes ) {
		$settings = self::get();
		foreach ( array_intersect_key( $changes, $settings ) as $key => $raw ) {
			$clean = self::validate( (string) $key, $raw );
			if ( is_wp_error( $clean ) ) {
				return $clean;
			}
			$settings[ $key ] = $clean;
		}
		update_option( self::OPTION, wp_json_encode( $settings ), false );
		return $settings;
	}

	/**
	 * A stored bot key that a plugin update took off the list is ignored, not a reason to lose the others.
	 *
	 * @param string $key Setting key.
	 * @param mixed  $raw Stored value.
	 * @return mixed
	 */
	private static function readable( string $key, $raw ) {
		if ( 'blocked' === $key && is_array( $raw ) ) {
			return array_values( array_intersect( $raw, Bots::keys() ) );
		}
		return $raw;
	}

	/**
	 * The stored object, or an empty array when missing or not a JSON object.
	 *
	 * @return array<string,mixed>
	 */
	private static function stored(): array {
		$raw = get_option( self::OPTION, '' );
		if ( ! is_string( $raw ) ) {
			return array();
		}
		$data = json_decode( $raw, true );
		return is_array( $data ) ? $data : array();
	}

	/**
	 * Check one value.
	 *
	 * @param string $key Setting key.
	 * @param mixed  $raw Value to check.
	 * @return mixed|WP_Error The clean value.
	 */
	private static function validate( string $key, $raw ) {
		switch ( $key ) {
			case 'types':
				return self::validate_types( $raw );
			case 'per_section':
				$ok = is_int( $raw ) || ( is_string( $raw ) && ctype_digit( $raw ) );
				if ( $ok && (int) $raw >= 1 && (int) $raw <= 1000 ) {
					return (int) $raw;
				}
				return self::invalid( __( 'Links per section must be a number from 1 to 1,000.', 'performant-llms-txt' ) );
			case 'summary':
				$text = is_string( $raw ) ? sanitize_text_field( $raw ) : null;
				if ( null !== $text && mb_strlen( $text ) <= self::MAX_SUMMARY ) {
					return $text;
				}
				return self::invalid( __( 'The summary can be 300 characters at most.', 'performant-llms-txt' ) );
			case 'left_out':
				return self::validate_left_out( $raw );
			case 'entries':
				return Entries::sanitize( $raw );
			case 'sections':
				return Sections::sanitize( $raw );
			case 'archives':
				return Archives::sanitize( $raw );
			case 'full':
				if ( in_array( $raw, array( 'off', 'preview', 'on' ), true ) ) {
					return $raw;
				}
				return self::invalid( __( 'Use off, preview or on.', 'performant-llms-txt' ) );
			case 'blocked':
				return self::validate_blocked( $raw );
			case 'keep_data':
				if ( is_bool( $raw ) ) {
					return $raw;
				}
				return self::invalid( __( 'Keep data must be on or off.', 'performant-llms-txt' ) );
		}
		return self::invalid( __( 'Unknown setting.', 'performant-llms-txt' ) );
	}

	/**
	 * Post type names: public, and not attachment.
	 *
	 * @param mixed $raw Value to check.
	 * @return string[]|WP_Error
	 */
	private static function validate_types( $raw ) {
		if ( ! is_array( $raw ) ) {
			return self::invalid( __( 'The post types must be a list.', 'performant-llms-txt' ) );
		}
		foreach ( $raw as $name ) {
			$object = is_string( $name ) ? get_post_type_object( $name ) : null;
			if ( ! $object || ! $object->public || 'attachment' === $name ) {
				/* translators: %s: a post type name. */
				return self::invalid( sprintf( __( '“%s” is not a public post type.', 'performant-llms-txt' ), is_scalar( $name ) ? (string) $name : '' ) );
			}
		}
		return array_values( array_unique( $raw ) );
	}

	/**
	 * Keys of the bot list, duplicates removed, in the list's order.
	 *
	 * @param mixed $raw Value to check.
	 * @return string[]|WP_Error
	 */
	private static function validate_blocked( $raw ) {
		if ( ! is_array( $raw ) || array_filter( $raw, 'is_string' ) !== $raw ) {
			return self::invalid( __( 'The blocked list must be a list of bot keys.', 'performant-llms-txt' ) );
		}
		$unknown = array_diff( $raw, Bots::keys() );
		if ( $unknown ) {
			/* translators: %s: a bot key. */
			return new WP_Error( 'perfllms_unknown_bot', sprintf( __( 'This bot is not on the list: %s.', 'performant-llms-txt' ), reset( $unknown ) ), array( 'status' => 400 ) );
		}
		return array_values( array_intersect( Bots::keys(), $raw ) );
	}

	/**
	 * Positive post IDs, duplicates removed, order kept.
	 *
	 * @param mixed $raw Value to check.
	 * @return int[]|WP_Error
	 */
	private static function validate_left_out( $raw ) {
		$message = __( 'The left-out list must be up to 1,000 post IDs.', 'performant-llms-txt' );
		if ( ! is_array( $raw ) || count( $raw ) > self::MAX_LIST ) {
			return self::invalid( $message );
		}
		foreach ( $raw as $id ) {
			if ( ! is_int( $id ) || $id < 1 ) {
				return self::invalid( $message );
			}
		}
		$ids = array_values( array_unique( $raw ) );
		return $ids;
	}

	/**
	 * The validation error.
	 *
	 * @param string $message Plain-words message.
	 */
	private static function invalid( string $message ): WP_Error {
		return new WP_Error( 'perfllms_invalid', $message, array( 'status' => 400 ) );
	}
}
