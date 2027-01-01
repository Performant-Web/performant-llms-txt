<?php
/**
 * Tests for LiveCheck's stored states (SPEC F6).
 *
 * @package Performant\LlmsTxt
 */

namespace Performant\LlmsTxt\Tests;

require_once dirname( __DIR__, 2 ) . '/tests/e2e/fixtures/llms-lab.php';

use Performant\LlmsTxt\Core\Events;
use Performant\LlmsTxt\Core\Settings;
use Performant\LlmsTxt\Core\State;
use Performant\LlmsTxt\LiveCheck;
use Performant\LlmsTxt\Robots\Rules;
use Performant\LlmsTxt\Router;
use WP_UnitTestCase;

/**
 * Covers LiveCheck::mark_unchecked() and stored().
 */
class LiveCheckTest extends WP_UnitTestCase {

	public function set_up() {
		parent::set_up();
		delete_option( State::OPTION );
		delete_option( Events::OPTION );
		update_option( 'perfllms_llms_on', '1' );
		$this->set_permalink_structure( '/%postname%/' );
	}

	public function tear_down() {
		perfllms_lab_live_off();
		parent::tear_down();
	}

	/**
	 * Runs the check with a lab mode, recording requests.
	 *
	 * @param string $mode      Lab mode for llms.txt.
	 * @param array  $seen      Filled with [url, args] pairs.
	 * @param string $copy_mode Lab mode for the copies.
	 * @param string $robots_mode Lab mode for robots.txt.
	 */
	private function run_with( string $mode, array &$seen = array(), string $copy_mode = 'off', string $robots_mode = 'off' ): array {
		perfllms_lab_live( $mode );
		perfllms_lab_live_md( $copy_mode );
		perfllms_lab_live_robots( $robots_mode );
		// Recorders from earlier calls hold a reference to their caller's $seen; drop them first.
		remove_all_filters( 'pre_http_request' );
		add_filter( 'pre_http_request', 'perfllms_lab_http', 10, 3 );
		add_filter(
			'pre_http_request',
			static function ( $pre, $args, $url ) use ( &$seen ) {
				$seen[] = array( $url, $args );
				return $pre;
			},
			1,
			3
		);
		return LiveCheck::run();
	}

	public function test_live_makes_one_request_and_logs_it() {
		$seen   = array();
		$states = $this->run_with( 'live', $seen );
		$this->assertCount( 1, $seen );
		$this->assertSame( home_url( '/llms.txt' ), $seen[0][0] );
		$this->assertSame( 5, $seen[0][1]['timeout'] );
		$this->assertSame( 0, $seen[0][1]['redirection'] );
		$this->assertSame( array(), $seen[0][1]['cookies'] );
		$this->assertSame( 'PerformantLlmsTxt/' . PERFLLMS_VERSION, $seen[0][1]['user-agent'] );
		$this->assertSame( 'live', $states['llms']['state'] );
		$this->assertGreaterThan( 0, $states['llms']['time'] );
		$events = Events::recent();
		$this->assertCount( 1, $events );
		$this->assertSame( 'http', $events[0]['type'] );
		$this->assertSame( 'live_check', $events[0]['data']['purpose'] );
		$this->assertSame( wp_parse_url( home_url(), PHP_URL_HOST ), $events[0]['data']['host'] );
		$this->assertSame( 200, $events[0]['data']['status'] );
		$this->assertIsInt( $events[0]['data']['ms'] );
		$this->assertArrayNotHasKey( 'path', $events[0]['data'] );
	}

