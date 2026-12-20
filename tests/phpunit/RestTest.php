<?php
/**
 * Tests for the REST routes (SPEC §9, F8).
 *
 * @package Performant\LlmsTxt
 */

namespace Performant\LlmsTxt\Tests;

use Performant\LlmsTxt\Core\JobRunner;
use Performant\LlmsTxt\Core\Settings;
use Performant\LlmsTxt\Jobs;
use Performant\LlmsTxt\LlmsTxt\Store;
use Performant\LlmsTxt\Status;
use WP_REST_Request;
use WP_REST_Server;
use WP_UnitTestCase;

/**
 * Covers Rest and Core\Rest, through rest_do_request().
 */
class RestTest extends WP_UnitTestCase {

	private const BASE = '/performant-llms/v1';

	public function set_up() {
		parent::set_up();
		JobRunner::use_backend( 'wp-cron' );
		Jobs::register();
		foreach ( array( 'perfllms_settings', 'perfllms_file', 'perfllms_state', 'perfllms_events', 'perfllms_job_build' ) as $option ) {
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
		remove_all_filters( 'perfllms_capability' );
		parent::tear_down();
	}

	/**
	 * Call a route as the current user.
	 *
	 * @param string              $method Method.
	 * @param string              $route  Route after the base.
	 * @param array<string,mixed> $params JSON body.
	 */
	private function call( string $method, string $route, array $params = array() ) {
		$request = new WP_REST_Request( $method, self::BASE . $route );
		if ( $params ) {
			$request->set_header( 'content-type', 'application/json' );
			$request->set_body( wp_json_encode( $params ) );
		}
		return rest_do_request( $request );
	}

	private function with_file(): void {
		Store::replace( array( 'body' => '# Site' ) );
	}

	/**
	 * The seven routes, with a valid body each.
	 *
	 * @return array<string,array{0:string,1:string,2:array<string,mixed>}>
	 */
	public static function routes(): array {
		return array(
			'build'    => array( 'POST', '/build', array() ),
			'cancel'   => array( 'POST', '/build/cancel', array() ),
			'status'   => array( 'GET', '/status', array() ),
			'llms'     => array( 'POST', '/llms', array( 'per_section' => 5 ) ),
			'left-out' => array( 'POST', '/left-out', array( 'page' => '1' ) ),
			'put-back' => array( 'DELETE', '/left-out/1', array() ),
			'settings' => array( 'POST', '/settings', array( 'keep_data' => true ) ),
		);
	}

	/**
	 * A route refuses as the issue says.
	 *
	 * @dataProvider routes
	 * @param string              $method Method.
	 * @param string              $route  Route.
	 * @param array<string,mixed> $params Body.
	 */
	public function test_logged_out_is_401_and_nothing_is_stored( string $method, string $route, array $params ) {
		wp_set_current_user( 0 );
		$response = $this->call( $method, $route, $params );
		$this->assertSame( 401, $response->get_status() );
		$this->assertFalse( get_option( 'perfllms_settings' ) );
		$this->assertFalse( Jobs::build_status()['running'] );
	}

	/**
	 * A route refuses as the issue says.
	 *
	 * @dataProvider routes
	 * @param string              $method Method.
	 * @param string              $route  Route.
	 * @param array<string,mixed> $params Body.
	 */
	public function test_subscriber_is_403_and_nothing_is_stored( string $method, string $route, array $params ) {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'subscriber' ) ) );
		$response = $this->call( $method, $route, $params );
		$this->assertSame( 403, $response->get_status() );
		$this->assertFalse( get_option( 'perfllms_settings' ) );
		$this->assertFalse( Jobs::build_status()['running'] );
	}

	public function test_capability_filter_lets_an_editor_in() {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );
		$this->assertSame( 403, $this->call( 'GET', '/status' )->get_status() );
		add_filter(
			'perfllms_capability',
			static function () {
				return 'edit_posts';
			}
		);
		$this->assertSame( 200, $this->call( 'GET', '/status' )->get_status() );
	}

	public function test_build_starts_then_is_busy() {
		$this->assertSame( 202, $this->call( 'POST', '/build' )->get_status() );
		$this->assertSame( 'started', $this->call( 'GET', '/status' )->get_data()['build']['running'] ? 'started' : '' );
		$second = $this->call( 'POST', '/build' );
		$this->assertSame( 409, $second->get_status() );
		$this->assertSame( 'perfllms_busy', $second->as_error()->get_error_code() );
	}

	public function test_first_build_body() {
		$this->assertSame( array( 'build' => 'started' ), $this->call( 'POST', '/build' )->get_data() );
	}

	public function test_cancel_with_nothing_running() {
		$response = $this->call( 'POST', '/build/cancel' );
		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( array( 'cancelled' => false ), $response->get_data() );
	}

	public function test_status_shape() {
		$data = $this->call( 'GET', '/status' )->get_data();
		$this->assertArrayHasKey( 'running', $data['build'] );
		$this->assertArrayHasKey( 'progress', $data['build'] );
		$this->assertSame( Status::header(), $data['header'] );
	}

	public function test_llms_invalid_values_are_400_and_change_nothing() {
		$bad = array(
			array( 'per_section' => 0 ),
			array( 'types' => array( 'attachment' ) ),
			array( 'summary' => str_repeat( 'a', 301 ) ),
		);
		foreach ( $bad as $body ) {
			$response = $this->call( 'POST', '/llms', $body );
			$this->assertSame( 400, $response->get_status() );
			$this->assertSame( 'perfllms_invalid', $response->as_error()->get_error_code() );
		}
		$this->assertFalse( get_option( 'perfllms_settings' ) );
	}

	public function test_llms_change_with_a_file_asks_for_a_build() {
		$this->with_file();
		$response = $this->call( 'POST', '/llms', array( 'types' => array( 'page' ) ) );
		$this->assertSame( 202, $response->get_status() );
		$this->assertSame( 'started', $response->get_data()['build'] );
		$this->assertSame( array( 'page' ), Settings::value( 'types' ) );
	}

	public function test_llms_change_without_a_file_is_200() {
		$response = $this->call( 'POST', '/llms', array( 'types' => array( 'page' ) ) );
		$this->assertSame( 200, $response->get_status() );
		$this->assertArrayNotHasKey( 'build', $response->get_data() );
	}

	public function test_llms_no_change_starts_no_build() {
		$this->with_file();
		$response = $this->call( 'POST', '/llms', array( 'per_section' => 100 ) );
		$this->assertSame( 200, $response->get_status() );
		$this->assertArrayNotHasKey( 'build', $response->get_data() );
		$this->assertFalse( Jobs::build_status()['running'] );
	}

	public function test_left_out_unknown_page_is_400() {
		$response = $this->call( 'POST', '/left-out', array( 'page' => '999999' ) );
		$this->assertSame( 400, $response->get_status() );
		$this->assertSame( 'perfllms_not_found', $response->as_error()->get_error_code() );
	}

	public function test_left_out_full_is_409() {
		Settings::update( array( 'left_out' => range( 1000001, 1001000 ) ) );
		$post     = self::factory()->post->create();
		$response = $this->call( 'POST', '/left-out', array( 'page' => (string) $post ) );
		$this->assertSame( 409, $response->get_status() );
		$this->assertSame( 'perfllms_left_out_full', $response->as_error()->get_error_code() );
		$this->assertStringContainsString( '1,000 pages', $response->as_error()->get_error_message() );
	}

	public function test_left_out_adds_and_repeats_without_a_build() {
		$this->with_file();
		$post  = self::factory()->post->create();
		$first = $this->call( 'POST', '/left-out', array( 'page' => (string) $post ) );
		$this->assertSame( 202, $first->get_status() );
		$this->assertSame( array( $post ), $first->get_data()['left_out'] );
		JobRunner::stop_all();
		$again = $this->call( 'POST', '/left-out', array( 'page' => (string) $post ) );
		$this->assertSame( 200, $again->get_status() );
		$this->assertArrayNotHasKey( 'build', $again->get_data() );
	}

	public function test_put_back() {
		$post = self::factory()->post->create();
		$this->assertSame( 404, $this->call( 'DELETE', '/left-out/' . $post )->get_status() );
		$this->assertSame( 'perfllms_not_left_out', $this->call( 'DELETE', '/left-out/' . $post )->as_error()->get_error_code() );
		Settings::update( array( 'left_out' => array( $post ) ) );
		$response = $this->call( 'DELETE', '/left-out/' . $post );
		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( array(), $response->get_data()['left_out'] );
	}

	public function test_settings_stores_keep_data() {
		$response = $this->call( 'POST', '/settings', array( 'keep_data' => true ) );
		$this->assertSame( 200, $response->get_status() );
		$this->assertTrue( Settings::value( 'keep_data' ) );
	}
}
