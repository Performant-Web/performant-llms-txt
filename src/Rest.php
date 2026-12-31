<?php
/**
 * The plugin's REST routes (SPEC §9).
 *
 * @package Performant\LlmsTxt
 */

namespace Performant\LlmsTxt;

use Performant\LlmsTxt\Core\Rest as Base;
use Performant\LlmsTxt\Core\Settings;
use Performant\LlmsTxt\LlmsTxt\Store;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;

/**
 * The routes for actions and progress. A call that started a build answers 202; every other success 200.
 */
final class Rest {

	/**
	 * Register the routes on rest_api_init.
	 */
	public static function register(): void {
		Base::route( 'build', 'POST', array( self::class, 'build' ) );
		Base::route( 'build/cancel', 'POST', array( self::class, 'cancel' ) );
		Base::route( 'check', 'POST', array( self::class, 'check' ) );
		Base::route( 'status', 'GET', array( self::class, 'status' ) );
		Base::route(
			'llms',
			'POST',
			array( self::class, 'llms' ),
			array(
				'types'       => array(
					'type'  => 'array',
					'items' => array( 'type' => 'string' ),
				),
				'per_section' => array( 'type' => 'integer' ),
				'summary'     => array( 'type' => 'string' ),
				'on'          => array( 'type' => 'boolean' ),
			)
		);
		Base::route(
			'markdown',
			'POST',
			array( self::class, 'markdown' ),
			array(
				'on' => array(
					'type'     => 'boolean',
					'required' => true,
				),
			)
		);
		Base::route(
			'left-out',
			'POST',
			array( self::class, 'leave_out' ),
			array(
				'page' => array(
					'type'     => 'string',
					'required' => true,
				),
			)
		);
		Base::route( 'left-out/(?P<id>\d+)', 'DELETE', array( self::class, 'put_back' ) );
		Base::route(
			'entries',
			'POST',
			array( self::class, 'save_entry' ),
			array(
				'page'  => array(
					'type'     => 'string',
					'required' => true,
				),
				'title' => array(
					'type'    => 'string',
					'default' => '',
				),
				'note'  => array(
					'type'    => 'string',
					'default' => '',
				),
			)
		);
		Base::route(
			'sections',
			'POST',
			array( self::class, 'save_sections' ),
			array(
				'sections' => array(
					'type'     => 'array',
					'required' => true,
				),
			)
		);
		Base::route(
			'archives',
			'POST',
			array( self::class, 'save_archives' ),
			array(
				'on'           => array( 'type' => 'boolean' ),
				'taxonomies'   => array(
					'type'  => 'array',
					'items' => array( 'type' => 'string' ),
				),
				'per_taxonomy' => array( 'type' => 'integer' ),
				'posts_page'   => array( 'type' => 'boolean' ),
			)
		);
		Base::route(
			'full',
			'POST',
			array( self::class, 'save_full' ),
			array(
				'mode' => array(
					'type'     => 'string',
					'required' => true,
				),
			)
		);
		Base::route( 'entries/(?P<id>\d+)', 'DELETE', array( self::class, 'remove_entry' ) );
		Base::route(
			'bots',
			'POST',
			array( self::class, 'bots' ),
			array(
				'blocked' => array(
					'type'     => 'array',
					'items'    => array( 'type' => 'string' ),
					'required' => true,
				),
			)
		);
		Base::route(
			'settings',
			'POST',
			array( self::class, 'settings' ),
			array(
				'keep_data' => array(
					'type'     => 'boolean',
					'required' => true,
				),
			)
		);
	}

	/**
	 * POST /build.
	 *
	 * @return WP_REST_Response|WP_Error
	 */
	public static function build() {
		if ( ! Jobs::start_build() ) {
			return Base::error( 'perfllms_busy', __( 'A build is already running.', 'performant-llms-txt' ), 409 );
		}
		return new WP_REST_Response( array( 'build' => 'started' ), 202 );
	}

	/**
	 * POST /build/cancel.
	 */
	public static function cancel(): WP_REST_Response {
		return new WP_REST_Response( array( 'cancelled' => Jobs::cancel_build() ) );
	}

