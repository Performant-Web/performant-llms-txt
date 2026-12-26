<?php
/**
 * The llms.txt build job (SPEC F2, §9).
 *
 * @package Performant\LlmsTxt
 */

namespace Performant\LlmsTxt;

use Performant\LlmsTxt\Core\Events;
use Performant\LlmsTxt\Core\JobRunner;
use Performant\LlmsTxt\Core\Settings;
use Performant\LlmsTxt\Core\State;
use Performant\LlmsTxt\LlmsTxt\Builder;
use Performant\LlmsTxt\LlmsTxt\Full;
use Performant\LlmsTxt\LlmsTxt\Store;

/**
 * Runs the build on the job runner, in batches, and decides what happens when it ends.
 * The stored file is replaced only when a build finishes, so a failed or cancelled build leaves the earlier one.
 */
final class Jobs {

	public const BUILD       = 'build';
	public const REFRESH     = 'perfllms_refresh';
	private const INTERVAL   = 900;
	private const BATCH      = 200;
	private const TIME_LIMIT = 20;

	/**
	 * Register the build job with the runner.
	 */
	public static function register(): void {
		JobRunner::register(
			self::BUILD,
			array(
				'callback'   => array( self::class, 'build_batch' ),
				'time_limit' => self::TIME_LIMIT,
				'on_end'     => array( self::class, 'build_ended' ),
			)
		);
		JobRunner::register_recurring( self::REFRESH, self::INTERVAL, array( self::class, 'refresh' ) );
	}

	/**
	 * Keep the refresh scheduled while llms.txt or Markdown copies are on, and only then.
	 */
	public static function sync_refresh(): void {
		if ( '1' === (string) get_option( 'perfllms_llms_on' ) || '1' === (string) get_option( 'perfllms_md_on' ) ) {
			JobRunner::schedule_recurring( self::REFRESH );
		} else {
			JobRunner::unschedule_recurring( self::REFRESH );
		}
	}

	/**
	 * One refresh: build when the file is flagged out of date and nothing is running.
	 * A failed or cancelled build leaves the flag set, so the next refresh retries it.
	 */
	public static function refresh(): void {
		if ( Store::is_stale() && '1' === (string) get_option( 'perfllms_llms_on' ) ) {
			self::start_build();
		}
		$today = gmdate( 'Y-m-d' );
		if ( State::value( 'trim_day' ) !== $today ) {
			Reads::trim_old();
			State::update( array( 'trim_day' => $today ) );
		}
	}

	/**
	 * Start a build.
	 *
	 * @return bool False when a build is already running.
	 */
	public static function start_build(): bool {
		if ( JobRunner::status( self::BUILD )['running'] ) {
			return false;
		}
		Store::clear_stale();
		return JobRunner::start( self::BUILD, Builder::start() );
	}

	/**
	 * Ask for a build from any trigger other than the owner's button.
	 *
	 * @return string `started`, or `queued` when a build is running (the file is flagged out of date).
	 */
	public static function request_build(): string {
		if ( self::start_build() ) {
			return 'started';
		}
		Store::flag_stale();
		return 'queued';
	}

	/**
	 * Cancel the running build.
	 *
	 * @return bool True when a build was running.
	 */
	public static function cancel_build(): bool {
		return JobRunner::cancel( self::BUILD );
	}

	/**
	 * The build's status.
	 *
	 * @return array{running:bool,progress:array<string,int>}
	 */
	public static function build_status(): array {
		$status = JobRunner::status( self::BUILD );
		return array(
			'running'  => (bool) $status['running'],
			'progress' => (array) $status['progress'],
		);
	}

	/**
	 * One batch of the build.
	 *
	 * @param array<string,mixed> $state    The build state.
	 * @param float               $deadline A microtime() float.
	 * @return array<string,mixed>
	 */
	public static function build_batch( array $state, float $deadline ): array {
		$result = Builder::step( $state, self::BATCH, $deadline );
		$state  = $result['state'];
		$done   = $result['done'];
		$pages  = 0;
		if ( $done && 'off' !== (string) Settings::value( 'full' ) ) {
			// Second phase (SPEC F12): the text of the pages the entry list holds.
			if ( ! isset( $state['full'] ) ) {
				$state['full'] = Full::start( $state );
			}
			$state['full'] = Full::step( $state['full'], $deadline );
			$done          = (bool) $state['full']['done'];
			$pages         = (int) $state['full']['next'];
		}
		return array(
			'state'    => $state,
			'done'     => $done,
			'progress' => array(
				'done'  => (int) $state['read'] + $pages,
				'total' => 0,
			),
		);
	}

	/**
	 * What happens when the build ends.
	 *
	 * @param string              $result done, failed or cancelled.
	 * @param array<string,mixed> $state  The build state.
	 * @param string              $error  The failure message.
	 */
	public static function build_ended( string $result, array $state, string $error ): void {
		if ( 'done' === $result ) {
			$record = Builder::finish( $state );
			$full   = isset( $state['full'] ) ? Full::finish( $state['full'] ) : null;
			Store::replace(
				$record + array(
					'full'       => null !== $full,
					'full_pages' => (int) ( $full['pages'] ?? 0 ),
				)
			);
			if ( null !== $full ) {
				Store::replace_full( $full + array( 'full' => (string) Settings::value( 'full' ) ) );
			}
			Store::clear_error();
			if ( Store::is_stale() ) {
				self::start_build();
			}
			return;
		}
		if ( 'failed' === $result ) {
			Events::failure( self::BUILD, $error );
			Store::set_error( $error );
		}
		Store::flag_stale();
	}
}
