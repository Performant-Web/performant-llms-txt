<?php
/**
 * Tests for the job runner.
 *
 * @package Performant\LlmsTxt
 */

namespace Performant\LlmsTxt\Tests\Core;

use Performant\LlmsTxt\Core\JobRunner;
use WP_UnitTestCase;

/**
 * Covers Core\JobRunner.
 */
class JobRunnerTest extends WP_UnitTestCase {

	/**
	 * The on_end calls seen.
	 *
	 * @var array
	 */
	private array $ended = array();

	/**
	 * Last deadline the callback got.
	 *
	 * @var float|null
	 */
	private ?float $deadline = null;

	public function set_up() {
		parent::set_up();
		JobRunner::use_backend( 'wp-cron' );
		$this->ended    = array();
		$this->deadline = null;
	}

	public function tear_down() {
		JobRunner::stop_all();
		JobRunner::use_backend( '' );
		delete_option( 'perfllms_job_t' );
		parent::tear_down();
	}

	private function register( callable $callback ): void {
		JobRunner::register(
			't',
			array(
				'callback' => $callback,
				'on_end'   => function ( $result, $state, $error ) {
					$this->ended[] = array( $result, $state, $error );
				},
			)
		);
	}

	private function counting(): callable {
		return function ( array $state, float $deadline ) {
			$this->deadline = $deadline;
			$n              = ( $state['n'] ?? 0 ) + 1;
			return array(
				'state'    => array( 'n' => $n ),
				'done'     => 3 === $n,
				'progress' => array(
					'done'  => $n,
					'total' => 3,
				),
			);
		};
	}

	public function test_three_batches_to_done() {
		$this->register( $this->counting() );
		$this->assertTrue( JobRunner::start( 't' ) );
		$this->assertFalse( JobRunner::start( 't' ) );
		for ( $i = 1; $i <= 3; $i++ ) {
			JobRunner::run( 't' );
			$this->assertSame( $i, JobRunner::status( 't' )['progress']['done'] );
		}
		$status = JobRunner::status( 't' );
		$this->assertFalse( $status['running'] );
		$this->assertSame( 'done', $status['result'] );
		$this->assertCount( 1, $this->ended );
		$this->assertSame( array( 'done', array( 'n' => 3 ), '' ), $this->ended[0] );
	}

	public function test_deadline_is_time_limit_ahead() {
		$this->register( $this->counting() );
		JobRunner::start( 't' );
		$before = microtime( true );
		JobRunner::run( 't' );
		$this->assertEqualsWithDelta( $before + 20, $this->deadline, 2 );
	}

	public function test_cancel_when_idle_ends_at_once() {
		$this->register( $this->counting() );
		JobRunner::start( 't' );
		$this->assertTrue( JobRunner::cancel( 't' ) );
		$this->assertSame( 'cancelled', JobRunner::status( 't' )['result'] );
		$this->assertFalse( wp_next_scheduled( 'perfllms_job', array( 't' ) ) );
		$this->assertFalse( JobRunner::cancel( 't' ) );
		$this->assertCount( 1, $this->ended );
	}

	public function test_cancel_during_batch_ends_after_it() {
		$this->register(
			function () {
				JobRunner::cancel( 't' );
				return array(
					'state' => array( 'x' => 1 ),
					'done'  => false,
				);
			}
		);
		JobRunner::start( 't' );
		JobRunner::run( 't' );
		$this->assertSame( 'cancelled', JobRunner::status( 't' )['result'] );
		$this->assertSame( array( 'x' => 1 ), $this->ended[0][1] );
		$this->assertFalse( wp_next_scheduled( 'perfllms_job', array( 't' ) ) );
	}

	public function test_throwing_callback_fails_and_keeps_state() {
		$this->register(
			function ( array $state ) {
				if ( empty( $state['n'] ) ) {
					return array(
						'state' => array( 'n' => 1 ),
						'done'  => false,
					);
				}
				throw new \RuntimeException( 'boom' );
			}
		);
		JobRunner::start( 't' );
		JobRunner::run( 't' );
		JobRunner::run( 't' );
		$status = JobRunner::status( 't' );
		$this->assertSame( 'failed', $status['result'] );
		$this->assertSame( 'boom', $status['last_error'] );
		$this->assertSame( array( 'failed', array( 'n' => 1 ), 'boom' ), $this->ended[0] );
	}

	public function test_locks() {
		$this->register( $this->counting() );
		JobRunner::start( 't' );
		$job         = get_option( 'perfllms_job_t' );
		$job['lock'] = time() - 10;
		update_option( 'perfllms_job_t', $job, false );
		JobRunner::run( 't' );
		$this->assertNull( $this->deadline );

		$job['lock'] = time() - 200;
		update_option( 'perfllms_job_t', $job, false );
		JobRunner::run( 't' );
		$this->assertNotNull( $this->deadline );
	}

