<?php
/**
 * Tests for the refresh (SPEC F2).
 *
 * @package Performant\LlmsTxt
 */

namespace Performant\LlmsTxt\Tests;

use Performant\LlmsTxt\Core\JobRunner;
use Performant\LlmsTxt\Core\State;
use Performant\LlmsTxt\Jobs;
use Performant\LlmsTxt\LlmsTxt\Store;
use WP_UnitTestCase;

/**
 * Covers Jobs::refresh() and sync_refresh().
 */
class JobsRefreshTest extends WP_UnitTestCase {

	public function set_up() {
		parent::set_up();
		JobRunner::use_backend( 'wp-cron' );
		Jobs::register();
		foreach ( array( 'perfllms_settings', 'perfllms_file', 'perfllms_state', 'perfllms_job_build' ) as $o ) {
			delete_option( $o );
		}
		update_option( 'perfllms_llms_on', 1 );
		update_option( 'perfllms_md_on', 0 );
		$this->set_permalink_structure( '/%postname%/' );
	}

	public function tear_down() {
		JobRunner::stop_all();
		JobRunner::use_backend( '' );
		delete_option( 'perfllms_job_build' );
		parent::tear_down();
	}

	private function finish(): void {
		$n = 0;
		while ( Jobs::build_status()['running'] && $n++ < 20 ) {
			JobRunner::run( 'build' );
		}
	}

	public function test_new_post_appears_after_refresh_and_build() {
		Jobs::start_build();
		$this->finish();
		$before = Store::get()['body'];
		self::factory()->post->create(
			array(
				'post_status' => 'publish',
				'post_title'  => 'Brand new thing',
			)
		);
		$this->assertSame( $before, Store::get()['body'] );
		Jobs::refresh();
		$this->finish();
		$this->assertStringContainsString( 'Brand new thing', Store::get()['body'] );
	}

	public function test_nothing_flagged_costs_one_query_and_starts_nothing() {
		global $wpdb;
		Store::clear_stale();
		State::update( array( 'trim_day' => gmdate( 'Y-m-d' ) ) );
		wp_cache_delete( 'perfllms_state', 'options' );
		$before = $wpdb->num_queries;
		Jobs::refresh();
		$this->assertSame( 1, $wpdb->num_queries - $before );
		$this->assertFalse( Jobs::build_status()['running'] );
	}

	public function test_the_reads_are_trimmed_once_a_day() {
		Store::clear_stale();
		State::update( array( 'trim_day' => gmdate( 'Y-m-d', time() - DAY_IN_SECONDS ) ) );
		$trims = 0;
		$count = function ( $query ) use ( &$trims ) {
			if ( false !== strpos( $query, 'DELETE FROM' ) && false !== strpos( $query, 'perfllms_reads' ) ) {
				++$trims;
			}
			return $query;
		};
		add_filter( 'query', $count );
		Jobs::refresh();
		$this->assertSame( 1, $trims );
		$this->assertSame( gmdate( 'Y-m-d' ), State::value( 'trim_day' ) );
		Jobs::refresh();
		$this->assertSame( 1, $trims );
		remove_filter( 'query', $count );
	}

	public function test_running_build_gets_no_second() {
		Jobs::start_build();
		Store::flag_stale();
		Jobs::refresh();
		$this->assertTrue( Store::is_stale() );
		$this->assertTrue( Jobs::build_status()['running'] );
	}

	public function test_failed_and_cancelled_builds_are_retried() {
		foreach ( array( 'failed', 'cancelled' ) as $result ) {
			Jobs::start_build();
			if ( 'cancelled' === $result ) {
				Jobs::cancel_build();
			} else {
				Jobs::build_ended( 'failed', array(), 'boom' );
				delete_option( 'perfllms_job_build' );
			}
			$this->assertTrue( Store::is_stale(), $result );
			Jobs::refresh();
			$this->assertTrue( Jobs::build_status()['running'], $result );
			JobRunner::cancel( 'build' );
			delete_option( 'perfllms_job_build' );
		}
	}

	public function test_off_starts_nothing() {
		update_option( 'perfllms_llms_on', 0 );
		Store::flag_stale();
		Jobs::refresh();
		$this->assertFalse( Jobs::build_status()['running'] );
	}

	public function test_sync_refresh_follows_the_switches() {
		Jobs::sync_refresh();
		$this->assertNotFalse( wp_next_scheduled( Jobs::REFRESH ) );
		$this->assertSame( 'perfllms_15_minutes', wp_get_schedule( Jobs::REFRESH ) );
		$this->assertSame( 900, wp_get_schedules()['perfllms_15_minutes']['interval'] );
		update_option( 'perfllms_llms_on', 0 );
		update_option( 'perfllms_md_on', 1 );
		Jobs::sync_refresh();
		$this->assertNotFalse( wp_next_scheduled( Jobs::REFRESH ) );
		update_option( 'perfllms_md_on', 0 );
		Jobs::sync_refresh();
		$this->assertFalse( wp_next_scheduled( Jobs::REFRESH ) );
	}
}
