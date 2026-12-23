<?php
/**
 * Proves the llms lab (SPEC §12) against the real build: its F1 posts and its build-failure switch.
 *
 * @package Performant\LlmsTxt
 */

namespace Performant\LlmsTxt\Tests;

// The lab is a dev-only fixture (tests/ never ships); the suite loads it directly.
require_once dirname( __DIR__, 2 ) . '/tests/e2e/fixtures/llms-lab.php';

use Performant\LlmsTxt\Core\Events;
use Performant\LlmsTxt\Core\JobRunner;
use Performant\LlmsTxt\Core\Settings;
use Performant\LlmsTxt\Jobs;
use Performant\LlmsTxt\Listed;
use Performant\LlmsTxt\LlmsTxt\Store;
use Performant\LlmsTxt\Status;
use WP_UnitTestCase;

/**
 * Covers the lab's seed, its reset and the build-failure switch.
 */
class LabTest extends WP_UnitTestCase {

	public function set_up() {
		parent::set_up();
		JobRunner::use_backend( 'wp-cron' );
		Jobs::register();
		delete_option( 'perfllms_settings' );
		delete_option( 'perfllms_file' );
		delete_option( 'perfllms_state' );
		delete_option( 'perfllms_events' );
		delete_option( 'perfllms_job_build' );
		delete_option( 'page_for_posts' );
		$this->set_permalink_structure( '/%postname%/' );
	}

	public function tear_down() {
		JobRunner::stop_all();
		JobRunner::use_backend( '' );
		delete_option( 'perfllms_job_build' );
		if ( post_type_exists( 'book' ) ) {
			unregister_post_type( 'book' );
		}
		parent::tear_down();
	}

	/**
	 * The IDs of every lab post.
	 *
	 * @return int[]
	 */
	private function lab_post_ids(): array {
		return array_map(
			'intval',
			get_posts(
				array(
					'post_type'   => 'any',
					'post_status' => 'any',
					'meta_key'    => '_perfllms_lab', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
					'numberposts' => -1,
					'fields'      => 'ids',
				)
			)
		);
	}

	private function run_all(): void {
		$runs = 0;
		while ( Jobs::build_status()['running'] && $runs < 20 ) {
			JobRunner::run( 'build' );
			++$runs;
		}
	}

	public function test_seed_gives_each_f1_reason() {
		$ids      = perfllms_lab_seed();
		$expected = array(
			'lab-post-1'     => 'listed',
			'lab-post-2'     => 'listed',
			'lab-post-3'     => 'listed',
			'lab-page-1'     => 'listed',
			'lab-page-2'     => 'listed',
			'lab-draft'      => 'status',
			'lab-private'    => 'status',
			'lab-scheduled'  => 'status',
			'lab-password'   => 'password',
			'lab-left-out'   => 'left_out',
			'lab-posts-page' => 'posts_page',
			'lab-filtered'   => 'filter',
			'lab-members'    => 'listed',
		);
		foreach ( $expected as $slug => $reason ) {
			$this->assertSame( $reason, Listed::reason( get_post( $ids[ $slug ] ) ), $slug );
		}
	}

	public function test_books_wait_until_their_type_is_chosen() {
		$ids = perfllms_lab_seed();
		$this->assertSame( 'type', Listed::reason( get_post( $ids['lab-book-1'] ) ) );
		$this->assertSame( 'type', Listed::reason( get_post( $ids['lab-book-2'] ) ) );

		Settings::update( array( 'types' => array( 'book', 'page', 'post' ) ) );
		$this->assertSame( 'listed', Listed::reason( get_post( $ids['lab-book-1'] ) ) );
		$this->assertSame( 'listed', Listed::reason( get_post( $ids['lab-book-2'] ) ) );
	}

	public function test_seeding_twice_makes_no_second_post() {
		$first = perfllms_lab_seed();
		$count = count( $this->lab_post_ids() );
		$this->assertSame( $first, perfllms_lab_seed() );
		$this->assertCount( $count, $this->lab_post_ids() );
	}

	public function test_reset_removes_the_lab_posts_and_the_switch() {
		perfllms_lab_seed();
		perfllms_lab_fail_build( true );
		perfllms_lab_reset();

		$this->assertSame( array(), $this->lab_post_ids() );
		$this->assertFalse( get_option( 'perfllms_lab_fail_build' ) );
		// Core sets page_for_posts to 0 when the page it points to is deleted.
		$this->assertSame( 0, (int) get_option( 'page_for_posts' ) );
		$this->assertSame( array(), array_map( 'intval', (array) Settings::value( 'left_out' ) ) );
	}

	public function test_members_page_is_seeded_and_reset_removes_it() {
		$ids = perfllms_lab_seed();
		$this->assertSame( 'Lab members text.', get_post( $ids['lab-members'] )->post_content );
		perfllms_lab_reset();
		$this->assertNull( get_page_by_path( 'lab-members' ) );
	}

