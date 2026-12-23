<?php
/**
 * Tests for the WP-CLI helpers (SPEC F8, §14); WP-CLI itself is not loaded.
 *
 * @package Performant\LlmsTxt
 */

namespace Performant\LlmsTxt\Tests;

require_once dirname( __DIR__, 2 ) . '/tests/e2e/fixtures/llms-lab.php';

use Performant\LlmsTxt\Cli;
use Performant\LlmsTxt\Core\JobRunner;
use Performant\LlmsTxt\Lifecycle;
use Performant\LlmsTxt\LlmsTxt\Store;
use WP_UnitTestCase;

/**
 * Covers Cli's static methods.
 */
class CliTest extends WP_UnitTestCase {

	public function set_up() {
		parent::set_up();
		JobRunner::use_backend( 'wp-cron' );
		remove_filter( 'query', array( $this, '_create_temporary_tables' ) );
		remove_filter( 'query', array( $this, '_drop_temporary_tables' ) );
		global $wpdb;
		$wpdb->query( 'DROP TABLE IF EXISTS `' . $wpdb->prefix . 'perfllms_reads`' ); // phpcs:ignore WordPress.DB
		Lifecycle::ensure_table();
		$this->set_permalink_structure( '/%postname%/' );
	}

	public function tear_down() {
		global $wpdb;
		perfllms_lab_fail_build( false );
		$wpdb->query( 'DROP TABLE IF EXISTS `' . $wpdb->prefix . 'perfllms_reads`' ); // phpcs:ignore WordPress.DB
		$wpdb->query( 'COMMIT' ); // phpcs:ignore WordPress.DB
		parent::tear_down();
	}

	public function test_status_rows_on_a_fresh_site() {
		$rows = Cli::status_rows();
		$this->assertSame( array( 'llms', 'markdown', 'robots' ), array_column( $rows, 'feature' ) );
		foreach ( $rows as $row ) {
			$this->assertSame( array( 'feature', 'on', 'state', 'detail', 'checked' ), array_keys( $row ) );
			$this->assertSame( 'no', $row['on'] );
			$this->assertSame( 'off', $row['state'] );
			$this->assertSame( '', $row['checked'] );
		}
	}

	public function test_check_exit() {
		$row = static fn( $on, $state ) => array(
			'on'    => $on,
			'state' => $state,
		);
		$this->assertSame( 0, Cli::check_exit( array( $row( 'no', 'off' ), $row( 'no', 'off' ) ) ) );
		$this->assertSame( 0, Cli::check_exit( array( $row( 'yes', 'live' ), $row( 'yes', 'empty' ) ) ) );
		foreach ( array( 'plain', 'unchecked', 'file', 'other', 'not_found', 'failed', 'missing', 'not_root' ) as $state ) {
			$this->assertSame( 1, Cli::check_exit( array( $row( 'yes', 'live' ), $row( 'yes', $state ) ) ), $state );
		}
	}

	public function test_explain_result() {
		$ids   = perfllms_lab_seed();
		$draft = self::factory()->post->create( array( 'post_status' => 'draft' ) );
		$this->assertSame(
			array(
				'reason' => 'status',
				'exit'   => 1,
			),
			Cli::explain_result( (string) $draft )
		);
		$this->assertSame(
			array(
				'reason' => 'listed',
				'exit'   => 0,
			),
			Cli::explain_result( get_permalink( $ids['lab-post-1'] ) )
		);
		$this->assertSame(
			array(
				'reason' => 'not_found',
				'exit'   => 1,
			),
			Cli::explain_result( '99999999' )
		);
	}

	public function test_parse_days_and_format() {
		$this->assertSame( 7, Cli::parse_days( '7' ) );
		$this->assertSame( 30, Cli::parse_days( '30' ) );
		foreach ( array( '0', '14', 'abc', '' ) as $bad ) {
			$this->assertNull( Cli::parse_days( $bad ) );
		}
		$this->assertNull( Cli::parse_format( 'yaml', array( 'table', 'json', 'csv' ) ) );
		$this->assertNull( Cli::parse_format( 'csv', array( 'table', 'json' ) ) );
		$this->assertSame( 'csv', Cli::parse_format( 'csv', array( 'table', 'json', 'csv' ) ) );
	}

