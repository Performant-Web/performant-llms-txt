<?php
/**
 * Tests for the build job (SPEC F2).
 *
 * @package Performant\LlmsTxt
 */

namespace Performant\LlmsTxt\Tests;

use Performant\LlmsTxt\Core\Events;
use Performant\LlmsTxt\Core\JobRunner;
use Performant\LlmsTxt\Core\Settings;
use Performant\LlmsTxt\Jobs;
use Performant\LlmsTxt\LlmsTxt\Builder;
use Performant\LlmsTxt\LlmsTxt\Store;
use WP_UnitTestCase;

/**
 * Covers Jobs.
 */
class JobsTest extends WP_UnitTestCase {

	public function set_up() {
		parent::set_up();
		JobRunner::use_backend( 'wp-cron' );
		Jobs::register();
		delete_option( 'perfllms_settings' );
		delete_option( 'perfllms_file' );
		delete_option( 'perfllms_state' );
		delete_option( 'perfllms_events' );
		delete_option( 'perfllms_job_build' );
		$this->set_permalink_structure( '/%postname%/' );
	}

	public function tear_down() {
		JobRunner::stop_all();
		JobRunner::use_backend( '' );
		delete_option( 'perfllms_job_build' );
		parent::tear_down();
	}

	private function posts( int $n ): void {
		Settings::update( array( 'per_section' => 1000 ) );
		self::factory()->post->create_many( $n, array( 'post_status' => 'publish' ) );
	}

	private function run_all(): int {
		$runs = 0;
		while ( Jobs::build_status()['running'] && $runs < 20 ) {
			JobRunner::run( 'build' );
			++$runs;
		}
		return $runs;
	}

	public function test_450_posts_run_in_three_batches() {
		$this->posts( 450 );
		Store::flag_stale();
		$this->assertTrue( Jobs::start_build() );
		$this->assertFalse( Store::is_stale() );
		JobRunner::run( 'build' );
		$this->assertLessThanOrEqual( 200, Jobs::build_status()['progress']['done'] );
		$runs = 1 + $this->run_all();
		$this->assertSame( 3, $runs );
		$this->assertSame( Builder::build()['body'], Store::get()['body'] );
		$this->assertFalse( Store::is_stale() );
	}

	public function test_start_while_running_and_request_queues() {
		$this->posts( 3 );
		$this->assertTrue( Jobs::start_build() );
		$this->assertFalse( Jobs::start_build() );
		$this->assertSame( 'queued', Jobs::request_build() );
		$this->assertTrue( Store::is_stale() );
	}

	public function test_request_when_idle_starts() {
		$this->assertSame( 'started', Jobs::request_build() );
	}

	public function test_a_flag_during_a_build_starts_one_more() {
		$this->posts( 3 );
		Jobs::start_build();
		$new = self::factory()->post->create( array( 'post_status' => 'publish' ) );
		Store::flag_stale();
		JobRunner::run( 'build' );
		$this->assertTrue( Jobs::build_status()['running'] );
		$this->assertFalse( Store::is_stale() );
		$this->run_all();
		$this->assertStringContainsString( get_permalink( $new ), Store::get()['body'] );
		$this->assertFalse( Jobs::build_status()['running'] );
	}

	public function test_no_flag_no_second_build() {
		$this->posts( 3 );
		Jobs::start_build();
		$this->run_all();
		$this->assertFalse( Jobs::build_status()['running'] );
		$this->assertFalse( Store::is_stale() );
	}

	public function test_cancel_keeps_the_earlier_file() {
		$this->posts( 450 );
		Store::replace( array( 'body' => "# Old\n" ) );
		Jobs::start_build();
		JobRunner::run( 'build' );
		$this->assertTrue( Jobs::cancel_build() );
		JobRunner::run( 'build' );
		$this->assertFalse( Jobs::build_status()['running'] );
		$this->assertSame( "# Old\n", Store::get()['body'] );
		$this->assertTrue( Store::is_stale() );
	}