	public function test_a_failed_build_keeps_the_earlier_file_and_says_so() {
		$ids = perfllms_lab_seed();
		Store::replace( array( 'body' => "# Old\n" ) );
		perfllms_lab_fail_build( true );

		global $wpdb;
		$suppressed = $wpdb->suppress_errors( true );
		Jobs::start_build();
		JobRunner::run( 'build' );
		$wpdb->suppress_errors( $suppressed );

		$this->assertFalse( Jobs::build_status()['running'] );
		$this->assertSame( "# Old\n", Store::get()['body'] );
		$error = Store::error();
		$this->assertStringContainsString( 'perfllms_lab_missing_table', $error );

		$failures = array_filter(
			Events::recent(),
			static fn( $e ) => 'build' === $e['type'] && 'failure' === $e['result']
		);
		$this->assertCount( 1, $failures );

		$header = Status::header();
		$this->assertSame( 'amber', $header['colour'] );
		$this->assertSame(
			sprintf( 'The last rebuild failed: %s. The earlier file is still in place.', $error ),
			$header['text']
		);

		perfllms_lab_fail_build( false );
		$this->assertTrue( Jobs::start_build() );
		$this->run_all();
		$this->assertSame( '', Store::error() );
		$this->assertStringContainsString( get_permalink( $ids['lab-post-1'] ), Store::get()['body'] );
		$this->assertStringNotContainsString( get_permalink( $ids['lab-left-out'] ), Store::get()['body'] );
	}

	public function test_reads_are_seeded_and_reset_removes_them() {
		global $wpdb;
		remove_filter( 'query', array( $this, '_create_temporary_tables' ) );
		remove_filter( 'query', array( $this, '_drop_temporary_tables' ) );
		$table = $wpdb->prefix . 'perfllms_reads';
		$wpdb->query( "DROP TABLE IF EXISTS `{$table}`" ); // phpcs:ignore WordPress.DB
		\Performant\LlmsTxt\Lifecycle::ensure_table();
		$id = perfllms_lab_seed_reads();
		$this->assertSame( 4, (int) $wpdb->get_var( "SELECT COUNT(*) FROM `{$table}` WHERE object_id = {$id}" ) ); // phpcs:ignore WordPress.DB
		perfllms_lab_reset();
		$this->assertSame( 0, (int) $wpdb->get_var( "SELECT COUNT(*) FROM `{$table}`" ) ); // phpcs:ignore WordPress.DB
		$wpdb->query( "DROP TABLE IF EXISTS `{$table}`" ); // phpcs:ignore WordPress.DB
		$wpdb->query( 'COMMIT' ); // phpcs:ignore WordPress.DB
	}

	public function test_the_copy_mode_answers_only_md_paths_of_this_site() {
		perfllms_lab_live_md( 'live' );
		$copy = wp_remote_get( home_url( '/lab-post-1.md' ) );
		$this->assertSame( 'md', wp_remote_retrieve_header( $copy, 'x-performant-llms' ) );
		$this->assertNotEmpty( wp_remote_retrieve_body( $copy ) );
		$llms = wp_remote_get( home_url( '/llms.txt' ) );
		$this->assertSame( 'perfllms_lab_blocked', $llms->get_error_code() );
		$outside = wp_remote_get( 'https://elsewhere.example/lab-post-1.md' );
		$this->assertSame( 'perfllms_lab_blocked', $outside->get_error_code() );
		perfllms_lab_reset();
		$this->assertFalse( get_option( 'perfllms_lab_live_md' ) );
	}

	public function test_a_mode_blocks_outside_requests_and_reset_clears_the_options() {
		perfllms_lab_live( '404' );
		perfllms_lab_file( 'llms.txt', true );
		$answer = wp_remote_get( 'https://example.org/' );
		$this->assertSame( 'perfllms_lab_blocked', $answer->get_error_code() );
		$folder = perfllms_lab_folder_path();
		$this->assertDirectoryExists( $folder );
		perfllms_lab_reset();
		$this->assertFalse( get_option( 'perfllms_lab_live' ) );
		$this->assertFalse( get_option( 'perfllms_lab_folder' ) );
		$this->assertDirectoryDoesNotExist( $folder );
	}

	public function test_the_robots_answer_is_only_for_the_sites_robots_txt_and_reset_removes_it() {
		perfllms_lab_live_robots( 'no-block' );
		$own = perfllms_lab_http( false, array(), home_url( '/robots.txt' ) );
		$this->assertSame( 200, $own['response']['code'] );
		$this->assertStringNotContainsString( 'BEGIN', $own['body'] );
		$this->assertWPError( perfllms_lab_http( false, array(), home_url( '/other.txt' ) ) );
		$this->assertWPError( perfllms_lab_http( false, array(), 'https://other.example.net/robots.txt' ) );
		perfllms_lab_reset();
		$this->assertFalse( get_option( 'perfllms_lab_live_robots' ) );
	}
}
