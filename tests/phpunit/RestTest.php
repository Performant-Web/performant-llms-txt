<?php
/**
 * Tests for the REST routes (SPEC §9, F8).
 *
 * @package Performant\LlmsTxt
 */

namespace Performant\LlmsTxt\Tests;

use Performant\LlmsTxt\Core\JobRunner;
use Performant\LlmsTxt\Core\Settings;
use Performant\LlmsTxt\Core\State;
use Performant\LlmsTxt\Jobs;
use Performant\LlmsTxt\LiveCheck;
use Performant\LlmsTxt\LlmsTxt\Store;
use Performant\LlmsTxt\Router;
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
		foreach ( array( 'perfllms_settings', 'perfllms_file', 'perfllms_state', 'perfllms_events', 'perfllms_job_build', 'perfllms_llms_on', 'perfllms_md_on' ) as $option ) {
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
			'check'    => array( 'POST', '/check', array() ),
			'status'   => array( 'GET', '/status', array() ),
			'llms'     => array( 'POST', '/llms', array( 'per_section' => 5 ) ),
			'markdown' => array( 'POST', '/markdown', array( 'on' => true ) ),
			'left-out' => array( 'POST', '/left-out', array( 'page' => '1' ) ),
			'put-back' => array( 'DELETE', '/left-out/1', array() ),
			'entries'  => array(
				'POST',
				'/entries',
				array(
					'page'  => '1',
					'title' => 'T',
				),
			),
			'entry-rm' => array( 'DELETE', '/entries/1', array() ),
			'sections' => array( 'POST', '/sections', array( 'sections' => array() ) ),
			'settings' => array( 'POST', '/settings', array( 'keep_data' => true ) ),
			'bots'     => array( 'POST', '/bots', array( 'blocked' => array( 'gptbot' ) ) ),
			'archives' => array( 'POST', '/archives', array( 'on' => true ) ),
			'full'     => array( 'POST', '/full', array( 'mode' => 'preview' ) ),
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
		$this->assertFalse( get_option( 'perfllms_md_on' ) );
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
		$this->assertFalse( get_option( 'perfllms_md_on' ) );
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
		$this->assertSame( array( 'llms', 'md', 'robots', 'full' ), array_keys( $data['live'] ) );
	}

	public function test_check_runs_the_live_check_and_returns_the_states() {
		require_once dirname( __DIR__, 2 ) . '/tests/e2e/fixtures/llms-lab.php';
		update_option( 'perfllms_llms_on', '1' );
		perfllms_lab_live( 'live' );
		$response = $this->call( 'POST', '/check' );
		perfllms_lab_live_off();
		$this->assertSame( 200, $response->get_status() );
		$live = $response->get_data()['live'];
		$this->assertSame( 'live', $live['llms']['state'] );
		$this->assertSame( 'off', $live['md']['state'] );
	}

	public function test_refused_checks_make_no_request() {
		$count = 0;
		add_filter(
			'pre_http_request',
			static function ( $pre ) use ( &$count ) {
				++$count;
				return $pre;
			}
		);
		update_option( 'perfllms_llms_on', '1' );
		wp_set_current_user( 0 );
		$this->assertSame( 401, $this->call( 'POST', '/check' )->get_status() );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'subscriber' ) ) );
		$this->assertSame( 403, $this->call( 'POST', '/check' )->get_status() );
		$this->assertSame( 0, $count );
	}

	public function test_status_makes_no_request() {
		$count = 0;
		add_filter(
			'pre_http_request',
			static function ( $pre ) use ( &$count ) {
				++$count;
				return $pre;
			}
		);
		update_option( 'perfllms_llms_on', '1' );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$this->assertSame( 200, $this->call( 'GET', '/status' )->get_status() );
		$this->assertSame( 0, $count );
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

	/**
	 * Store a `live` state for llms.txt.
	 *
	 * @param string $state The state.
	 */
	private function store_live( string $state ): void {
		State::update(
			array(
				'live' => array(
					'llms' => array(
						'state'  => $state,
						'detail' => '',
						'time'   => 1,
					),
				),
			)
		);
	}

	public function test_switch_on_without_a_file_is_409_and_stores_nothing() {
		$response = $this->call(
			'POST',
			'/llms',
			array(
				'on'          => true,
				'per_section' => 50,
			)
		);
		$this->assertSame( 409, $response->get_status() );
		$this->assertSame( 'perfllms_no_file', $response->as_error()->get_error_code() );
		$this->assertSame( 'There is no llms.txt yet. Build a preview first.', $response->as_error()->get_error_message() );
		$this->assertNotSame( '1', (string) get_option( 'perfllms_llms_on', '0' ) );
		$this->assertFalse( get_option( 'perfllms_settings' ) );
	}

	public function test_switch_on_with_plain_permalinks_is_409_before_the_file_check() {
		$this->set_permalink_structure( '' );
		$response = $this->call( 'POST', '/llms', array( 'on' => true ) );
		$this->assertSame( 409, $response->get_status() );
		$this->assertSame( 'perfllms_plain_permalinks', $response->as_error()->get_error_code() );
		$this->assertSame( 'Settings → Permalinks: choose any structure other than Plain. With Plain, WordPress never receives requests for this address.', $response->as_error()->get_error_message() );
	}

	public function test_switch_on_holds_the_file_builds_and_schedules() {
		$this->with_file();
		$this->store_live( 'live' );
		$response = $this->call( 'POST', '/llms', array( 'on' => true ) );
		$this->assertSame( 202, $response->get_status() );
		$this->assertSame( '1', (string) get_option( 'perfllms_llms_on' ) );
		$this->assertTrue( Store::get()['held'] );
		$this->assertTrue( Jobs::build_status()['running'] );
		$this->assertNotFalse( wp_next_scheduled( 'perfllms_refresh' ) );
		$this->assertSame( 'unchecked', LiveCheck::stored( 'llms' )['state'] );
	}

	public function test_switch_off_keeps_the_file_and_starts_no_build() {
		$this->with_file();
		update_option( 'perfllms_llms_on', '1' );
		Jobs::sync_refresh();
		$response = $this->call( 'POST', '/llms', array( 'on' => false ) );
		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( '0', (string) get_option( 'perfllms_llms_on' ) );
		$this->assertNotNull( Store::get() );
		$this->assertFalse( Jobs::build_status()['running'] );
		$this->assertFalse( wp_next_scheduled( 'perfllms_refresh' ) );
	}

	public function test_a_draft_after_the_preview_never_reaches_the_served_file() {
		$post = self::factory()->post->create(
			array(
				'post_title'  => 'Old news',
				'post_status' => 'publish',
			)
		);
		$this->call( 'POST', '/build' );
		while ( Jobs::build_status()['running'] ) {
			JobRunner::run( 'build' );
		}
		$this->assertStringContainsString( 'Old news', Store::get()['body'] );
		wp_update_post(
			array(
				'ID'          => $post,
				'post_status' => 'draft',
			)
		);

		$this->call( 'POST', '/llms', array( 'on' => true ) );
		$this->assertNull( Router::answer_for( 'GET', '/llms.txt', array() ) );
		while ( Jobs::build_status()['running'] ) {
			JobRunner::run( 'build' );
		}
		$answer = Router::answer_for( 'GET', '/llms.txt', array() );
		$this->assertSame( 200, $answer['status'] );
		$this->assertStringNotContainsString( 'Old news', $answer['body'] );

		$this->store_live( 'live' );
		$this->call( 'POST', '/llms', array( 'on' => false ) );
		$this->assertSame( 'unchecked', LiveCheck::stored( 'llms' )['state'] );
		$this->store_live( 'live' );
		$this->call( 'POST', '/llms', array( 'on' => true ) );
		$this->assertSame( 'unchecked', LiveCheck::stored( 'llms' )['state'] );
	}

	public function test_bots_unknown_key_is_400_and_nothing_is_stored() {
		Settings::update( array( 'blocked' => array( 'claudebot' ) ) );
		$response = $this->call( 'POST', '/bots', array( 'blocked' => array( 'gptbot', 'googlebot' ) ) );
		$this->assertSame( 400, $response->get_status() );
		$this->assertSame( 'perfllms_unknown_bot', $response->get_data()['code'] );
		$this->assertSame( 'This bot is not on the list: googlebot.', $response->get_data()['message'] );
		$this->assertSame( array( 'claudebot' ), Settings::value( 'blocked' ) );
	}

	public function test_bots_stores_the_keys_in_table_order_and_marks_robots_unchecked() {
		$response = $this->call( 'POST', '/bots', array( 'blocked' => array( 'claudebot', 'gptbot', 'gptbot' ) ) );
		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( array( 'blocked' => array( 'gptbot', 'claudebot' ) ), $response->get_data() );
		$this->assertSame( array( 'gptbot', 'claudebot' ), Settings::value( 'blocked' ) );
		$this->assertSame( 'unchecked', LiveCheck::stored( 'robots' )['state'] );
		$this->assertFalse( Jobs::build_status()['running'] );
	}

	public function test_bots_without_a_change_leaves_the_robots_state() {
		Settings::update( array( 'blocked' => array( 'gptbot' ) ) );
		$response = $this->call( 'POST', '/bots', array( 'blocked' => array( 'gptbot' ) ) );
		$this->assertSame( 200, $response->get_status() );
		$this->assertNull( State::value( 'live' ) );
	}

	public function test_bots_requires_the_list() {
		$this->assertSame( 400, $this->call( 'POST', '/bots', array( 'x' => 1 ) )->get_status() );
	}

	public function test_remove_entry_unknown_is_404() {
		$response = $this->call( 'DELETE', '/entries/999', array() );
		$this->assertSame( 404, $response->get_status() );
		$this->assertSame( 'perfllms_no_entry', $response->as_error()->get_error_code() );
	}

	public function test_save_entry_with_a_file_is_202_and_without_is_200() {
		$post  = self::factory()->post->create();
		$first = $this->call(
			'POST',
			'/entries',
			array(
				'page'  => (string) $post,
				'title' => 'Own',
			)
		);
		$this->assertSame( 200, $first->get_status() );
		$this->with_file();
		$second = $this->call(
			'POST',
			'/entries',
			array(
				'page' => (string) $post,
				'note' => 'A note',
			)
		);
		$this->assertSame( 202, $second->get_status() );
		$this->assertSame( 1, $second->get_data()['entries'] );
	}

	public function test_sections_save_answers_202_with_a_file_and_never_requests_the_address() {
		$requests = 0;
		add_filter(
			'pre_http_request',
			static function ( $pre ) use ( &$requests ) {
				++$requests;
				return $pre;
			}
		);
		$sections = array(
			array(
				'heading' => 'Elsewhere',
				'links'   => array(
					array(
						'title' => 'Docs',
						'url'   => 'https://docs.example.org/',
						'note'  => '',
					),
				),
			),
		);
		$this->assertSame( 200, $this->call( 'POST', '/sections', array( 'sections' => $sections ) )->get_status() );
		$this->with_file();
		$sections[0]['heading'] = 'Else';
		$this->assertSame( 202, $this->call( 'POST', '/sections', array( 'sections' => $sections ) )->get_status() );
		\Performant\LlmsTxt\LlmsTxt\Builder::build();
		$this->assertSame( 0, $requests );
	}

	public function test_sections_refusal_is_400_with_the_field() {
		$bad      = array(
			array(
				'heading' => '',
				'links'   => array(),
			),
		);
		$response = $this->call( 'POST', '/sections', array( 'sections' => $bad ) );
		$this->assertSame( 400, $response->get_status() );
		$this->assertSame( 'sections[0].heading', $response->as_error()->get_error_data()['field'] );
	}

	public function test_archives_refusals_and_save() {
		$before = get_option( 'perfllms_settings' );
		$this->assertSame( 400, $this->call( 'POST', '/archives', array( 'taxonomies' => array( 'nope' ) ) )->get_status() );
		$this->assertSame( 'perfllms_invalid', $this->call( 'POST', '/archives', array( 'taxonomies' => array( 'nope' ) ) )->as_error()->get_error_code() );
		$this->assertSame( 400, $this->call( 'POST', '/archives', array( 'per_taxonomy' => 0 ) )->get_status() );
		$this->assertSame( 400, $this->call( 'POST', '/archives', array( 'per_taxonomy' => 201 ) )->get_status() );
		$this->assertSame( $before, get_option( 'perfllms_settings' ), 'a refused save stores nothing' );
		$this->assertSame( 200, $this->call( 'POST', '/archives', array( 'on' => true ) )->get_status() );
		$this->with_file();
		$this->assertSame( 202, $this->call( 'POST', '/archives', array( 'posts_page' => true ) )->get_status() );
		$this->assertTrue( \Performant\LlmsTxt\Archives::get()['on'], 'a missing key keeps its value' );
	}

	public function test_full_preview_off_and_invalid() {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$this->assertSame( 202, $this->call( 'POST', '/full', array( 'mode' => 'preview' ) )->get_status() );
		$this->assertSame( 'preview', Settings::value( 'full' ) );
		Store::replace_full( array( 'body' => "# A\n" ) );
		$this->assertSame( 200, $this->call( 'POST', '/full', array( 'mode' => 'off' ) )->get_status() );
		$this->assertFalse( get_option( 'perfllms_full_file', false ) );
		$bad = $this->call( 'POST', '/full', array( 'mode' => 'bad' ) );
		$this->assertSame( 400, $bad->get_status() );
		$this->assertSame( 'perfllms_invalid', $bad->as_error()->get_error_code() );
	}

	public function test_full_switch_changes_mark_its_live_state_unchecked_and_check_returns_four_keys() {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$this->set_permalink_structure( '/%postname%/' );
		Store::replace_full( array( 'body' => "# A\n" ) );
		$live = array( 'full' => array( 'state' => 'live', 'detail' => '', 'time' => 1 ) ); // phpcs:ignore
		foreach ( array( 'on', 'off' ) as $mode ) {
			State::update( array( 'live' => $live ) );
			$this->call( 'POST', '/full', array( 'mode' => $mode ) );
			$this->assertSame( 'unchecked', LiveCheck::stored( 'full' )['state'], $mode );
		}
		$check = $this->call( 'POST', '/check' );
		$this->assertSame( 200, $check->get_status() );
		$this->assertSame( array( 'llms', 'md', 'robots', 'full' ), array_keys( $check->get_data()['live'] ) );
	}

	public function test_full_on_needs_a_text_and_permalinks_then_holds_it() {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$none = $this->call( 'POST', '/full', array( 'mode' => 'on' ) );
		$this->assertSame( 409, $none->get_status() );
		$this->assertSame( 'perfllms_no_file', $none->as_error()->get_error_code() );
		Store::replace_full( array( 'body' => "# A\n" ) );
		$this->set_permalink_structure( '' );
		$plain = $this->call( 'POST', '/full', array( 'mode' => 'on' ) );
		$this->assertSame( 'perfllms_plain_permalinks', $plain->as_error()->get_error_code() );
		$this->assertFalse( Store::full_on() );
		$this->set_permalink_structure( '/%postname%/' );
		$this->assertSame( 202, $this->call( 'POST', '/full', array( 'mode' => 'on' ) )->get_status() );
		$this->assertTrue( Store::full_on() );
		$this->assertTrue( Store::get_full()['full_held'] );
		$this->call( 'POST', '/full', array( 'mode' => 'preview' ) );
		$this->assertFalse( Store::full_on() );
	}
}