	public function test_failure_keeps_file_and_records_error() {
		$this->posts( 3 );
		Store::replace( array( 'body' => "# Old\n" ) );
		$break = function ( $sql ) {
			return false !== strpos( $sql, 'ORDER BY post_modified_gmt' ) ? 'SELECT nope FROM nowhere' : $sql;
		};
		global $wpdb;
		$suppressed = $wpdb->suppress_errors( true );
		add_filter( 'query', $break );
		Jobs::start_build();
		JobRunner::run( 'build' );
		remove_filter( 'query', $break );
		$wpdb->suppress_errors( $suppressed );

		$this->assertFalse( Jobs::build_status()['running'] );
		$this->assertSame( "# Old\n", Store::get()['body'] );
		$this->assertNotSame( '', Store::error() );
		$this->assertTrue( Store::is_stale() );
		$failures = array_filter(
			Events::recent(),
			static fn( $e ) => 'build' === $e['type'] && 'failure' === $e['result']
		);
		$this->assertCount( 1, $failures );

		Jobs::start_build();
		$this->run_all();
		$this->assertSame( '', Store::error() );
	}

	public function test_batch_stops_at_its_deadline() {
		$this->posts( 5 );
		$out = Jobs::build_batch( Builder::start(), microtime( true ) - 1 );
		$this->assertFalse( $out['done'] );
		$this->assertSame( 0, $out['progress']['done'] );
	}

	public function test_full_phase_runs_ten_pages_a_batch_and_stores_both() {
		$this->posts( 25 );
		Settings::update( array( 'full' => 'preview' ) );
		$this->assertTrue( Jobs::start_build() );
		$runs   = 0;
		$counts = array();
		while ( Jobs::build_status()['running'] && $runs < 20 ) {
			JobRunner::run( 'build' );
			++$runs;
			$job = get_option( 'perfllms_job_build' );
			if ( isset( $job['state']['full']['next'] ) ) {
				$counts[] = (int) $job['state']['full']['next'];
			}
		}
		$full = Store::get_full();
		$this->assertSame( 25, $full['full_count'] );
		$this->assertSame( 'preview', $full['full'] );
		$this->assertNotNull( Store::get() );
		$this->assertSame( array( 10, 20, 25 ), array_slice( $counts, -3 ), 'Ten pages a batch: 10, 10, 5.' );
	}

	public function test_full_off_stores_no_full_text() {
		$this->posts( 3 );
		$fired = null;
		add_action(
			'perfllms_built',
			function ( $info ) use ( &$fired ) {
				$fired = $info;
			}
		);
		Jobs::start_build();
		$this->run_all();
		$this->assertFalse( get_option( 'perfllms_full_file', false ) );
		$this->assertFalse( $fired['full'] );
	}

	public function test_a_failed_full_build_leaves_both_files() {
		Store::replace( array( 'body' => '# Old' ) );
		Store::replace_full( array( 'body' => '# Old full' ) );
		Jobs::build_ended( 'failed', array(), 'boom' );
		Jobs::build_ended( 'cancelled', array(), '' );
		$this->assertSame( '# Old', Store::get()['body'] );
		$this->assertSame( '# Old full', Store::get_full()['body'] );
	}

	public function test_a_build_cancelled_in_the_full_phase_leaves_both_files() {
		$this->posts( 25 );
		Settings::update( array( 'full' => 'preview' ) );
		Store::replace( array( 'body' => '# Old' ) );
		Store::replace_full( array( 'body' => '# Old full' ) );
		Jobs::start_build();
		$runs = 0;
		while ( $runs < 20 && ! $this->in_full_phase() ) {
			JobRunner::run( 'build' );
			++$runs;
		}
		$this->assertTrue( $this->in_full_phase(), 'The build reached the full phase.' );
		JobRunner::cancel( 'build' );
		$this->assertFalse( Jobs::build_status()['running'] );
		$this->assertSame( '# Old', Store::get()['body'] );
		$this->assertSame( '# Old full', Store::get_full()['body'] );
	}

	private function in_full_phase(): bool {
		$job = get_option( 'perfllms_job_build' );
		return isset( $job['state']['full'] );
	}
}
