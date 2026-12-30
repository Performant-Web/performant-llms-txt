<?php
/**
 * Tests for term archives and the posts page in llms.txt (SPEC F13).
 *
 * @package Performant\LlmsTxt
 */

namespace Performant\LlmsTxt\Tests;

use Performant\LlmsTxt\Archives;
use Performant\LlmsTxt\Core\Settings;
use Performant\LlmsTxt\LlmsTxt\Builder;
use Performant\LlmsTxt\Listed;
use WP_UnitTestCase;

/**
 * Covers Archives and its section in Builder.
 */
class ArchivesTest extends WP_UnitTestCase {

	public function set_up() {
		parent::set_up();
		delete_option( Settings::OPTION );
		remove_all_filters( 'perfllms_max_links' );
	}

	private function term_with_posts( string $name, int $posts, array $args = array(), string $taxonomy = 'category' ): int {
		$term = self::factory()->term->create(
			$args + array(
				'name'     => $name,
				'taxonomy' => $taxonomy,
			)
		);
		for ( $i = 0; $i < $posts; $i++ ) {
			$id = self::factory()->post->create( array( 'post_status' => 'publish' ) );
			wp_set_object_terms( $id, array( $term ), $taxonomy );
		}
		return $term;
	}

	private function on( array $more = array() ): void {
		$base = array(
			'on'         => true,
			'taxonomies' => array( 'category' ),
		);
		Settings::update( array( 'archives' => array_merge( Archives::defaults(), $base, $more ) ) );
	}

	private function file(): string {
		return Builder::build()['body'];
	}

	public function test_terms_by_count_then_name_and_the_file_ends_with_archives() {
		$this->term_with_posts( 'Misc', 1 );
		$this->term_with_posts( 'News', 4 );
		self::factory()->term->create(
			array(
				'name'     => 'Empty',
				'taxonomy' => 'category',
			)
		);
		$this->on();
		$body = $this->file();
		$this->assertLessThan( strpos( $body, '[Misc]' ), strpos( $body, '[News]' ) );
		$this->assertStringNotContainsString( '[Empty]', $body );
		$this->assertMatchesRegularExpression( '/## Archives\n\n[^#]*\z/', $body );
	}

	public function test_equal_counts_are_ordered_by_name() {
		$this->term_with_posts( 'Zed', 2 );
		$this->term_with_posts( 'Alpha', 2 );
		$this->on();
		$body = $this->file();
		$this->assertLessThan( strpos( $body, '[Zed]' ), strpos( $body, '[Alpha]' ) );
	}

	public function test_description_is_the_note_without_tags() {
		$this->term_with_posts( 'News', 1, array( 'description' => '<b>All</b> the news' ) );
		$this->on();
		$this->assertStringContainsString( '): All the news', $this->file() );
	}

	public function test_per_taxonomy_is_an_upper_bound() {
		foreach ( array( 'A', 'B', 'C', 'D', 'E' ) as $name ) {
			$this->term_with_posts( 'T' . $name, 1 );
		}
		$this->on( array( 'per_taxonomy' => 2 ) );
		$archives = substr( $this->file(), (int) strpos( $this->file(), '## Archives' ) );
		$this->assertSame( 2, substr_count( $archives, "\n- [" ) );
	}

	public function test_posts_page_comes_first_and_keeps_its_reason() {
		$page = self::factory()->post->create(
			array(
				'post_type'   => 'page',
				'post_title'  => 'Blog',
				'post_status' => 'publish',
			)
		);
		update_option( 'show_on_front', 'page' );
		update_option( 'page_for_posts', $page );
		$this->term_with_posts( 'News', 1 );
		$this->on( array( 'posts_page' => true ) );
		$body = $this->file();
		$this->assertMatchesRegularExpression( '/## Archives\n\n- \[Blog\]\([^)]*\)\n- \[News\]/', $body );
		$this->assertSame( 'posts_page', Listed::reason( get_post( $page ) ) );
	}

	public function test_filters_drop_terms_and_change_entries() {
		$this->term_with_posts( 'News', 1 );
		$this->term_with_posts( 'Hidden', 1 );
		$this->on();
		add_filter( 'perfllms_is_listed_term', static fn( $listed, $term ) => 'Hidden' !== $term->name && $listed, 10, 2 );
		$body = $this->file();
		$this->assertStringNotContainsString( '[Hidden]', $body );
		add_filter( 'perfllms_archive_entry', static fn( $entry ) => 'News' === $entry['title'] ? null : $entry );
		$this->assertStringNotContainsString( 'Archives', $this->file() );
	}

