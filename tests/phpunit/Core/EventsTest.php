<?php
/**
 * Tests for the event log.
 *
 * @package Performant\LlmsTxt
 */

namespace Performant\LlmsTxt\Tests\Core;

use Performant\LlmsTxt\Core\Events;
use WP_UnitTestCase;

/**
 * Covers Core\Events.
 */
class EventsTest extends WP_UnitTestCase {

	/**
	 * A UTC timestamp in the log's format, the given number of seconds from now.
	 *
	 * @param int $offset Seconds to add (negative for the past).
	 */
	private function stamp( int $offset = 0 ): string {
		return gmdate( 'Y-m-d\TH:i:s\Z', time() + $offset );
	}

	/**
	 * Store entries directly, as if an earlier request had written them.
	 *
	 * @param array<int,array<string,mixed>> $entries Entries, in the order written.
	 */
	private function seed( array $entries ): void {
		update_option( Events::OPTION, wp_json_encode( $entries ), false );
	}

	/**
	 * One stored entry, timed the given seconds from now.
	 *
	 * @param string $type   Event type.
	 * @param int    $offset Seconds from now (negative for the past).
	 * @return array<string,mixed>
	 */
	private function entry( string $type, int $offset = 0 ): array {
		return array(
			'time'    => $this->stamp( $offset ),
			'type'    => $type,
			'result'  => 'ok',
			'message' => '',
			'data'    => array(),
		);
	}

	public function test_failure_stores_one_entry_with_utc_time() {
		Events::failure( 'build', 'Table missing', array( 'batch' => 3 ) );
		$recent = Events::recent();
		$this->assertCount( 1, $recent );
		$this->assertSame( 'build', $recent[0]['type'] );
		$this->assertSame( 'failure', $recent[0]['result'] );
		$this->assertSame( 'Table missing', $recent[0]['message'] );
		$this->assertSame( array( 'batch' => 3 ), $recent[0]['data'] );
		$this->assertMatchesRegularExpression( '/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}Z$/', $recent[0]['time'] );
	}

	public function test_record_is_ok_with_empty_message() {
		Events::record( 'live_check' );
		$recent = Events::recent();
		$this->assertSame( 'ok', $recent[0]['result'] );
		$this->assertSame( '', $recent[0]['message'] );
		$this->assertSame( array(), $recent[0]['data'] );
	}

	public function test_recent_is_newest_first_by_time_then_by_order_written() {
		$this->seed(
			array(
				$this->entry( 'old', -60 ),
				$this->entry( 'tie_first', -10 ),
				$this->entry( 'tie_second', -10 ),
			)
		);
		$this->assertSame(
			array( 'tie_second', 'tie_first', 'old' ),
			wp_list_pluck( Events::recent(), 'type' )
		);
	}

	public function test_recent_defaults_to_twenty_and_respects_limit() {
		$entries = array();
		for ( $i = 0; $i < 25; $i++ ) {
			$entries[] = $this->entry( "e$i" );
		}
		$this->seed( $entries );
		$this->assertCount( 20, Events::recent() );
		$this->assertCount( 3, Events::recent( 3 ) );
	}

	public function test_thousand_and_first_entry_drops_the_oldest_written() {
		$entries = array();
		for ( $i = 0; $i < 1000; $i++ ) {
			$entries[] = $this->entry( "e$i" );
		}
		$this->seed( $entries );
		Events::record( 'new' );
		$all = json_decode( get_option( Events::OPTION ), true );
		$this->assertCount( 1000, $all );
		$this->assertSame( 'e1', $all[0]['type'] );
		$this->assertSame( 'new', $all[999]['type'] );
	}

	public function test_entry_older_than_thirty_days_is_dropped_on_write() {
		$this->seed(
			array(
				$this->entry( 'too_old', -31 * DAY_IN_SECONDS ),
				$this->entry( 'kept', -29 * DAY_IN_SECONDS ),
			)
		);
		Events::record( 'new' );
		$this->assertSame( array( 'new', 'kept' ), wp_list_pluck( Events::recent(), 'type' ) );
	}

	public function test_array_in_data_is_dropped_and_long_string_is_cut() {
		$details = array(
			'nested' => array( 'a' => 1 ),
			'long'   => str_repeat( 's', 300 ),
			'n'      => 2,
		);
		Events::failure( 'build', str_repeat( 'm', 600 ), $details );
		$entry = Events::recent()[0];
		$this->assertSame(
			array(
				'long' => str_repeat( 's', 200 ),
				'n'    => 2,
			),
			$entry['data']
		);
		$this->assertSame( 500, mb_strlen( $entry['message'] ) );
	}

	public function test_option_is_not_autoloaded() {
		Events::record( 'build' );
		$this->assertArrayNotHasKey( Events::OPTION, wp_load_alloptions( true ) );
	}

	public function test_invalid_json_reads_as_empty_and_next_write_succeeds() {
		update_option( Events::OPTION, 'garbage', false );
		$this->assertSame( array(), Events::recent() );
		Events::record( 'build' );
		$this->assertSame( array( 'build' ), wp_list_pluck( Events::recent(), 'type' ) );
	}
}
