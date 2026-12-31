<?php
/**
 * Lifecycle activation, the reads table and migrations (SPEC §11, §14).
 *
 * @package Performant\LlmsTxt
 */

namespace Performant\LlmsTxt\Tests;

use Performant\LlmsTxt\Core\Settings;
use Performant\LlmsTxt\Core\State;
use Performant\LlmsTxt\Lifecycle;
use Performant\LlmsTxt\LiveCheck;
use Performant\LlmsTxt\LlmsTxt\Store;
use WP_UnitTestCase;

/**
 * Covers activate(), ensure_table(), maybe_upgrade() and per-site set-up.
 */
class LifecycleTest extends WP_UnitTestCase {

	public function set_up() {
		parent::set_up();
		remove_filter( 'query', array( $this, '_create_temporary_tables' ) );
		remove_filter( 'query', array( $this, '_drop_temporary_tables' ) );
		$this->drop();
	}

	public function tear_down() {
		$this->drop();
		$GLOBALS['wpdb']->query( 'COMMIT' ); // phpcs:ignore WordPress.DB -- DDL committed earlier, so the rollback would keep stale state.
		parent::tear_down();
	}

	private function drop(): void {
		global $wpdb;
		$wpdb->query( 'DROP TABLE IF EXISTS `' . $wpdb->prefix . 'perfllms_reads`' ); // phpcs:ignore WordPress.DB
		foreach ( array( 'perfllms_llms_on', 'perfllms_md_on', 'perfllms_db_version', 'perfllms_state' ) as $name ) {
			delete_option( $name );
		}
		delete_site_option( 'perfllms_cleaned' );
		if ( is_multisite() ) { // DDL commits, so the rollback won't undo these.
			$active = (array) get_site_option( 'active_sitewide_plugins', array() );
			unset( $active[ plugin_basename( PERFLLMS_FILE ) ] );
			update_site_option( 'active_sitewide_plugins', $active );
		}
	}