	public function test_second_runner_leaves_one_dispatch_that_finishes_the_job() {
		$this->register( $this->counting() );
		JobRunner::start( 't' );
		wp_clear_scheduled_hook( 'perfllms_job', array( 't' ) ); // The first runner took the dispatch.
		$job         = get_option( 'perfllms_job_t' );
		$job['lock'] = time() - 5;
		update_option( 'perfllms_job_t', $job, false );

		JobRunner::run( 't' );
		JobRunner::run( 't' );
		$this->assertNull( $this->deadline );
		$this->assertNotFalse( wp_next_scheduled( 'perfllms_job', array( 't' ) ), 'A running job keeps a dispatch.' );
		$this->assertCount( 1, _get_cron_array() ? array_filter( _get_cron_array(), fn( $e ) => isset( $e['perfllms_job'] ) ) : array() );

		$job['lock'] = time() - 200; // The lock goes stale.
		update_option( 'perfllms_job_t', $job, false );
		for ( $i = 0; $i < 3; $i++ ) {
			JobRunner::run( 't' );
		}
		$this->assertSame( 'done', JobRunner::status( 't' )['result'] );
	}

	public function test_a_batch_holds_a_dispatch_in_case_it_dies() {
		$pending = null;
		$this->register(
			function () use ( &$pending ) {
				$pending = wp_next_scheduled( 'perfllms_job', array( 't' ) );
				return array( 'done' => false );
			}
		);
		JobRunner::start( 't' );
		wp_clear_scheduled_hook( 'perfllms_job', array( 't' ) ); // The runner took the dispatch.
		JobRunner::run( 't' );
		$this->assertNotNull( $pending, 'A dispatch is pending while the batch works.' );
		$this->assertNotFalse( $pending );
		$this->assertGreaterThan( time() + 60, $pending, 'It waits for the lock to go stale.' );
	}

	public function test_stop_all() {
		$this->register( $this->counting() );
		JobRunner::start( 't' );
		$this->assertNotFalse( wp_next_scheduled( 'perfllms_job', array( 't' ) ) );
		JobRunner::stop_all();
		$this->assertFalse( wp_next_scheduled( 'perfllms_job', array( 't' ) ) );
		$this->assertSame( 'cancelled', JobRunner::status( 't' )['result'] );
	}

	public function test_action_scheduler_path() {
		if ( ! function_exists( 'as_enqueue_async_action' ) ) {
			$this->markTestSkipped( 'Action Scheduler is not loaded.' );
		}
		JobRunner::use_backend( 'action-scheduler' );
		$query = array(
			'hook'   => 'perfllms_job',
			'group'  => 'performant-llms-txt',
			'status' => \ActionScheduler_Store::STATUS_PENDING,
		);
		$this->register( $this->counting() );
		JobRunner::start( 't' );
		$this->assertCount( 1, as_get_scheduled_actions( $query, 'ids' ) );
		JobRunner::stop_all();
		$this->assertCount( 0, as_get_scheduled_actions( $query, 'ids' ) );
	}

	public function test_recurring_schedules_once_and_stop_all_removes_it() {
		JobRunner::register_recurring( 'perfllms_test_tick', 900, '__return_true' );
		JobRunner::schedule_recurring( 'perfllms_test_tick' );
		JobRunner::schedule_recurring( 'perfllms_test_tick' );
		$count = 0;
		foreach ( _get_cron_array() as $events ) {
			$count += isset( $events['perfllms_test_tick'] ) ? count( $events['perfllms_test_tick'] ) : 0;
		}
		$this->assertSame( 1, $count );
		$this->assertTrue( JobRunner::is_recurring_scheduled( 'perfllms_test_tick' ) );
		JobRunner::stop_all();
		$this->assertFalse( JobRunner::is_recurring_scheduled( 'perfllms_test_tick' ) );
	}

	public function test_recurring_on_action_scheduler() {
		if ( ! function_exists( 'as_schedule_recurring_action' ) ) {
			$this->markTestSkipped( 'Action Scheduler is not loaded.' );
		}
		JobRunner::use_backend( 'action-scheduler' );
		JobRunner::register_recurring( 'perfllms_test_tick', 900, '__return_true' );
		JobRunner::schedule_recurring( 'perfllms_test_tick' );
		$ids = as_get_scheduled_actions(
			array(
				'hook'   => 'perfllms_test_tick',
				'group'  => JobRunner::GROUP,
				'status' => 'pending',
			),
			'ids'
		);
		$this->assertNotEmpty( $ids );
		JobRunner::stop_all();
	}
}
