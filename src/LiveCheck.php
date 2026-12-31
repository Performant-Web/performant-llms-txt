<?php
/**
 * The live check (SPEC F6): states of each feature, and the request for llms.txt.
 *
 * @package Performant\LlmsTxt
 */

namespace Performant\LlmsTxt;

use Performant\LlmsTxt\Core\Http;
use Performant\LlmsTxt\Core\State;
use Performant\LlmsTxt\Robots\Rules;

/**
 * Keeps `live` in `perfllms_state`: a map from llms, md and robots to state, detail and time.
 */
final class LiveCheck {

	public const FEATURES = array( 'llms', 'md', 'robots', 'full' );

	/**
	 * Set a feature's stored state to `unchecked`.
	 *
	 * @param string $feature llms, md or robots.
	 */
	public static function mark_unchecked( string $feature ): void {
		if ( ! in_array( $feature, self::FEATURES, true ) ) {
			return;
		}
		$live             = (array) State::value( 'live', array() );
		$live[ $feature ] = array(
			'state'  => 'unchecked',
			'detail' => '',
			'time'   => time(),
		);
		State::update( array( 'live' => $live ) );
	}

	/**
	 * A feature's stored state, or `unchecked` when none is stored.
	 *
	 * @param string $feature llms, md or robots.
	 * @return array{state:string,detail:string,time:int}
	 */
	public static function stored( string $feature ): array {
		$live = (array) State::value( 'live', array() );
		$one  = isset( $live[ $feature ] ) && is_array( $live[ $feature ] ) ? $live[ $feature ] : array();
		return array(
			'state'  => (string) ( $one['state'] ?? 'unchecked' ),
			'detail' => (string) ( $one['detail'] ?? '' ),
			'time'   => (int) ( $one['time'] ?? 0 ),
		);
	}

	/**
	 * Check every feature that is on and return the states. llms.txt and the copy each make at most one request.
	 *
	 * @return array<string,array<string,mixed>>
	 */
	public static function run(): array {
		$copy = self::copy_post();
		if ( null === self::computed( 'llms' ) ) {
			self::check( 'llms', home_url( '/llms.txt' ) );
		}
		if ( null !== $copy && null === self::computed( 'md', $copy ) ) {
			self::check( 'md', Router::copy_url( $copy ) );
		}
		if ( null === self::computed( 'robots' ) ) {
			self::check( 'robots', RobotsCheck::url() );
		}
		if ( null === self::computed( 'full' ) ) {
			self::check( 'full', home_url( '/llms-full.txt' ) );
		}
		return self::build_states( $copy );
	}

	/**
	 * Ask the site for one address and store the answer for its feature.
	 *
	 * @param string $feature llms, md or robots.
	 * @param string $url     The site's own address for that feature.
	 */
	private static function check( string $feature, string $url ): void {
		$response = Http::get(
			$url,
			array(
				'purpose'     => 'live_check',
				'timeout'     => 5,
				'retries'     => 0,
				'redirection' => 0,
			)
		);

		$result = 'robots' === $feature ? RobotsCheck::classify( $response ) : self::classify( $response, $feature );
		$live   = (array) State::value( 'live', array() );

		$live[ $feature ] = array(
			'state'  => $result[0],
			'detail' => $result[1],
			'time'   => time(),
		);
		State::update( array( 'live' => $live ) );
	}

	/**
	 * SPEC F6, lines 5 to 9 of the first table. The expected header value is the feature's name.
	 *
	 * @param array<string,mixed>|\WP_Error $response The answer.
	 * @param string                        $feature  llms or md.
	 * @return array{0:string,1:string} State and detail.
	 */
	private static function classify( $response, string $feature ): array {
		if ( is_wp_error( $response ) ) {
			return array( 'failed', $response->get_error_message() );
		}
		$code = (int) wp_remote_retrieve_response_code( $response );
		if ( 401 === $code || 407 === $code ) {
			return array( 'failed', (string) $code );
		}
		if ( 200 === $code && wp_remote_retrieve_header( $response, 'x-performant-llms' ) === $feature ) {
			return array( 'live', '' );
		}
		// A copy's address ends in .md and cannot be a file in the way.
		$names = array(
			'llms' => 'llms.txt',
			'full' => 'llms-full.txt',
		);
		$file  = isset( $names[ $feature ] ) ? self::file_in_way( $names[ $feature ] ) : null;
		if ( $file ) {
			return array( 'file', $file['path'] . ', ' . wp_date( (string) get_option( 'date_format' ), $file['modified'] ) );
		}
		return 200 === $code ? array( 'other', '' ) : array( 'not_found', (string) $code );
	}

	/**
	 * The copy the live check asks for: the newest listed post. Asked only when copies are on and the
	 * permalinks are not Plain, since those states need no post; so Listed::newest() runs at most once per call.
	 */
	private static function copy_post(): ?\WP_Post {
		if ( '1' !== (string) get_option( 'perfllms_md_on' ) || '' === (string) get_option( 'permalink_structure' ) ) {
			return null;
		}
		return Listed::newest();
	}

	/**
	 * Off, plain or empty, which are worked out and never stored; null when the feature is checkable.
	 * The copy is the post from copy_post(), which is null when there is none.
	 *
	 * @param string        $feature llms, md or robots.
	 * @param \WP_Post|null $copy    The newest listed post.
	 */
	private static function computed( string $feature, ?\WP_Post $copy = null ): ?string {
		if ( 'llms' === $feature && '1' !== (string) get_option( 'perfllms_llms_on' ) ) {
			return 'off';
		}
		if ( 'md' === $feature && '1' !== (string) get_option( 'perfllms_md_on' ) ) {
			return 'off';
		}
		if ( 'full' === $feature && '1' !== (string) get_option( 'perfllms_full_on' ) ) {
			return 'off';
		}
		if ( 'robots' === $feature ) {
			// No `plain` or `empty` line: robots.txt does not depend on permalinks or on a listed post.
			return Rules::keys() ? null : 'off';
		}
		if ( '' === (string) get_option( 'permalink_structure' ) ) {
			return 'plain';
		}
		if ( 'md' === $feature && null === $copy ) {
			return 'empty';
		}
		return null;
	}

