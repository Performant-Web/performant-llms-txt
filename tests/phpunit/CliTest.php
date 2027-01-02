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
		// A failed cleanup test must not leave the network flag set: ensure_table() would then do nothing in later tests.
		delete_site_option( Lifecycle::CLEANED_OPTION );
		parent::tear_down();
	}

	public function test_status_rows_on_a_fresh_site() {
		$rows = Cli::status_rows();
		$this->assertSame( array( 'llms', 'markdown', 'robots', 'full' ), array_column( $rows, 'feature' ) );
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

	public function test_check_exit_follows_the_full_row() {
		$rows = static fn( string $full_on, string $full_state ) => array(
			array(
				'on'    => 'yes',
				'state' => 'live',
			),
			array(
				'on'    => $full_on,
				'state' => $full_state,
			),
		);
		$this->assertSame( 1, Cli::check_exit( $rows( 'yes', 'not_found' ) ) );
		$this->assertSame( 0, Cli::check_exit( $rows( 'no', 'off' ) ) );
	}

	public function test_status_json_row_for_full_when_on() {
		update_option( 'perfllms_full_on', '1' );
		$row = Cli::status_rows()[3];
		$this->assertSame( 'full', $row['feature'] );
		$this->assertSame( 'yes', $row['on'] );
		$this->assertSame( 'unchecked', $row['state'] );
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

	/**
	 * Runs apart, so the constant stays local.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_explain_hidden_product() {
		define( 'WC_VERSION', '9' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals
		register_post_type( 'product', array( 'public' => true ) );
		register_taxonomy( 'product_visibility', 'product' );
		\Performant\LlmsTxt\Core\Settings::update( array( 'types' => array( 'product' ) ) );
		$id = self::factory()->post->create(
			array(
				'post_type'   => 'product',
				'post_status' => 'publish',
			)
		);
		wp_set_object_terms( $id, array( 'exclude-from-catalog', 'exclude-from-search' ), 'product_visibility' );
		$this->assertSame(
			array(
				'reason' => 'catalog',
				'exit'   => 1,
			),
			Cli::explain_result( (string) $id )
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
		$keys = array( 'bot', 'operator', 'group', 'llms_reads', 'copy_reads', 'last_read', 'full_reads' );
		foreach ( $rows as $row ) {
			$this->assertSame( $keys, array_keys( $row ) );
		}
		$claude = array_values( array_filter( $rows, static fn( $r ) => 'claudebot' === $r['bot'] ) )[0];
		$this->assertSame( 3, $claude['copy_reads'] );
		$this->assertNotSame( '', $claude['last_read'] );

		$stream = fopen( 'php://memory', 'w+' ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		fputcsv( $stream, $keys, ',', '"', '' );
		foreach ( $rows as $row ) {
			fputcsv( $stream, $row, ',', '"', '' );
		}
		rewind( $stream );
		$lines = array();
		$line  = fgetcsv( $stream, 0, ',', '"', '' );
		while ( false !== $line ) {
			$lines[] = $line;
			$line    = fgetcsv( $stream, 0, ',', '"', '' );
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
		global $wpdb;
		$ids   = self::factory()->blog->create_many( 2 );
		$ids[] = get_current_blog_id();
		$this->seed_network( $ids );

		$this->assertSame( count( get_sites() ), Lifecycle::cleanup_network() );
		$this->assert_network_cleaned( $ids );
		$this->assertNotFalse( get_site_option( Lifecycle::CLEANED_OPTION, false ) );

		// After a network cleanup, uninstall() makes no walk: an option re-added on a cleaned site survives it.
		switch_to_blog( $ids[1] );
		update_option( 'perfllms_state', 'y' );
		restore_current_blog();
		Lifecycle::uninstall();
		switch_to_blog( $ids[1] );
		$this->assertSame( 'y', get_option( 'perfllms_state' ) );
		restore_current_blog();
		$this->assertFalse( get_site_option( Lifecycle::CLEANED_OPTION, false ) );

		switch_to_blog( $ids[0] ); // The kept site keeps its reads table; drop it so the test leaves nothing behind.
		$wpdb->query( 'DROP TABLE IF EXISTS `' . $wpdb->prefix . Lifecycle::TABLE . '`' ); // phpcs:ignore WordPress.DB
		restore_current_blog();
	}

	/**
	 * Gives each site a table, a read row and the owner's data. Only the first site ticks "Keep data".
	 *
	 * @param int[] $ids The blog ids, the first one kept.
	 * @return void
	 */
	private function seed_network( array $ids ): void {
		global $wpdb;
		foreach ( $ids as $i => $id ) {
			switch_to_blog( $id );
			// A table left by an earlier run (DDL is not rolled back) would keep its old rows.
			$wpdb->query( 'DROP TABLE IF EXISTS `' . $wpdb->prefix . Lifecycle::TABLE . '`' ); // phpcs:ignore WordPress.DB
			Lifecycle::ensure_table();
			update_option( 'perfllms_state', 'x' );
			update_option( 'perfllms_llms_on', '1' );
			update_option( 'perfllms_file', 'stored file' );
			update_option( 'perfllms_events', 'log line' );
			update_option( 'perfllms_settings', wp_json_encode( array( 'keep_data' => 0 === $i ) ) );
			$this->insert_read();
			restore_current_blog();
		}
	}

	/**
	 * The cleaned sites lose their data and table; the first site keeps all of it.
	 *
	 * @param int[] $ids The blog ids, the first one kept.
	 * @return void
	 */
	private function assert_network_cleaned( array $ids ): void {
		foreach ( $ids as $i => $id ) {
			switch_to_blog( $id );
			$kept = 0 === $i;
			$this->assertFalse( get_option( 'perfllms_state', false ) );
			foreach ( array( 'perfllms_llms_on', 'perfllms_settings', 'perfllms_file', 'perfllms_events' ) as $name ) {
				$present = false !== get_option( $name, false );
				$this->assertSame( $kept, $present, $name );
			}
			$this->assertSame( $kept, $this->table_exists() );
			if ( $kept ) {
				$this->assertSame( 1, $this->read_rows() );
			}
			restore_current_blog();
		}
	}

	private function insert_read(): void {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->insert(
			$wpdb->prefix . Lifecycle::TABLE,
			array(
				'read_at'   => current_time( 'mysql', true ),
				'bot'       => 'gptbot',
				'kind'      => 'llms',
				'object_id' => 0,
				'status'    => 200,
			)
		);
	}

	private function read_rows(): int {
		global $wpdb;
		return (int) $wpdb->get_var( 'SELECT COUNT(*) FROM `' . $wpdb->prefix . Lifecycle::TABLE . '`' ); // phpcs:ignore WordPress.DB
	}

	private function table_exists(): bool {
		global $wpdb;
		$table = $wpdb->prefix . Lifecycle::TABLE;
		return $table === $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.NotPrepared
	}
}
