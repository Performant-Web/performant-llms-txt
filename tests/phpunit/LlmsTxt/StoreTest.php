<?php
/**
 * Tests for the stored file and its flags (SPEC F2).
 *
 * @package Performant\LlmsTxt
 */

namespace Performant\LlmsTxt\Tests\LlmsTxt;

use Performant\LlmsTxt\Core\State;
use Performant\LlmsTxt\LlmsTxt\Store;
use WP_UnitTestCase;

/**
 * Covers Store.
 */
class StoreTest extends WP_UnitTestCase {

	public function set_up() {
		parent::set_up();
		delete_option( Store::OPTION );
		delete_option( State::OPTION );
	}

	public function test_replace_stores_every_field_and_fires_once() {
		$fired = array();
		add_action(
			'perfllms_built',
			function ( $info ) use ( &$fired ) {
				$fired[] = $info;
			}
		);
		$this->assertNull( Store::get() );
		Store::replace(
			array(
				'body'   => "# A\n",
				'built'  => 1700000000,
				'types'  => array( 'post' => 3 ),
				'total'  => 3,
				'capped' => true,
				'copies' => false,
			)
		);
		$record = Store::get();
		$this->assertSame( "# A\n", $record['body'] );
		$this->assertSame( 1700000000, $record['built'] );
		$this->assertSame( array( 'post' => 3 ), $record['types'] );
		$this->assertSame( 3, $record['total'] );
		$this->assertTrue( $record['capped'] );
		$this->assertFalse( $record['copies'] );
		$this->assertFalse( $record['held'] );
		$autoload = $GLOBALS['wpdb']->get_var( $GLOBALS['wpdb']->prepare( "SELECT autoload FROM {$GLOBALS['wpdb']->options} WHERE option_name = %s", Store::OPTION ) );
		$this->assertNotContains( $autoload, array( 'yes', 'on', 'auto', 'auto-on' ) );
		$this->assertCount( 1, $fired );
		$this->assertSame( array( 'built', 'types', 'total', 'capped', 'copies' ), array_keys( $fired[0] ) );
	}

	public function test_flag_stale_writes_once() {
		$writes = 0;
		add_action(
			'update_option_' . State::OPTION,
			function () use ( &$writes ) {
				++$writes;
			}
		);
		add_action(
			'added_option',
			function ( $name ) use ( &$writes ) {
				if ( State::OPTION === $name ) {
					++$writes;
				}
			}
		);
		Store::flag_stale();
		Store::flag_stale();
		$this->assertTrue( Store::is_stale() );
		$this->assertSame( 1, $writes );
		Store::clear_stale();
		$this->assertFalse( Store::is_stale() );
		$this->assertFalse( State::value( 'stale' ) );
	}

	public function test_error_round_trip() {
		$this->assertSame( '', Store::error() );
		Store::set_error( 'boom' );
		$this->assertSame( 'boom', Store::error() );
		$this->assertSame( 'boom', State::value( 'build_error' ) );
		Store::clear_error();
		$this->assertSame( '', Store::error() );
	}

	public function test_hold_sets_held_and_changes_nothing_else() {
		Store::hold();
		$this->assertNull( Store::get() );
		Store::replace(
			array(
				'body'  => '# A',
				'total' => 3,
			)
		);
		$before = Store::get();
		Store::hold();
		$after = Store::get();
		$this->assertTrue( $after['held'] );
		unset( $before['held'], $after['held'] );
		$this->assertSame( $before, $after );
	}
}
