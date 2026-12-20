<?php
/**
 * The batched, resumable job runner (CORE C5).
 *
 * @package Performant\LlmsTxt
 */

namespace Performant\LlmsTxt\Core;

/**
 * Runs registered jobs one batch at a time on Action Scheduler or WP-Cron. Knows nothing about llms.txt.
 * Each job keeps one option, `perfllms_job_<name>` (autoload off).
 */
final class JobRunner {

	public const HOOK  = 'perfllms_job';
	public const GROUP = 'performant-llms-txt';

	/**
	 * Registered jobs: name => callback, time_limit, on_end.
	 *
	 * @var array<string,array<string,mixed>>
	 */
	private static array $jobs = array();

	/**
	 * Forced backend, for tests: 'wp-cron', 'action-scheduler' or '' for automatic.
	 *
	 * @var string
	 */
	private static string $backend = '';

	/**
	 * Register a job.
	 *
	 * @param string              $name Job name.
	 * @param array<string,mixed> $args `callback`, optional `time_limit` (seconds, default 20) and `on_end`.
	 */
	public static function register( string $name, array $args ): void {
		self::$jobs[ $name ] = array(
			'callback'   => $args['callback'],
			'time_limit' => isset( $args['time_limit'] ) ? max( 1, (int) $args['time_limit'] ) : 20,
			'on_end'     => $args['on_end'] ?? null,
		);
	}

	/**
	 * Choose the dispatch path.
	 *
	 * @internal For tests.
	 * @param string $backend 'wp-cron', 'action-scheduler' or '' for automatic.
	 */
	public static function use_backend( string $backend ): void {
		self::$backend = $backend;
	}

	/**
	 * Start a job.
	 *
	 * @param string              $name  Job name.
	 * @param array<string,mixed> $state Initial state.
	 * @return bool False when the job is unknown or already running.
	 */
	public static function start( string $name, array $state = array() ): bool {
		if ( ! isset( self::$jobs[ $name ] ) || self::load( $name )['running'] ) {
			return false;
		}
		self::save(
			$name,
			array_merge(
				self::defaults(),
				array(
					'running' => true,
					'state'   => $state,
					'started' => time(),
				)
			)
		);
		self::dispatch( $name );
		return true;
	}

	/**
	 * A job's status.
	 *
	 * @param string $name Job name.
	 * @return array<string,mixed> running, progress, started, finished, result, last_error.
	 */
	public static function status( string $name ): array {
		$job = self::load( $name );
		return array(
			'running'    => $job['running'],
			'progress'   => $job['progress'],
			'started'    => $job['started'],
			'finished'   => $job['finished'],
			'result'     => $job['result'],
			'last_error' => $job['last_error'],
		);
	}

	/**
	 * Cancel a job: it stops within one batch.
	 *
	 * @param string $name Job name.
	 * @return bool True when a job was running.
	 */
	public static function cancel( string $name ): bool {
		$job = self::load( $name );
		if ( ! $job['running'] ) {
			return false;
		}
		$job['cancel'] = true;
		self::save( $name, $job );
		self::unschedule( $name );
		if ( ! self::lock_is_fresh( $name, $job ) ) {
			self::end( $name, $job, 'cancelled', '' );
		}
		return true;
	}

	/**
	 * Run one batch (the `perfllms_job` hook handler).
	 *
	 * @param string $name Job name.
	 */
	public static function run( $name ): void {
		$name = (string) $name;
		if ( ! isset( self::$jobs[ $name ] ) ) {
			return;
		}
		$job = self::load( $name );
		if ( ! $job['running'] ) {
			return;
		}
		if ( $job['cancel'] ) {
			self::end( $name, $job, 'cancelled', '' );
			return;
		}
		if ( self::lock_is_fresh( $name, $job ) ) {
			return; // Another batch is working.
		}
		$job['lock'] = time();
		self::save( $name, $job );

		try {
			$out = call_user_func( self::$jobs[ $name ]['callback'], $job['state'], microtime( true ) + self::$jobs[ $name ]['time_limit'] );
		} catch ( \Throwable $e ) {
			self::end( $name, self::fresh( $name ), 'failed', $e->getMessage() );
			return;
		}

		// Re-read so a cancel set during the batch is seen and not overwritten.
		$job             = self::fresh( $name );
		$job['state']    = is_array( $out['state'] ?? null ) ? $out['state'] : $job['state'];
		$job['progress'] = self::progress( $out['progress'] ?? array() );
		$job['lock']     = 0;
		if ( $job['cancel'] ) {
			self::end( $name, $job, 'cancelled', '' );
		} elseif ( ! empty( $out['done'] ) ) {
			self::end( $name, $job, 'done', '' );
		} else {
			self::save( $name, $job );
			self::dispatch( $name );
		}
	}