	public function test_a_full_cap_writes_no_section_and_a_partial_one_fills_it() {
		$this->term_with_posts( 'News', 2 );
		$this->term_with_posts( 'Misc', 1 );
		$this->on();
		add_filter( 'perfllms_max_links', static fn() => 4 );
		$record = Builder::build();
		$this->assertStringContainsString( '## Archives', $record['body'] );
		$this->assertStringContainsString( '[News]', $record['body'] );
		$this->assertStringNotContainsString( '[Misc]', $record['body'] );
		$this->assertTrue( $record['capped'] );
		remove_all_filters( 'perfllms_max_links' );
		add_filter( 'perfllms_max_links', static fn() => 3 );
		$this->assertStringNotContainsString( '## Archives', $this->file() );
	}

	public function test_off_changes_nothing() {
		$this->term_with_posts( 'News', 2 );
		$before = $this->file();
		$this->on( array( 'on' => false ) );
		$this->assertSame( $before, $this->file() );
	}

	public function test_titles_are_escaped() {
		$this->term_with_posts( 'A [b] & c', 1 );
		$this->on();
		$this->assertStringContainsString( '- [A \[b\] & c](', $this->file() );
	}

	public function test_a_removed_taxonomy_is_skipped() {
		register_taxonomy( 'genre', 'post', array( 'public' => true ) );
		$this->term_with_posts( 'Jazz', 1, array(), 'genre' );
		$this->on( array( 'taxonomies' => array( 'genre' ) ) );
		unregister_taxonomy( 'genre' );
		$this->assertStringNotContainsString( 'Archives', $this->file() );
		$this->assertSame( array( 'genre' ), Archives::get()['taxonomies'] );
	}

	public function test_sanitize_refuses_bad_numbers() {
		$this->assertWPError( Archives::sanitize( array( 'per_taxonomy' => 0 ) ) );
		$this->assertWPError( Archives::sanitize( array( 'per_taxonomy' => 201 ) ) );
		$this->assertIsArray( Archives::sanitize( array( 'per_taxonomy' => 200 ) ) );
	}

	public function test_inactive_plugins_leave_the_file_as_it_was() {
		$hidden = $this->term_with_posts( 'Hidden', 3 );
		$this->term_with_posts( 'News', 4 );
		update_option( 'wpseo_taxonomy_meta', array( 'category' => array( $hidden => array( 'wpseo_noindex' => 'noindex' ) ) ) );
		$this->on();
		$this->assertStringContainsString( '[Hidden]', $this->file() );
	}

	/**
	 * Runs apart, so the constants stay local.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_noindex_terms_are_left_out_and_the_filter_cannot_bring_them_back() {
		define( 'WPSEO_VERSION', '1' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals
		$hidden = $this->term_with_posts( 'Hidden', 3 );
		$this->term_with_posts( 'News', 4 );
		update_option( 'wpseo_taxonomy_meta', array( 'category' => array( $hidden => array( 'wpseo_noindex' => 'noindex' ) ) ) );
		$this->on();
		$body = $this->file();
		$this->assertStringContainsString( '[News]', $body );
		$this->assertStringNotContainsString( '[Hidden]', $body );
		add_filter( 'perfllms_is_listed_term', '__return_true' );
		$this->assertStringNotContainsString( '[Hidden]', $this->file() );
	}

	/**
	 * Runs apart, so the constants stay local.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_term_noindex_adds_no_query_per_term() {
		define( 'WPSEO_VERSION', '1' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals
		for ( $i = 0; $i < 50; $i++ ) {
			$this->term_with_posts( 'T' . $i, 1 );
		}
		$this->on( array( 'per_taxonomy' => 50 ) );
		$with = $this->count_build_queries();
		$meta = array();
		foreach ( get_terms(
			array(
				'taxonomy'   => 'category',
				'fields'     => 'ids',
				'hide_empty' => false,
			)
		) as $id ) {
			$meta[ $id ] = array( 'wpseo_noindex' => 'index' );
		}
		update_option( 'wpseo_taxonomy_meta', array( 'category' => $meta ) );
		update_option( 'wpseo_titles', array( 'noindex-tax-category' => false ) );
		$this->assertLessThanOrEqual( $with + 2, $this->count_build_queries() );
	}

	private function count_build_queries(): int {
		$count = 0;
		$tally = static function ( $sql ) use ( &$count ) {
			++$count;
			return $sql;
		};
		add_filter( 'query', $tally );
		$this->file();
		remove_filter( 'query', $tally );
		return $count;
	}
}