	/**
	 * The state of every feature.
	 *
	 * @return array<string,array{state:string,label:string,detail:string,fix:string,time:?int}>
	 */
	public static function states(): array {
		return self::build_states( self::copy_post() );
	}

	/**
	 * The state of every feature, given the newest listed post (null when there is none).
	 *
	 * @param \WP_Post|null $copy The newest listed post.
	 * @return array<string,array{state:string,label:string,detail:string,fix:string,time:?int}>
	 */
	private static function build_states( ?\WP_Post $copy ): array {
		$all = array();
		foreach ( self::FEATURES as $feature ) {
			$computed = self::computed( $feature, $copy );
			$stored   = self::stored( $feature );
			$state    = $computed ?? $stored['state'];
			$detail   = null === $computed ? $stored['detail'] : '';
			$has_time = null === $computed && $stored['time'] > 0;

			$all[ $feature ] = array(
				'state'  => $state,
				'label'  => self::label( $state ),
				'detail' => $detail,
				'fix'    => self::fix( $feature, $state, $detail ),
				'time'   => $has_time ? $stored['time'] : null,
			);
			if ( 'robots' === $feature ) {
				$all[ $feature ]['block'] = in_array( $state, array( 'not_root', 'file', 'missing' ), true ) ? Rules::block( Rules::keys() ) : '';
			}
		}
		return $all;
	}

	/**
	 * The "Shown as" text of a state.
	 *
	 * @param string $state The state.
	 */
	public static function label( string $state ): string {
		$labels = array(
			'off'       => __( 'Off', 'performant-llms-txt' ),
			'plain'     => __( 'Needs permalinks', 'performant-llms-txt' ),
			'empty'     => __( 'No page is listed', 'performant-llms-txt' ),
			'unchecked' => __( 'Not checked', 'performant-llms-txt' ),
			'failed'    => __( 'Could not check', 'performant-llms-txt' ),
			'live'      => __( 'Live', 'performant-llms-txt' ),
			'file'      => __( 'A file is in the way', 'performant-llms-txt' ),
			'other'     => __( 'Something else is answering', 'performant-llms-txt' ),
			'not_found' => __( 'Not reachable', 'performant-llms-txt' ),
			'not_root'  => __( 'Not at the root', 'performant-llms-txt' ),
			'missing'   => __( 'Rules not found', 'performant-llms-txt' ),
		);
		return $labels[ $state ] ?? $state;
	}

	/**
	 * The fix shown for a state.
	 *
	 * @param string $feature llms, md or robots.
	 * @param string $state   The state.
	 * @param string $detail  The stored detail (an error or a code for `failed`).
	 */
	public static function fix( string $feature, string $state, string $detail ): string {
		if ( 'robots' === $feature && in_array( $state, array( 'live', 'not_root', 'file', 'missing' ), true ) ) {
			return RobotsCheck::fix( $state, $detail );
		}
		// The other texts are the same for llms.txt and the copies (SPEC F6 gives one fix per line).
		switch ( $state ) {
			case 'plain':
				return __( 'Settings → Permalinks: choose any structure other than Plain', 'performant-llms-txt' );
			case 'empty':
				return __( 'Choose post types on the llms.txt tab, or publish a page', 'performant-llms-txt' );
			case 'unchecked':
				return __( 'Check live files', 'performant-llms-txt' );
			case 'failed':
				if ( '401' === $detail ) {
					return __( 'The host asks for a password before WordPress loads.', 'performant-llms-txt' );
				}
				/* translators: %s: the error or status code. */
				return sprintf( __( 'This site could not reach itself: %s. See Site Health → Status → loopback requests.', 'performant-llms-txt' ), $detail );
			case 'file':
				if ( 'full' === $feature ) {
					return __( "The web server answers with that file and never asks WordPress. Delete or rename it, or switch off the llms-full.txt feature of the plugin that wrote it. This plugin does not change files it didn't make.", 'performant-llms-txt' );
				}
				return __( "The web server answers with that file and never asks WordPress. Delete or rename it, or switch off the llms.txt feature of the plugin that wrote it. This plugin does not change files it didn't make.", 'performant-llms-txt' );
			case 'other':
				return __( 'Another plugin, a cache or the server answers this address first. If another plugin makes an llms.txt, use one of the two: switch that feature off there, or switch this one off.', 'performant-llms-txt' );
			case 'not_found':
				return __( 'The request did not reach WordPress, or was refused. Check the rules of your security and caching plugins for .txt and .md addresses, then your host\'s.', 'performant-llms-txt' );
		}
		return '';
	}

	/**
	 * The folder the site is served from. Dev-only filter: the lab points it at a temporary folder.
	 */
	public static function site_folder(): string {
		if ( ! function_exists( 'get_home_path' ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
		}
		return (string) apply_filters( 'perfllms_site_folder', get_home_path() );
	}

	/**
	 * A file of that name in the site folder. Only reads; never writes, moves or deletes.
	 *
	 * @param string $name File name, e.g. llms.txt.
	 * @return array{path:string,modified:int}|null
	 */
	public static function file_in_way( string $name ): ?array {
		$path = trailingslashit( self::site_folder() ) . $name;
		if ( ! is_file( $path ) ) {
			return null;
		}
		return array(
			'path'     => $path,
			'modified' => (int) filemtime( $path ),
		);
	}
}