	/**
	 * Deactivation: cancel every running job and remove every pending dispatch.
	 */
	public static function stop_all(): void {
		foreach ( array_keys( self::$jobs ) as $name ) {
			$job = self::load( $name );
			if ( $job['running'] ) {
				self::end( $name, $job, 'cancelled', '' );
			}
		}
		wp_unschedule_hook( self::HOOK );
		if ( function_exists( 'as_unschedule_all_actions' ) ) {
			as_unschedule_all_actions( '', array(), self::GROUP );
		}
	}

	/**
	 * Finish a job and tell its owner, once.
	 *
	 * @param string              $name   Job name.
	 * @param array<string,mixed> $job    The job record.
	 * @param string              $result done, failed or cancelled.
	 * @param string              $error  Message for a failure.
	 */
	private static function end( string $name, array $job, string $result, string $error ): void {
		$job['running']    = false;
		$job['finished']   = time();
		$job['result']     = $result;
		$job['last_error'] = $error;
		$job['lock']       = 0;
		$job['cancel']     = false;
		self::save( $name, $job );
		self::unschedule( $name );
		$on_end = self::$jobs[ $name ]['on_end'] ?? null;
		if ( is_callable( $on_end ) ) {
			call_user_func( $on_end, $result, $job['state'], $error );
		}
	}

	/**
	 * Queue the next batch.
	 *
	 * @param string $name Job name.
	 */
	private static function dispatch( string $name ): void {
		if ( self::use_action_scheduler() ) {
			// @phpstan-ignore-next-line Action Scheduler is optional.
			as_enqueue_async_action( self::HOOK, array( $name ), self::GROUP );
		} else {
			wp_schedule_single_event( time(), self::HOOK, array( $name ) );
		}
	}

	/**
	 * Remove a job's pending dispatches.
	 *
	 * @param string $name Job name.
	 */
	private static function unschedule( string $name ): void {
		wp_clear_scheduled_hook( self::HOOK, array( $name ) );
		if ( function_exists( 'as_unschedule_all_actions' ) ) {
			as_unschedule_all_actions( self::HOOK, array( $name ), self::GROUP );
		}
	}

	/**
	 * Whether to dispatch on Action Scheduler.
	 */
	private static function use_action_scheduler(): bool {
		if ( '' !== self::$backend ) {
			return 'action-scheduler' === self::$backend;
		}
		return function_exists( 'as_enqueue_async_action' );
	}

	/**
	 * Whether another batch holds the lock.
	 *
	 * @param string              $name Job name.
	 * @param array<string,mixed> $job  The job record.
	 */
	private static function lock_is_fresh( string $name, array $job ): bool {
		return $job['lock'] > 0 && ( time() - $job['lock'] ) < ( self::$jobs[ $name ]['time_limit'] ?? 20 ) + 60;
	}

	/**
	 * Clean a progress value.
	 *
	 * @param mixed $progress Progress from a callback.
	 * @return array{done:int,total:int}
	 */
	private static function progress( $progress ): array {
		$progress = is_array( $progress ) ? $progress : array();
		return array(
			'done'  => (int) ( $progress['done'] ?? 0 ),
			'total' => (int) ( $progress['total'] ?? 0 ),
		);
	}

	/**
	 * An empty job record.
	 *
	 * @return array<string,mixed>
	 */
	private static function defaults(): array {
		return array(
			'running'    => false,
			'state'      => array(),
			'progress'   => array(
				'done'  => 0,
				'total' => 0,
			),
			'started'    => null,
			'finished'   => null,
			'result'     => '',
			'last_error' => '',
			'lock'       => 0,
			'cancel'     => false,
		);
	}

	/**
	 * Read a job record, bypassing the object cache.
	 *
	 * @param string $name Job name.
	 * @return array<string,mixed>
	 */
	private static function fresh( string $name ): array {
		wp_cache_delete( self::option( $name ), 'options' );
		return self::load( $name );
	}

	/**
	 * Read a job record.
	 *
	 * @param string $name Job name.
	 * @return array<string,mixed>
	 */
	private static function load( string $name ): array {
		$stored = get_option( self::option( $name ), array() );
		return array_merge( self::defaults(), is_array( $stored ) ? $stored : array() );
	}

	/**
	 * Write a job record, never autoloaded.
	 *
	 * @param string              $name Job name.
	 * @param array<string,mixed> $job  The job record.
	 */
	private static function save( string $name, array $job ): void {
		update_option( self::option( $name ), $job, false );
	}

	/**
	 * Option name.
	 *
	 * @param string $name Job name.
	 */
	private static function option( string $name ): string {
		return 'perfllms_job_' . $name;
	}
}
