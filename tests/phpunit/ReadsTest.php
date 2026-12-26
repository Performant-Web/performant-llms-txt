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

	public function test_a_full_read_is_recorded() {
		Reads::record( 'full', 0, 200, self::GPT );
		$rows = $this->rows();
		$this->assertCount( 1, $rows );
		$this->assertSame( 'full', $rows[0]['kind'] );
	}

	public function test_a_browser_asking_for_full_writes_no_row() {
		Reads::record( 'full', 0, 200, 'Mozilla/5.0 Chrome/120.0 Safari/537.36' );
		$this->assertCount( 0, $this->rows() );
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
		// One batched INSERT of 1,499 rows, so the seed never depends on the size of information_schema.
		$wpdb->query( "ALTER TABLE `{$this->table}` AUTO_INCREMENT = 1" ); // phpcs:ignore WordPress.DB
		$values = implode( ',', array_fill( 0, 1499, "(NOW(), 'gptbot', 'llms', 0, 200)" ) );
		$wpdb->query( "INSERT INTO `{$this->table}` (read_at, bot, kind, object_id, status) VALUES {$values}" ); // phpcs:ignore WordPress.DB
		$this->assertSame( 1499, (int) $wpdb->get_var( "SELECT COUNT(*) FROM `{$this->table}`" ), 'The seed must hold 1,499 rows.' ); // phpcs:ignore WordPress.DB
		Reads::record( 'llms', 0, 200, self::GPT );
		// The 1,500th row is the 500th multiple, so the trim runs and keeps the newest 1,000 (ids 501 to 1500).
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
		// A failed write must not print the DB error to the visitor's response; any output fails this test.
		$this->expectOutputString( '' );
		Reads::record( 'llms', 0, 200, self::GPT );
		Reads::trim_old();
	}

	private function add_read( string $bot, string $kind, int $post_id, ?string $when = null ): void {
		global $wpdb;
		$wpdb->insert( // phpcs:ignore WordPress.DB
			$this->table,
			array(
				'read_at'   => $when ?? gmdate( 'Y-m-d H:i:s' ),
				'bot'       => $bot,
				'kind'      => $kind,
				'object_id' => $post_id,
				'status'    => 200,
			)
		);
	}

	public function test_by_bot_counts_and_orders() {
		$id = self::factory()->post->create( array( 'post_title' => 'Hello world' ) );
		for ( $i = 0; $i < 3; $i++ ) {
			$this->add_read( 'claudebot', 'md', $id );
		}
		$this->add_read( 'perplexitybot', 'md', $id );
		$rows = Reads::by_bot( 30 );
		$this->assertCount( 15, $rows );
		$this->assertSame( 'claudebot', $rows[0]['bot'] );
		$this->assertSame( 3, $rows[0]['copy_reads'] );
		$this->assertSame( 'perplexitybot', $rows[1]['bot'] );
		$this->assertSame( 1, $rows[1]['copy_reads'] );
		$rest = array_slice( $rows, 2 );
		$this->assertSame( array_fill( 0, 13, 0 ), array_column( $rest, 'copy_reads' ) );
		$this->assertSame( 'gptbot', $rest[0]['bot'] );
		$this->assertNull( $rest[0]['last_read'] );

		$top = Reads::top_copies( 30 );
		$this->assertCount( 1, $top );
		$this->assertSame( 'Hello world', $top[0]['title'] );
		$this->assertSame( 4, $top[0]['reads'] );
		$this->assertSame( 2, $top[0]['bots'] );
	}

	public function test_by_bot_counts_full_reads_as_the_last_column() {
		$this->add_read( 'gptbot', 'full', 0 );
		$this->add_read( 'gptbot', 'full', 0 );
		$this->add_read( 'claudebot', 'md', 0 );
		$rows = Reads::by_bot( 30 );
		$this->assertCount( 15, $rows );
		$this->assertSame( 'gptbot', $rows[0]['bot'] );
		$this->assertSame( 2, $rows[0]['full_reads'] );
		$this->assertSame( 0, $rows[0]['llms_reads'] );
		$this->assertSame( 'claudebot', $rows[1]['bot'] );
		$this->assertSame( 1, $rows[1]['copy_reads'] );
		$this->assertSame( 0, $rows[1]['full_reads'] );
		$this->assertSame( array_fill( 0, 13, 0 ), array_column( array_slice( $rows, 2 ), 'full_reads' ) );
	}

	public function test_the_period_and_unknown_bots() {
		$this->add_read( 'gptbot', 'llms', 0, gmdate( 'Y-m-d H:i:s', time() - 10 * DAY_IN_SECONDS ) );
		$this->add_read( 'gone-bot', 'llms', 0 );
		$this->assertSame( 1, Reads::by_bot( 30 )[0]['llms_reads'] );
		$this->assertSame( 0, Reads::by_bot( 7 )[0]['llms_reads'] );
		$this->assertCount( 15, Reads::by_bot( 7 ) );
		$this->assertSame( 1, Reads::by_bot( 99 )[0]['llms_reads'] );
	}

	public function test_top_copies_limit_and_order() {
		for ( $n = 1; $n <= 25; $n++ ) {
			$id = self::factory()->post->create();
			for ( $i = 0; $i < $n; $i++ ) {
				$this->add_read( 'gptbot', 'md', $id, gmdate( 'Y-m-d H:i:s', time() - $n * 60 ) );
			}
		}
		$rows = Reads::top_copies( 30 );
		$this->assertCount( 20, $rows );
		$this->assertSame( array_reverse( range( 6, 25 ) ), array_column( $rows, 'reads' ) );
	}

	public function test_top_copies_tie_breaks_by_latest_read_and_names_a_deleted_page() {
		$a = self::factory()->post->create();
		$b = self::factory()->post->create();
		$this->add_read( 'gptbot', 'md', $a, gmdate( 'Y-m-d H:i:s', time() - 100 ) );
		$this->add_read( 'gptbot', 'md', $b );
		wp_delete_post( $a, true );
		$rows = Reads::top_copies( 7 );
		$this->assertSame( $b, $rows[0]['post_id'] );
		$this->assertSame( '(deleted page ' . $a . ')', $rows[1]['title'] );
		$this->assertSame( '', $rows[1]['url'] );
	}

	public function test_a_missing_table_gives_no_rows() {
		global $wpdb;
		$wpdb->query( "DROP TABLE `{$this->table}`" ); // phpcs:ignore WordPress.DB
		$this->assertSame( array(), Reads::top_copies( 30 ) );
		$this->assertSame( 0, Reads::by_bot( 30 )[0]['llms_reads'] );
		Lifecycle::ensure_table();
	}
}