	/**
	 * POST /check: the live check, run in this request.
	 */
	public static function check(): WP_REST_Response {
		if ( function_exists( 'set_time_limit' ) ) {
			@set_time_limit( 15 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- not allowed on some hosts.
		}
		return new WP_REST_Response( array( 'live' => LiveCheck::run() ) );
	}

	/**
	 * GET /status.
	 */
	public static function status(): WP_REST_Response {
		return new WP_REST_Response(
			array(
				'build'  => Jobs::build_status(),
				'header' => Status::header(),
				'live'   => LiveCheck::states(),
			)
		);
	}

	/**
	 * POST /llms.
	 *
	 * @param WP_REST_Request $request The request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function llms( WP_REST_Request $request ) {
		$switch = null;
		if ( isset( $request['on'] ) ) {
			$switch = self::check_switch( (bool) $request['on'] );
			if ( is_wp_error( $switch ) ) {
				return $switch;
			}
		}
		$before  = Settings::get();
		$params  = $request->get_params();
		$changes = array_intersect_key( $params, array_flip( array( 'types', 'per_section', 'summary' ) ) );
		$saved   = Settings::update( $changes );
		if ( is_wp_error( $saved ) ) {
			return $saved;
		}
		$changed = false;
		foreach ( array_keys( $changes ) as $key ) {
			$changed = $changed || $before[ $key ] !== $saved[ $key ];
		}
		if ( true === $switch ) {
			return self::switch_on( $saved );
		}
		if ( false === $switch ) {
			self::switch_off();
		}
		return self::answer( array( 'settings' => $saved ), $changed && false !== $switch );
	}

	/**
	 * Decide what the `on` argument asks for, refusing before anything is stored.
	 *
	 * @param bool $on The requested state.
	 * @return true|false|null|WP_Error True to switch on, false to switch off, null for no change.
	 */
	private static function check_switch( bool $on ) {
		$is_on = '1' === (string) get_option( 'perfllms_llms_on' );
		if ( $on === $is_on ) {
			return null;
		}
		if ( ! $on ) {
			return false;
		}
		if ( self::is_plain() ) {
			return self::plain_error();
		}
		if ( null === Store::get() ) {
			return Base::error( 'perfllms_no_file', __( 'There is no llms.txt yet. Build a preview first.', 'performant-llms-txt' ), 409 );
		}
		return true;
	}

	/**
	 * Publish: hold the file, build, and let the first build that ends make it servable.
	 *
	 * @param array<string,mixed> $saved The saved settings.
	 */
	private static function switch_on( array $saved ): WP_REST_Response {
		update_option( 'perfllms_llms_on', '1' );
		Store::hold();
		$build = Jobs::request_build();
		LiveCheck::mark_unchecked( 'llms' );
		Jobs::sync_refresh();
		return new WP_REST_Response(
			array(
				'settings' => $saved,
				'build'    => $build,
			),
			202
		);
	}

	/**
	 * Unpublish: the file stays, nothing answers, no build starts.
	 */
	private static function switch_off(): void {
		update_option( 'perfllms_llms_on', '0' );
		LiveCheck::mark_unchecked( 'llms' );
		Jobs::sync_refresh();
	}

	/**
	 * POST /markdown: the Markdown copies switch (SPEC F4). Builds when llms.txt is on, since its links change.
	 *
	 * @param WP_REST_Request $request The request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function markdown( WP_REST_Request $request ) {
		$on    = (bool) $request['on'];
		$is_on = '1' === (string) get_option( 'perfllms_md_on' );
		if ( $is_on === $on ) {
			return new WP_REST_Response( array( 'on' => $on ) );
		}
		if ( $on && self::is_plain() ) {
			return self::plain_error();
		}
		update_option( 'perfllms_md_on', $on ? '1' : '0', true );
		LiveCheck::mark_unchecked( 'md' );
		Jobs::sync_refresh();
		return self::answer( array( 'on' => $on ), '1' === (string) get_option( 'perfllms_llms_on' ) );
	}

	/**
	 * Whether permalinks are Plain, so WordPress never sees our addresses.
	 */
	private static function is_plain(): bool {
		return '' === (string) get_option( 'permalink_structure' );
	}

	/**
	 * The refusal for a switch while permalinks are Plain (SPEC F3).
	 */
	private static function plain_error(): WP_Error {
		return Base::error( 'perfllms_plain_permalinks', __( 'Settings → Permalinks: choose any structure other than Plain. With Plain, WordPress never receives requests for this address.', 'performant-llms-txt' ), 409 );
	}

	/**
	 * POST /left-out.
	 *
	 * @param WP_REST_Request $request The request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function leave_out( WP_REST_Request $request ) {
		$result = Listed::leave_out( (string) $request['page'] );
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		return self::answer( array( 'left_out' => $result['left_out'] ), $result['changed'] );
	}

	/**
	 * DELETE /left-out/<id>.
	 *
	 * @param WP_REST_Request $request The request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function put_back( WP_REST_Request $request ) {
		$result = Listed::put_back( (int) $request['id'] );
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		return self::answer( array( 'left_out' => $result['left_out'] ), true );
	}

	/**
	 * POST /entries: an own title and note for a page (SPEC F10).
	 *
	 * @param WP_REST_Request $request The request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function save_entry( WP_REST_Request $request ) {
		$result = Entries::save( (string) $request['page'], (string) $request['title'], (string) $request['note'] );
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		return self::answer( array( 'entries' => count( $result ) ), true );
	}

	/**
	 * POST /sections: replaces the whole list of hand-written sections (SPEC F11).
	 *
	 * @param WP_REST_Request $request The request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function save_sections( WP_REST_Request $request ) {
		$before = Sections::get();
		$result = Sections::save( $request['sections'] );
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		return self::answer( array( 'sections' => $result ), $before !== $result );
	}

	/**
	 * POST /archives: the term archives and the posts page in llms.txt (SPEC F13). Missing keys keep their stored value.
	 *
	 * @param WP_REST_Request $request The request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function save_archives( WP_REST_Request $request ) {
		$before = Archives::get();
		$value  = $before;
		foreach ( array_keys( $before ) as $key ) {
			if ( null !== $request[ $key ] ) {
				$value[ $key ] = $request[ $key ];
			}
		}
		$bad = Archives::not_public( (array) $value['taxonomies'] );
		if ( null !== $bad ) {
			/* translators: %s: a taxonomy name. */
			return new WP_Error( 'perfllms_invalid', sprintf( __( '%s is not a public taxonomy.', 'performant-llms-txt' ), $bad ), array( 'status' => 400 ) );
		}
		$saved = Settings::update( array( 'archives' => $value ) );
		if ( is_wp_error( $saved ) ) {
			return $saved;
		}
		return self::answer( array( 'archives' => $saved['archives'] ), $before !== $saved['archives'] );
	}

	/**
	 * POST /full: preview starts a build; on publishes; off deletes the stored text (SPEC F12).
	 *
	 * @param WP_REST_Request $request The request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function save_full( WP_REST_Request $request ) {
		$mode = (string) $request['mode'];
		if ( 'on' === $mode ) {
			return self::publish_full();
		}
		if ( ! in_array( $mode, array( 'off', 'preview' ), true ) ) {
			return new WP_Error( 'perfllms_invalid', __( 'Use off, preview or on.', 'performant-llms-txt' ), array( 'status' => 400 ) );
		}
		$saved = Settings::update( array( 'full' => $mode ) );
		if ( is_wp_error( $saved ) ) {
			return $saved;
		}
		if ( Store::full_on() ) {
			LiveCheck::mark_unchecked( 'full' );
		}
		if ( 'off' === $mode ) {
			Store::delete_full();
			Jobs::sync_refresh();
			return new WP_REST_Response( array( 'full' => 'off' ) );
		}
		update_option( Store::FULL_ON, '0', true );
		Jobs::sync_refresh();
		return new WP_REST_Response(
			array(
				'full'  => 'preview',
				'build' => Jobs::request_build(),
			),
			202
		);
	}

	/**
	 * POST /full with `on`: hold the stored text, build, and let the build that ends make it servable (SPEC F12).
	 *
	 * @return WP_REST_Response|WP_Error
	 */
	private static function publish_full() {
		if ( self::is_plain() ) {
			return self::plain_error();
		}
		if ( null === Store::get_full() ) {
			return Base::error( 'perfllms_no_file', __( 'There is no llms-full.txt yet. Build a preview first.', 'performant-llms-txt' ), 409 );
		}
		$saved = Settings::update( array( 'full' => 'on' ) );
		if ( is_wp_error( $saved ) ) {
			return $saved;
		}
		update_option( Store::FULL_ON, '1', true );
		LiveCheck::mark_unchecked( 'full' );
		Store::hold_full();
		$build = Jobs::request_build();
		Jobs::sync_refresh();
		return new WP_REST_Response(
			array(
				'full'  => 'on',
				'build' => $build,
			),
			202
		);
	}

	/**
	 * DELETE /entries/<id>.
	 *
	 * @param WP_REST_Request $request The request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function remove_entry( WP_REST_Request $request ) {
		$result = Entries::remove( (int) $request['id'] );
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		return self::answer( array( 'entries' => count( Entries::get() ) ), true );
	}

	/**
	 * POST /bots: the ticked AI bots (SPEC F5). No build; the robots.txt live state starts over when the list changed.
	 *
	 * @param WP_REST_Request $request The request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function bots( WP_REST_Request $request ) {
		$before = Settings::value( 'blocked' );
		$saved  = Settings::update( array( 'blocked' => (array) $request['blocked'] ) );
		if ( is_wp_error( $saved ) ) {
			return $saved;
		}
		if ( $before !== $saved['blocked'] ) {
			LiveCheck::mark_unchecked( 'robots' );
		}
		return new WP_REST_Response( array( 'blocked' => $saved['blocked'] ) );
	}

	/**
	 * POST /settings.
	 *
	 * @param WP_REST_Request $request The request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function settings( WP_REST_Request $request ) {
		$saved = Settings::update( array( 'keep_data' => $request['keep_data'] ) );
		if ( is_wp_error( $saved ) ) {
			return $saved;
		}
		return new WP_REST_Response( array( 'settings' => $saved ) );
	}

	/**
	 * Answer a change: ask for a build when something changed and a file exists (202), else 200.
	 *
	 * @param array<string,mixed> $body    The body.
	 * @param bool                $changed Whether a stored value changed.
	 */
	private static function answer( array $body, bool $changed ): WP_REST_Response {
		if ( $changed && null !== Store::get() ) {
			$body['build'] = Jobs::request_build();
			return new WP_REST_Response( $body, 202 );
		}
		return new WP_REST_Response( $body );
	}
}
