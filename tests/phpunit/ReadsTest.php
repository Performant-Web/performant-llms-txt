<?php
/**
 * Tests for Reads (SPEC F7).
 *
 * @package Performant\LlmsTxt
 */

namespace Performant\LlmsTxt\Tests;

use Performant\LlmsTxt\Lifecycle;
use Performant\LlmsTxt\Reads;
use WP_UnitTestCase;

/**
 * Covers Reads::record() and trim_old().
 */
class ReadsTest extends WP_UnitTestCase {

	private const GPT = 'Mozilla/5.0 AppleWebKit/537.36 (KHTML, like Gecko); compatible; GPTBot/1.4; +https://openai.com/gptbot';

	/**
	 * The reads table's name.
	 *
	 * @var string
	 */
	private string $table;

	public function set_up() {
		global $wpdb;
		parent::set_up();
		remove_filter( 'query', array( $this, '_create_temporary_tables' ) );
		remove_filter( 'query', array( $this, '_drop_temporary_tables' ) );
		$this->table = $wpdb->prefix . 'perfllms_reads';
		$wpdb->query( "DROP TABLE IF EXISTS `{$this->table}`" ); // phpcs:ignore WordPress.DB
		Lifecycle::ensure_table();
	}

	public function tear_down() {
		global $wpdb;
		$wpdb->query( "DROP TABLE IF EXISTS `{$this->table}`" ); // phpcs:ignore WordPress.DB
		$wpdb->query( 'COMMIT' ); // phpcs:ignore WordPress.DB -- DDL committed earlier.
		remove_all_filters( 'perfllms_max_reads' );
		parent::tear_down();
	}

	private function rows(): array {
		global $wpdb;
		return $wpdb->get_results( "SELECT * FROM `{$this->table}` ORDER BY id", ARRAY_A ); // phpcs:ignore WordPress.DB
	}

	public function test_a_listed_bot_read_is_recorded() {
		Reads::record( 'llms', 0, 200, self::GPT );
		$rows = $this->rows();
		$this->assertCount( 1, $rows );
		$this->assertSame( 'gptbot', $rows[0]['bot'] );
		$this->assertSame( 'llms', $rows[0]['kind'] );
		$this->assertSame( '0', $rows[0]['object_id'] );
		$this->assertSame( '200', $rows[0]['status'] );
	}

	public function test_other_agents_and_statuses_write_nothing() {
		global $wpdb;
		$before = $wpdb->num_queries;
		Reads::record( 'llms', 0, 200, 'Mozilla/5.0 Chrome/120.0 Safari/537.36' );
		Reads::record( 'llms', 0, 200, '' );
		Reads::record( 'llms', 0, 200, 'Google-Extended' );
		$this->assertSame( 0, $wpdb->num_queries - $before );
		Reads::record( 'llms', 0, 404, self::GPT );
		$this->assertCount( 0, $this->rows() );
	}

	public function test_the_cap_is_enforced_on_every_500th_row() {
		global $wpdb;
		add_filter(
			'perfllms_max_reads',
			function () {
				return 1000;
			}
		);
		$wpdb->query( "ALTER TABLE `{$this->table}` AUTO_INCREMENT = 1" ); // phpcs:ignore WordPress.DB
		$wpdb->query( "INSERT INTO `{$this->table}` (read_at, bot, kind, object_id, status) SELECT NOW(), 'gptbot', 'llms', 0, 200 FROM (SELECT 1 FROM information_schema.columns LIMIT 1500) t" ); // phpcs:ignore WordPress.DB
		$max = (int) $wpdb->get_var( "SELECT MAX(id) FROM `{$this->table}`" ); // phpcs:ignore WordPress.DB
		if ( $max < 1499 ) {
			$this->markTestSkipped( 'Could not seed 1,499 rows.' );
		}
		$wpdb->query( "DELETE FROM `{$this->table}` WHERE id > 1499" ); // phpcs:ignore WordPress.DB
		$wpdb->query( "ALTER TABLE `{$this->table}` AUTO_INCREMENT = 1500" ); // phpcs:ignore WordPress.DB
		Reads::record( 'llms', 0, 200, self::GPT );
		$ids = array_map( 'intval', wp_list_pluck( $this->rows(), 'id' ) );
		$this->assertCount( 1000, $ids );
		$this->assertSame( 501, $ids[0] );
		$this->assertSame( 1500, $ids[999] );
	}

	public function test_old_rows_are_trimmed_and_the_table_has_six_columns() {
		global $wpdb;
		foreach ( array( 31, 29 ) as $days ) {
			$wpdb->insert( // phpcs:ignore WordPress.DB
				$this->table,
				array(
					'read_at'   => gmdate( 'Y-m-d H:i:s', time() - $days * DAY_IN_SECONDS ),
					'bot'       => 'gptbot',
					'kind'      => 'md',
					'object_id' => 1,
					'status'    => 200,
				)
			);
		}
		Reads::trim_old();
		$this->assertCount( 1, $this->rows() );
		$this->assertCount( 6, $wpdb->get_results( "DESCRIBE `{$this->table}`" ) ); // phpcs:ignore WordPress.DB
	}

	public function test_a_missing_table_is_silent() {
		global $wpdb;
		$wpdb->query( "DROP TABLE `{$this->table}`" ); // phpcs:ignore WordPress.DB
		Reads::record( 'llms', 0, 200, self::GPT );
		Reads::trim_old();
		$this->assertTrue( true, 'No error raised.' );
	}
}