	private function exists( string $prefix ): bool {
		global $wpdb;
		$table = $prefix . 'perfllms_reads';
		return $table === $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) ); // phpcs:ignore WordPress.DB
	}

	public function test_activate_creates_the_exact_table(): void {
		global $wpdb;
		Lifecycle::activate();
		$table = $wpdb->prefix . 'perfllms_reads';

		$cols = $wpdb->get_results( "DESCRIBE `{$table}`", ARRAY_A ); // phpcs:ignore WordPress.DB
		$got  = array();
		foreach ( $cols as $c ) {
			$got[ $c['Field'] ] = strtolower( preg_replace( '/\(\d+\)/', '', $c['Type'] ) );
		}
		$this->assertSame(
			array(
				'id'        => 'bigint unsigned',
				'read_at'   => 'datetime',
				'bot'       => 'varchar',
				'kind'      => 'varchar',
				'object_id' => 'bigint unsigned',
				'status'    => 'smallint',
			),
			$got
		);

		$keys = array();
		foreach ( $wpdb->get_results( "SHOW INDEX FROM `{$table}`", ARRAY_A ) as $k ) { // phpcs:ignore WordPress.DB
			$keys[ $k['Key_name'] ][] = $k['Column_name'];
		}
		$this->assertSame(
			array(
				'PRIMARY'     => array( 'id' ),
				'read_at'     => array( 'read_at' ),
				'bot_read_at' => array(
					'bot',
					'read_at',
				),
				'kind_object' => array(
					'kind',
					'object_id',
				),
			),
			$keys
		);
		$this->assertSame( '', State::value( 'table_error' ) );
	}

	public function test_options_are_autoloaded_and_small(): void {
		global $wpdb;
		Lifecycle::activate();
		$names = array( 'perfllms_llms_on', 'perfllms_md_on', 'perfllms_db_version' );
		$bytes = 0;
		foreach ( $names as $name ) {
			$row = $wpdb->get_row( $wpdb->prepare( "SELECT option_value, autoload FROM {$wpdb->options} WHERE option_name = %s", $name ) ); // phpcs:ignore WordPress.DB
			$this->assertNotNull( $row, $name );
			$this->assertContains( $row->autoload, array( 'yes', 'on', 'auto-on', 'auto' ), $name );
			$bytes += strlen( $row->option_value );
		}
		$this->assertLessThan( 100, $bytes );
	}

	public function test_activate_is_silent_and_idempotent(): void {
		$requests = 0;
		add_filter(
			'pre_http_request',
			function () use ( &$requests ) {
				++$requests;
				return false;
			}
		);
		ob_start();
		Lifecycle::activate();
		Lifecycle::activate();
		$out = ob_get_clean();

		$this->assertSame( '', $out );
		$this->assertSame( 0, $requests );
		$this->assertFalse( wp_next_scheduled( 'perfllms_refresh' ) );
		$this->assertFalse( wp_next_scheduled( 'perfllms_job' ) );
		$this->assertSame( 0, (int) get_option( 'perfllms_llms_on' ) );
		$this->assertSame( '1', get_option( 'perfllms_db_version' ) );
	}

	public function test_activation_keeps_a_switch_that_is_on(): void {
		update_option( 'perfllms_llms_on', 1 );
		Lifecycle::activate();
		$this->assertEquals( 1, get_option( 'perfllms_llms_on' ) );
	}

	public function test_a_failing_create_is_stored_not_raised(): void {
		$fail = static function ( $sql ) {
			return 0 === stripos( ltrim( $sql ), 'CREATE TABLE' ) ? 'CREATE TABLE perfllms_broken (' : $sql;
		};
		add_filter( 'query', $fail );
		$GLOBALS['wpdb']->suppress_errors( true );
		Lifecycle::activate();
		remove_filter( 'query', $fail );
		$GLOBALS['wpdb']->suppress_errors( false );

		$this->assertNotSame( '', State::value( 'table_error' ) );
	}

	public function test_maybe_upgrade(): void {
		update_option( 'perfllms_db_version', '0' );
		Lifecycle::maybe_upgrade();
		$this->assertSame( '1', get_option( 'perfllms_db_version' ) );

		delete_option( 'perfllms_db_version' );
		Lifecycle::maybe_upgrade();
		$this->assertFalse( get_option( 'perfllms_db_version', false ) );
	}

	public function test_activate_clears_cleaned_but_cleaned_blocks_the_table(): void {
		if ( ! is_multisite() ) {
			$this->markTestSkipped( 'Multisite only.' );
		}
		update_site_option( 'perfllms_cleaned', 1 );
		$this->assertFalse( Lifecycle::ensure_table() );
		Lifecycle::activate();
		$this->assertFalse( get_site_option( 'perfllms_cleaned', false ) );
		$this->assertTrue( $this->exists( $GLOBALS['wpdb']->prefix ) );
	}

	public function test_new_site_gets_a_table_and_loses_it(): void {
		if ( ! is_multisite() ) {
			$this->markTestSkipped( 'Multisite only.' );
		}
		$network = array_merge( (array) get_site_option( 'active_sitewide_plugins', array() ), array( plugin_basename( PERFLLMS_FILE ) => time() ) );
		update_site_option( 'active_sitewide_plugins', $network );

		$id = self::factory()->blog->create();
		switch_to_blog( $id );
		$prefix = $GLOBALS['wpdb']->prefix;
		$this->assertTrue( $this->exists( $prefix ) );
		$this->assertSame( '1', get_option( 'perfllms_db_version' ) );
		restore_current_blog();

		wp_delete_site( $id );
		$this->assertFalse( $this->exists( $prefix ) );

		update_site_option( 'perfllms_cleaned', 1 );
		$id2 = self::factory()->blog->create();
		switch_to_blog( $id2 );
		$this->assertFalse( $this->exists( $GLOBALS['wpdb']->prefix ) );
		restore_current_blog();
	}

	public function test_reactivation_with_the_switch_on_holds_flags_and_schedules() {
		update_option( 'perfllms_llms_on', '1' );
		Store::replace(
			array(
				'body'  => '# S',
				'total' => 1,
			)
		);
		Lifecycle::activate();
		$this->assertTrue( Store::get()['held'] );
		$this->assertTrue( Store::is_stale() );
		foreach ( array( 'llms', 'md', 'robots' ) as $feature ) {
			$this->assertSame( 'unchecked', LiveCheck::stored( $feature )['state'] );
		}
		$this->assertNotFalse( wp_next_scheduled( 'perfllms_refresh' ) );
		wp_clear_scheduled_hook( 'perfllms_refresh' );
		delete_option( Store::OPTION );
	}

	public function test_first_activation_does_none_of_it() {
		Lifecycle::activate();
		$this->assertNull( State::value( 'live' ) );
		$this->assertFalse( wp_next_scheduled( 'perfllms_refresh' ) );
		$this->assertFalse( Store::is_stale() );
	}

	public function test_reactivation_with_a_bot_ticked_and_both_switches_off_marks_unchecked() {
		update_option( 'perfllms_llms_on', '0' );
		update_option( 'perfllms_md_on', '0' );
		Settings::update( array( 'blocked' => array( 'gptbot' ) ) );
		Lifecycle::activate();
		foreach ( array( 'llms', 'md', 'robots' ) as $feature ) {
			$this->assertSame( 'unchecked', LiveCheck::stored( $feature )['state'] );
		}
		$this->assertSame( array( 'gptbot' ), Settings::value( 'blocked' ) );
		delete_option( Settings::OPTION );
	}

	public function test_first_activation_ticks_no_bot() {
		delete_option( Settings::OPTION );
		Lifecycle::activate();
		$this->assertSame( array(), Settings::value( 'blocked' ) );
		$this->assertNull( State::value( 'live' ) );
	}

	public function test_reactivation_with_full_on_holds_the_full_text_and_flags_the_file() {
		update_option( 'perfllms_llms_on', '0' );
		update_option( 'perfllms_md_on', '0' );
		update_option( 'perfllms_full_on', '1' );
		Store::replace_full( array( 'body' => '# Full' ) );
		Store::clear_stale();
		Lifecycle::activate();
		$this->assertTrue( Store::get_full()['full_held'] );
		$this->assertTrue( Store::is_stale() );
		$this->assertSame( 'unchecked', LiveCheck::stored( 'full' )['state'] );
		$this->assertNotFalse( wp_next_scheduled( 'perfllms_refresh' ) );
		wp_clear_scheduled_hook( 'perfllms_refresh' );
		delete_option( Store::FULL_OPTION );
		update_option( 'perfllms_full_on', '0' );
	}
}
