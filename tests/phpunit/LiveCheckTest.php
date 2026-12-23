<?php
/**
 * Tests for LiveCheck's stored states (SPEC F6).
 *
 * @package Performant\LlmsTxt
 */

namespace Performant\LlmsTxt\Tests;

require_once dirname( __DIR__, 2 ) . '/tests/e2e/fixtures/llms-lab.php';

use Performant\LlmsTxt\Core\Events;
use Performant\LlmsTxt\Core\State;
use Performant\LlmsTxt\LiveCheck;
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
	 * @param string $mode Lab mode.
	 * @param array  $seen Filled with [url, args] pairs.
	 */
	private function run_with( string $mode, array &$seen = array() ): array {
		perfllms_lab_live( $mode );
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
}
