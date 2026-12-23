<?php
/**
 * Tests for POST /markdown, the Markdown copies switch (SPEC §9, F4).
 *
 * @package Performant\LlmsTxt
 */

namespace Performant\LlmsTxt\Tests;

use Performant\LlmsTxt\Core\JobRunner;
use Performant\LlmsTxt\Core\State;
use Performant\LlmsTxt\Jobs;
use Performant\LlmsTxt\LiveCheck;
use Performant\LlmsTxt\LlmsTxt\Store;
use WP_REST_Request;
use WP_REST_Server;
use WP_UnitTestCase;

/**
 * Covers Rest::markdown().
 */
class RestMarkdownTest extends WP_UnitTestCase {

	public function set_up() {
		parent::set_up();
		JobRunner::use_backend( 'wp-cron' );
		Jobs::register();
		foreach ( array( 'perfllms_file', 'perfllms_state', 'perfllms_job_build', 'perfllms_llms_on', 'perfllms_md_on' ) as $option ) {
			delete_option( $option );
		}
		$this->set_permalink_structure( '/%postname%/' );
		// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals -- WordPress's own global and hook.
		$GLOBALS['wp_rest_server'] = new WP_REST_Server();
		do_action( 'rest_api_init', $GLOBALS['wp_rest_server'] );
		// phpcs:enable
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
	}

	public function tear_down() {
		JobRunner::stop_all();
		JobRunner::use_backend( '' );
		delete_option( 'perfllms_job_build' );
		parent::tear_down();
	}

	/**
	 * Call POST /markdown with a JSON body.
	 *
	 * @param array<string,mixed> $params The body.
	 */
	private function call( array $params ) {
		$request = new WP_REST_Request( 'POST', '/performant-llms/v1/markdown' );
		$request->set_header( 'content-type', 'application/json' );
		$request->set_body( wp_json_encode( $params ) );
		return rest_do_request( $request );
	}

	public function test_plain_permalinks_is_409_and_stores_nothing() {
		$this->set_permalink_structure( '' );
		$response = $this->call( array( 'on' => true ) );
		$this->assertSame( 409, $response->get_status() );
		$this->assertSame( 'perfllms_plain_permalinks', $response->as_error()->get_error_code() );
		$this->assertSame( 'Settings → Permalinks: choose any structure other than Plain. With Plain, WordPress never receives requests for this address.', $response->as_error()->get_error_message() );
		$this->assertNotSame( '1', (string) get_option( 'perfllms_md_on', '0' ) );
		$this->assertFalse( wp_next_scheduled( 'perfllms_refresh' ) );
	}

	public function test_on_with_llms_off_stores_schedules_and_marks_unchecked_without_a_build() {
		Store::replace( array( 'body' => '# Site' ) );
		$response = $this->call( array( 'on' => true ) );
		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( array( 'on' => true ), $response->get_data() );
		$this->assertSame( '1', (string) get_option( 'perfllms_md_on' ) );
		$this->assertNotFalse( wp_next_scheduled( 'perfllms_refresh' ) );
		$this->assertSame( 'unchecked', LiveCheck::stored( 'md' )['state'] );
		$this->assertFalse( Jobs::build_status()['running'] );
	}

	public function test_on_with_llms_on_and_a_file_asks_for_a_build() {
		Store::replace( array( 'body' => '# Site' ) );
		update_option( 'perfllms_llms_on', '1' );
		$response = $this->call( array( 'on' => true ) );
		$this->assertSame( 202, $response->get_status() );
		$this->assertTrue( $response->get_data()['on'] );
		$this->assertArrayHasKey( 'build', $response->get_data() );
		$this->assertTrue( Jobs::build_status()['running'] );
	}

	public function test_on_with_llms_on_and_no_file_starts_no_build() {
		update_option( 'perfllms_llms_on', '1' );
		$response = $this->call( array( 'on' => true ) );
		$this->assertSame( 200, $response->get_status() );
		$this->assertFalse( Jobs::build_status()['running'] );
	}

	public function test_off_stores_and_unschedules_when_llms_is_off() {
		update_option( 'perfllms_md_on', '1' );
		Jobs::sync_refresh();
		$this->assertNotFalse( wp_next_scheduled( 'perfllms_refresh' ) );
		$response = $this->call( array( 'on' => false ) );
		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( '0', (string) get_option( 'perfllms_md_on' ) );
		$this->assertFalse( wp_next_scheduled( 'perfllms_refresh' ) );
		$this->assertSame( 'unchecked', LiveCheck::stored( 'md' )['state'] );
	}

	public function test_unchanged_value_does_nothing_else() {
		Store::replace( array( 'body' => '# Site' ) );
		update_option( 'perfllms_llms_on', '1' );
		update_option( 'perfllms_md_on', '1' );
		State::update(
			array(
				'live' => array(
					'md' => array(
						'state'  => 'live',
						'detail' => '',
						'time'   => 1,
					),
				),
			)
		);
		$response = $this->call( array( 'on' => true ) );
		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( 'live', LiveCheck::stored( 'md' )['state'] );
		$this->assertFalse( Jobs::build_status()['running'] );
	}

	public function test_missing_or_non_boolean_on_is_400() {
		foreach ( array( array(), array( 'on' => 'maybe' ) ) as $params ) {
			$response = $this->call( $params );
			$this->assertSame( 400, $response->get_status() );
			// WordPress's own codes: missing is rest_missing_callback_param, a wrong type rest_invalid_param.
			$this->assertContains( $response->as_error()->get_error_code(), array( 'rest_missing_callback_param', 'rest_invalid_param' ) );
		}
		$this->assertFalse( get_option( 'perfllms_md_on' ) );
	}
}