	public function test_reads_rows_and_csv() {
		perfllms_lab_seed_reads();
		$rows = Cli::reads_rows( 7 );
		$this->assertCount( 15, $rows );
		$keys = array( 'bot', 'operator', 'group', 'llms_reads', 'copy_reads', 'last_read' );
		foreach ( $rows as $row ) {
			$this->assertSame( $keys, array_keys( $row ) );
		}
		$claude = array_values( array_filter( $rows, static fn( $r ) => 'claudebot' === $r['bot'] ) )[0];
		$this->assertSame( 3, $claude['copy_reads'] );
		$this->assertNotSame( '', $claude['last_read'] );

		$stream = fopen( 'php://memory', 'w+' ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		fputcsv( $stream, $keys );
		foreach ( $rows as $row ) {
			fputcsv( $stream, $row );
		}
		rewind( $stream );
		$lines = array();
		$line  = fgetcsv( $stream );
		while ( false !== $line ) {
			$lines[] = $line;
			$line    = fgetcsv( $stream );
		}
		$this->assertCount( 16, $lines );
		$this->assertSame( $keys, $lines[0] );
	}

	public function test_run_build_succeeds() {
		perfllms_lab_seed();
		$ticked = 0;
		$result = Cli::run_build(
			static function ( int $by ) use ( &$ticked ) {
				$ticked += $by;
			}
		);
		$this->assertSame( 0, $result['exit'] );
		$this->assertSame( sprintf( '%d entries.', Store::get()['total'] ), $result['message'] );
		$this->assertGreaterThan( 0, $ticked );
	}

	public function test_run_build_failure() {
		perfllms_lab_seed();
		perfllms_lab_fail_build( true );
		global $wpdb;
		$quiet  = $wpdb->suppress_errors( true );
		$result = Cli::run_build( static function () {} );
		$wpdb->suppress_errors( $quiet );
		$this->assertSame( 1, $result['exit'] );
		$this->assertStringStartsWith( 'The build failed: ', $result['message'] );
		$this->assertStringContainsString( 'perfllms_lab_missing_table', $result['message'] );
	}

	public function test_run_build_while_one_is_running() {
		perfllms_lab_seed();
		$this->assertTrue( \Performant\LlmsTxt\Jobs::start_build() );
		$before = \Performant\LlmsTxt\Jobs::build_status();
		$result = Cli::run_build( static function () {} );
		$this->assertSame(
			array(
				'exit'    => 1,
				'message' => 'A build is already running.',
			),
			$result
		);
		$this->assertSame( $before, \Performant\LlmsTxt\Jobs::build_status() );
	}

	public function test_cleanup_network() {
		if ( ! is_multisite() ) {
			$this->markTestSkipped( 'Multisite only.' );
		}
		$ids   = self::factory()->blog->create_many( 2 );
		$ids[] = get_current_blog_id();
		foreach ( $ids as $id ) {
			switch_to_blog( $id );
			update_option( 'perfllms_state', 'x' );
			update_option( 'perfllms_llms_on', '1' );
			restore_current_blog();
		}
		switch_to_blog( $ids[0] );
		update_option( 'perfllms_settings', wp_json_encode( array( 'keep_data' => true ) ) );
		restore_current_blog();

		$this->assertSame( count( get_sites() ), Lifecycle::cleanup_network() );
		foreach ( $ids as $i => $id ) {
			switch_to_blog( $id );
			$this->assertFalse( get_option( 'perfllms_state', false ) );
			$kept = false !== get_option( 'perfllms_llms_on', false ); // Only the first site ticked "Keep data".
			$this->assertSame( 0 === $i, $kept );
			restore_current_blog();
		}
		$this->assertNotFalse( get_site_option( Lifecycle::CLEANED_OPTION, false ) );

		update_option( 'perfllms_state', 'y' );
		Lifecycle::uninstall();
		$this->assertSame( 'y', get_option( 'perfllms_state' ) );
		$this->assertFalse( get_site_option( Lifecycle::CLEANED_OPTION, false ) );
	}
}