	public function test_each_lab_mode() {
		$cases = array(
			'timeout'   => array( 'failed', 'cURL error 28' ),
			'401'       => array( 'failed', 'The host asks for a password before WordPress loads.' ),
			'no-header' => array( 'other', '' ),
			'404'       => array( 'not_found', '404' ),
			'403'       => array( 'not_found', '403' ),
			'500'       => array( 'not_found', '500' ),
			'redirect'  => array( 'not_found', '301' ),
		);
		foreach ( $cases as $mode => $want ) {
			$seen = array();
			$llms = $this->run_with( (string) $mode, $seen )['llms'];
			$this->assertCount( 1, $seen, $mode );
			$this->assertSame( $want[0], $llms['state'], $mode );
			$this->assertStringContainsString( $want[1], $llms['fix'] . $llms['detail'], $mode );
			remove_all_filters( 'pre_http_request' );
			perfllms_lab_live( 'off' );
			add_filter( 'pre_http_request', 'perfllms_lab_http', 10, 3 );
		}
	}

	public function test_a_file_in_the_way_is_reported_and_left_alone() {
		perfllms_lab_file( 'llms.txt', true );
		$path  = LiveCheck::site_folder() . 'llms.txt';
		$bytes = file_get_contents( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		$time  = filemtime( $path );
		$llms  = $this->run_with( 'no-header' )['llms'];
		$this->assertSame( 'file', $llms['state'] );
		$this->assertStringContainsString( $path, $llms['detail'] );
		$this->assertSame( $bytes, file_get_contents( $path ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		$this->assertSame( $time, filemtime( $path ) );
		$this->assertSame( 'live', $this->run_with( 'live' )['llms']['state'] );
	}

	public function test_off_plain_and_unchecked_make_no_request() {
		$seen = array();
		update_option( 'perfllms_llms_on', '0' );
		$this->assertSame( 'off', $this->run_with( 'live', $seen )['llms']['state'] );
		$this->assertCount( 0, $seen );
		update_option( 'perfllms_llms_on', '1' );
		$this->set_permalink_structure( '' );
		$states = LiveCheck::run();
		$this->assertCount( 0, $seen );
		$this->assertSame( 'plain', $states['llms']['state'] );
		$this->set_permalink_structure( '/%postname%/' );
		delete_option( State::OPTION );
		$states = LiveCheck::states();
		$this->assertSame( 'unchecked', $states['llms']['state'] );
		$this->assertSame( 'off', $states['md']['state'] );
		$this->assertSame( 'off', $states['robots']['state'] );
	}

	public function test_copy_request_follows_llms_and_is_live() {
		update_option( 'perfllms_md_on', '1' );
		$post = self::factory()->post->create( array( 'post_status' => 'publish' ) );
		$seen = array();
		$md   = $this->run_with( 'live', $seen, 'live' );
		$this->assertCount( 2, $seen );
		$this->assertSame( home_url( '/llms.txt' ), $seen[0][0] );
		$this->assertSame( Router::copy_url( get_post( $post ) ), $seen[1][0] );
		$this->assertSame( 5, $seen[1][1]['timeout'] );
		$this->assertSame( 0, $seen[1][1]['redirection'] );
		$this->assertSame( 'live', $md['llms']['state'] );
		$this->assertSame( 'live', $md['md']['state'] );
		$this->assertGreaterThan( 0, LiveCheck::stored( 'md' )['time'] );
		$purposes = array_map( static fn( $event ) => $event['data']['purpose'], Events::recent() );
		$this->assertSame( array( 'live_check', 'live_check' ), $purposes );
	}

	public function test_copy_off_plain_and_empty_make_no_copy_request() {
		update_option( 'perfllms_md_on', '0' );
		$seen = array();
		$this->assertSame( 'off', $this->run_with( 'live', $seen, 'live' )['md']['state'] );
		$this->assertCount( 1, $seen );

		update_option( 'perfllms_md_on', '1' );
		$seen   = array();
		$states = $this->run_with( 'live', $seen, 'live' );
		$this->assertSame( 'empty', $states['md']['state'] );
		$this->assertSame( 'No page is listed', $states['md']['label'] );
		$this->assertSame( 'Choose post types on the llms.txt tab, or publish a page', $states['md']['fix'] );
		$this->assertNull( $states['md']['time'] );
		$this->assertCount( 1, $seen );

		self::factory()->post->create( array( 'post_status' => 'publish' ) );
		$this->set_permalink_structure( '' );
		$seen   = array();
		$states = $this->run_with( 'live', $seen, 'live' );
		$this->assertSame( 'plain', $states['md']['state'] );
		$this->assertCount( 0, $seen );
	}

	public function test_each_copy_lab_mode() {
		update_option( 'perfllms_md_on', '1' );
		self::factory()->post->create( array( 'post_status' => 'publish' ) );
		$cases = array(
			'timeout'   => array( 'failed', 'cURL error 28' ),
			'401'       => array( 'failed', 'asks for a password' ),
			'no-header' => array( 'other', 'Another plugin' ),
			'404'       => array( 'not_found', '404' ),
			'redirect'  => array( 'not_found', '301' ),
		);
		foreach ( $cases as $mode => $want ) {
			$seen = array();
			$md   = $this->run_with( 'live', $seen, (string) $mode )['md'];
			$this->assertCount( 2, $seen, $mode );
			$this->assertSame( $want[0], $md['state'], $mode );
			$this->assertStringContainsString( $want[1], $md['fix'] . $md['detail'], $mode );
		}
	}

	public function test_a_file_in_the_way_does_not_apply_to_copies() {
		update_option( 'perfllms_md_on', '1' );
		self::factory()->post->create( array( 'post_status' => 'publish' ) );
		perfllms_lab_file( 'llms.txt', true );
		$seen   = array();
		$states = $this->run_with( 'no-header', $seen, 'no-header' );
		$this->assertSame( 'file', $states['llms']['state'] );
		$this->assertSame( 'other', $states['md']['state'] );
	}

	public function test_nothing_stored_reads_unchecked() {
		$this->assertSame( 'unchecked', LiveCheck::stored( 'llms' )['state'] );
	}

	public function test_mark_unchecked_replaces_a_stored_state_and_keeps_the_others() {
		State::update(
			array(
				'live' => array(
					'llms' => array(
						'state'  => 'live',
						'detail' => 'ok',
						'time'   => 5,
					),
					'md'   => array(
						'state'  => 'live',
						'detail' => '',
						'time'   => 6,
					),
				),
			)
		);
		LiveCheck::mark_unchecked( 'llms' );
		$llms = LiveCheck::stored( 'llms' );
		$this->assertSame( 'unchecked', $llms['state'] );
		$this->assertSame( '', $llms['detail'] );
		$this->assertGreaterThan( 5, $llms['time'] );
		$this->assertSame( 'live', LiveCheck::stored( 'md' )['state'] );
	}

	public function test_unknown_feature_is_ignored() {
		LiveCheck::mark_unchecked( 'nope' );
		$this->assertNull( State::value( 'live' ) );
	}

	/**
	 * Ticks two bots and runs the check with the three lab answers; returns the robots state.
	 *
	 * @param string $mode Lab mode for robots.txt.
	 * @param array  $seen Filled with [url, args] pairs.
	 * @param string $llms Lab mode for llms.txt.
	 */
	private function run_robots( string $mode, array &$seen = array(), string $llms = 'live' ): array {
		Settings::update( array( 'blocked' => array( 'gptbot', 'claudebot' ) ) );
		$states = $this->run_with( $llms, $seen, 'off', $mode );
		return $states['robots'];
	}

	public function test_three_requests_in_order_and_three_events() {
		update_option( 'perfllms_md_on', '1' );
		self::factory()->post->create( array( 'post_title' => 'Listed one' ) );
		perfllms_lab_live_md( 'live' );
		$seen = array();
		Settings::update( array( 'blocked' => array( 'gptbot', 'claudebot' ) ) );
		perfllms_lab_live_robots( 'live' );
		perfllms_lab_live( 'live' );
		remove_all_filters( 'pre_http_request' );
		add_filter( 'pre_http_request', 'perfllms_lab_http', 10, 3 );
		add_filter(
			'pre_http_request',
			static function ( $pre, $args, $url ) use ( &$seen ) {
				$seen[] = $url;
				return $pre;
			},
			1,
			3
		);
		$states = LiveCheck::run();
		$this->assertCount( 3, $seen );
		$this->assertSame( home_url( '/llms.txt' ), $seen[0] );
		$this->assertSame( '.md', substr( $seen[1], -3 ) );
		$this->assertSame( wp_parse_url( home_url(), PHP_URL_SCHEME ) . '://' . wp_parse_url( home_url(), PHP_URL_HOST ) . '/robots.txt', $seen[2] );
		$this->assertSame( 'live', $states['llms']['state'] );
		$this->assertSame( 'live', $states['md']['state'] );
		$this->assertSame( 'live', $states['robots']['state'] );
		$events = Events::recent();
		$this->assertCount( 3, $events );
		foreach ( $events as $event ) {
			$this->assertSame( 'http', $event['type'] );
			$this->assertSame( 'live_check', $event['data']['purpose'] );
		}
		perfllms_lab_live_robots( 'off' );
	}

	public function test_robots_failures_and_missing_carry_the_block() {
		$cases = array(
			'timeout'  => array( 'failed', 'timed out' ),
			'401'      => array( 'failed', '401' ),
			'no-block' => array( 'missing', '200' ),
			'404'      => array( 'missing', '404' ),
		);
		foreach ( $cases as $mode => $want ) {
			$robots = $this->run_robots( $mode );
			$this->assertSame( $want[0], $robots['state'], $mode );
			$this->assertStringContainsString( $want[1], $robots['detail'], $mode );
			if ( 'missing' === $want[0] ) {
				$this->assertSame( 'Another plugin or the server makes robots.txt and leaves these rules out. Add these lines there:', $robots['fix'] );
				$this->assertSame( Rules::block( array( 'gptbot', 'claudebot' ) ), $robots['block'] );
			} else {
				$this->assertSame( '', $robots['block'] );
			}
		}
		$this->assertSame( 'The host asks for a password before WordPress loads.', $this->run_robots( '401' )['fix'] );
	}

	public function test_second_group_is_live_with_a_detail() {
		$robots = $this->run_robots( 'second-group' );
		$this->assertSame( 'live', $robots['state'] );
		$this->assertSame( 'GPTBot', $robots['detail'] );
		$this->assertSame( 'robots.txt also has rules for GPTBot from somewhere else. Crawlers combine both.', $robots['fix'] );
		$this->assertSame( '', $robots['block'] );
		$this->assertSame( '', $this->run_robots( 'live' )['fix'] );
	}

	public function test_a_sub_folder_home_is_not_root() {
		$home = home_url();
		update_option( 'home', $home . '/blog' );
		$robots = $this->run_robots( 'no-block' );
		update_option( 'home', $home );
		$this->assertSame( 'not_root', $robots['state'] );
		$this->assertSame( $home . '/robots.txt', $robots['detail'] );
		$this->assertStringContainsString( $home . '/robots.txt, which this WordPress does not answer', $robots['fix'] );
		$this->assertNotSame( '', $robots['block'] );
	}

	public function test_a_robots_file_is_reported_and_left_alone() {
		perfllms_lab_file( 'robots.txt', true );
		$path   = LiveCheck::site_folder() . 'robots.txt';
		$bytes  = file_get_contents( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		$robots = $this->run_robots( 'no-block' );
		$this->assertSame( 'file', $robots['state'] );
		$this->assertSame( $path, $robots['detail'] );
		$this->assertNotSame( '', $robots['block'] );
		$this->assertSame( 'live', $this->run_robots( 'live' )['state'] );
		$this->assertSame( $bytes, file_get_contents( $path ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions
	}

	public function test_no_bot_ticked_makes_no_robots_request_and_nothing_stored_is_unchecked() {
		$seen = array();
		$this->assertSame( 'off', $this->run_with( 'live', $seen, 'off', 'live' )['robots']['state'] );
		$this->assertCount( 1, $seen );
		Settings::update( array( 'blocked' => array( 'gptbot' ) ) );
		delete_option( State::OPTION );
		$this->assertSame( 'unchecked', LiveCheck::states()['robots']['state'] );
	}

	/**
	 * Answers /llms-full.txt (and nothing else) with a stub, recording every URL asked.
	 *
	 * @param mixed $answer A response array or a WP_Error.
	 * @param array $seen   Filled with URLs.
	 */
	private function run_full( $answer, array &$seen = array() ): array {
		update_option( 'perfllms_full_on', '1' );
		remove_all_filters( 'pre_http_request' );
		add_filter(
			'pre_http_request',
			static function ( $pre, $args, $url ) use ( $answer, &$seen ) {
				$seen[] = $url;
				return str_ends_with( $url, '/llms-full.txt' ) ? $answer : new \WP_Error( 'stub', 'other' );
			},
			10,
			3
		);
		return LiveCheck::run()['full'];
	}

	private static function reply( int $code, array $headers = array() ): array {
		return array(
			'headers'  => $headers,
			'body'     => '',
			'response' => array(
				'code'    => $code,
				'message' => '',
			),
			'cookies'  => array(),
			'filename' => null,
		);
	}

	public function test_full_is_the_fourth_request_when_everything_is_on() {
		update_option( 'perfllms_md_on', '1' );
		self::factory()->post->create( array( 'post_title' => 'Listed one' ) );
		Settings::update( array( 'blocked' => array( 'gptbot' ) ) );
		$seen = array();
		$this->run_full( self::reply( 200, array( 'x-performant-llms' => 'full' ) ), $seen );
		$this->assertCount( 4, $seen );
		$this->assertSame( home_url( '/llms.txt' ), $seen[0] );
		$this->assertSame( '.md', substr( $seen[1], -3 ) );
		$this->assertSame( '/robots.txt', substr( $seen[2], -11 ) );
		$this->assertSame( home_url( '/llms-full.txt' ), $seen[3] );
		$this->assertCount( 4, Events::recent() );
	}

	public function test_full_not_published_and_plain_make_no_full_request() {
		// Off and preview share the stored value '0' (SPEC §9), so one run covers both.
		update_option( 'perfllms_full_on', '0' );
		$seen = array();
		$this->run_with( 'live', $seen );
		$this->assertCount( 1, $seen );
		$this->assertSame( 'off', LiveCheck::states()['full']['state'] );
		$this->set_permalink_structure( '' );
		$seen = array();
		$this->assertSame( 'plain', $this->run_full( self::reply( 200 ), $seen )['state'] );
		$this->assertCount( 0, $seen );
	}

	public function test_full_states_follow_the_answer() {
		$cases = array(
			array( self::reply( 200, array( 'x-performant-llms' => 'full' ) ), 'live' ),
			array( self::reply( 200, array( 'x-performant-llms' => 'llms' ) ), 'other' ),
			array( self::reply( 200 ), 'other' ),
			array( self::reply( 404 ), 'not_found' ),
			array( new \WP_Error( 'x', 'cURL error 28' ), 'failed' ),
			array( self::reply( 401 ), 'failed' ),
		);
		foreach ( $cases as $case ) {
			$this->assertSame( $case[1], $this->run_full( $case[0] )['state'] );
		}
		$this->assertSame( '404', $this->run_full( self::reply( 404 ) )['detail'] );
	}

	public function test_a_full_file_in_the_way_is_reported() {
		perfllms_lab_file( 'llms-full.txt', true );
		$full = $this->run_full( self::reply( 200 ) );
		perfllms_lab_file( 'llms-full.txt', false );
		$this->assertSame( 'file', $full['state'] );
		$this->assertStringContainsString( 'llms-full.txt', $full['detail'] );
		$this->assertStringContainsString( 'llms-full.txt feature', $full['fix'] );
	}
}
