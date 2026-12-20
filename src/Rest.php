<?php
/**
 * The milestone-1 REST routes (SPEC §9).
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
	 * GET /status.
	 */
	public static function status(): WP_REST_Response {
		return new WP_REST_Response(
			array(
				'build'  => Jobs::build_status(),
				'header' => Status::header(),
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
		return self::answer( array( 'settings' => $saved ), $changed );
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
