<?php
/**
 * Lifecycle::uninstall() (SPEC §14).
 *
 * @package Performant\LlmsTxt
 */

namespace Performant\LlmsTxt\Tests;

use Performant\LlmsTxt\Lifecycle;
use WP_UnitTestCase;

/**
 * Covers the registry, "Keep data" and the network walk.
 */
class LifecycleUninstallTest extends WP_UnitTestCase {

	public function set_up() {
		parent::set_up();
		remove_filter( 'query', array( $this, '_create_temporary_tables' ) );
		remove_filter( 'query', array( $this, '_drop_temporary_tables' ) );
	}

	private function table(): string {
		global $wpdb;
		return $wpdb->prefix . 'perfllms_reads';
	}

	private function table_exists(): bool {
		global $wpdb;
		return $this->table() === $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $this->table() ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.NotPrepared
	}

	private function populate(): void {
		global $wpdb;
		foreach ( array_merge( Lifecycle::ALWAYS_OPTIONS, Lifecycle::DATA_OPTIONS, array( 'perfllms_job_a', 'perfllms_job_b' ) ) as $name ) {
			update_option( $name, 'x' );
		}
		$wpdb->query( 'CREATE TABLE IF NOT EXISTS `' . $this->table() . '` (id INT)' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.NotPrepared
		wp_schedule_single_event( time() + 3600, 'perfllms_job', array( 'a' ) );
		wp_schedule_single_event( time() + 3600, 'perfllms_refresh' );
	}

	private function gone( array $names ): bool {
		foreach ( $names as $name ) {
			if ( false !== get_option( $name, false ) ) {
				return false;
			}
		}
		return true;
	}

	private function always_gone(): bool {
		return $this->gone( array_merge( Lifecycle::ALWAYS_OPTIONS, array( 'perfllms_job_a', 'perfllms_job_b' ) ) )
			&& ! wp_next_scheduled( 'perfllms_job', array( 'a' ) )
			&& ! wp_next_scheduled( 'perfllms_refresh' );
	}

	public function test_removes_everything() {
		$this->populate();
		Lifecycle::uninstall();
		$this->assertTrue( $this->always_gone() );
		$this->assertTrue( $this->gone( Lifecycle::DATA_OPTIONS ) );
		$this->assertFalse( get_option( 'perfllms_full_file', false ) );
		$this->assertFalse( get_option( 'perfllms_full_on', false ) );
		$this->assertFalse( $this->table_exists() );
	}

	public function test_keep_data_keeps_the_user_data() {
		$this->populate();
		update_option( 'perfllms_settings', wp_json_encode( array( 'keep_data' => true ) ) );
		Lifecycle::uninstall();
		$this->assertTrue( $this->always_gone() );
		foreach ( Lifecycle::DATA_OPTIONS as $name ) {
			$this->assertNotFalse( get_option( $name, false ), $name );
		}
		$this->assertNotFalse( get_option( 'perfllms_full_file', false ) );
		$this->assertNotFalse( get_option( 'perfllms_full_on', false ) );
		$this->assertTrue( $this->table_exists() );
		$this->table_cleanup();
	}

	public function test_the_registry_lists_the_full_text_options() {
		$this->assertContains( 'perfllms_full_file', Lifecycle::DATA_OPTIONS );
		$this->assertContains( 'perfllms_full_on', Lifecycle::DATA_OPTIONS );
	}

	public function test_nothing_stored_is_no_error() {
		Lifecycle::uninstall();
		$this->assertFalse( $this->table_exists() );
	}

	public function test_network_walk() {
		if ( ! is_multisite() ) {
			$this->markTestSkipped( 'Multisite only.' );
		}
		$ids   = self::factory()->blog->create_many( 2 );
		$ids[] = get_current_blog_id();
		foreach ( $ids as $id ) {
			switch_to_blog( $id );
			$this->populate();
			restore_current_blog();
		}
		switch_to_blog( $ids[0] );
		update_option( 'perfllms_settings', wp_json_encode( array( 'keep_data' => true ) ) );
		restore_current_blog();
		update_site_option( Lifecycle::CLEANED_OPTION, 1 );

		// Already cleaned: the walk is skipped, the flag goes.
		Lifecycle::uninstall();
		$this->assertFalse( get_site_option( Lifecycle::CLEANED_OPTION, false ) );
		$this->assertNotFalse( get_option( 'perfllms_state', false ) );

		Lifecycle::uninstall();
		foreach ( $ids as $i => $id ) {
			switch_to_blog( $id );
			$this->assertFalse( get_option( 'perfllms_state', false ) );
			$this->assertSame( false !== get_option( 'perfllms_file', false ), 0 === $i );
			restore_current_blog();
		}
	}

	private function table_cleanup(): void {
		global $wpdb;
		$wpdb->query( 'DROP TABLE IF EXISTS `' . $this->table() . '`' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.NotPrepared
	}

	public function tear_down() {
		$this->table_cleanup();
		parent::tear_down();
	}
}
