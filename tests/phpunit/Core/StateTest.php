<?php
/**
 * Tests for the run-state store.
 *
 * @package Performant\LlmsTxt
 */

namespace Performant\LlmsTxt\Tests\Core;

use Performant\LlmsTxt\Core\State;
use WP_UnitTestCase;

/**
 * Covers Core\State.
 */
class StateTest extends WP_UnitTestCase {

	public function test_update_then_value() {
		State::update( array( 'stale' => true ) );
		$this->assertTrue( State::value( 'stale' ) );
		$this->assertSame( 'x', State::value( 'missing', 'x' ) );
	}

	public function test_identical_update_makes_no_write() {
		global $wpdb;
		if ( ! defined( 'SAVEQUERIES' ) ) {
			define( 'SAVEQUERIES', true ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- WordPress's own switch.
		}
		State::update( array( 'stale' => true ) );
		$wpdb->queries = array();
		$saved         = $wpdb->suppress_errors();
		State::update( array( 'stale' => true ) );
		$wpdb->suppress_errors( $saved );
		$writes = array_filter(
			(array) $wpdb->queries,
			static fn( $q ) => preg_match( '/^\s*(INSERT|UPDATE|DELETE|REPLACE)/i', $q[0] )
		);
		$this->assertSame( array(), array_values( $writes ) );
	}

	public function test_merging_keeps_other_keys() {
		State::update( array( 'stale' => true ) );
		State::update( array( 'build_error' => 'oops' ) );
		$this->assertSame(
			array(
				'stale'       => true,
				'build_error' => 'oops',
			),
			State::get()
		);
	}

	public function test_not_autoloaded_and_bad_json_is_empty() {
		State::update( array( 'stale' => false ) );
		$this->assertArrayNotHasKey( 'perfllms_state', wp_load_alloptions( true ) );
		update_option( 'perfllms_state', 'garbage', false );
		$this->assertSame( array(), State::get() );
	}
}
