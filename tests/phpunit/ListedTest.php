<?php
/**
 * Tests for what is listed (SPEC F1).
 *
 * @package Performant\LlmsTxt
 */

namespace Performant\LlmsTxt\Tests;

use Performant\LlmsTxt\Core\Settings;
use Performant\LlmsTxt\Listed;
use WP_UnitTestCase;

/**
 * Covers Listed.
 */
class ListedTest extends WP_UnitTestCase {

	/**
	 * Count of HTTP requests attempted.
	 *
	 * @var int
	 */
	private $http = 0;

	/**
	 * AIOSEO table queries counted.
	 *
	 * @var int
	 */
	private $aioseo_queries = 0;

	public function set_up() {
		parent::set_up();
		delete_option( 'perfllms_settings' );
		delete_option( 'page_for_posts' );
		// Plain links (?p=ID): an earlier test's pretty permalinks must not decide what find() can resolve.
		$this->set_permalink_structure( '' );
		$this->http = 0;
		add_filter(
			'pre_http_request',
			function () {
				++$this->http;
				return new \WP_Error( 'blocked', 'no' );
			}
		);
	}

	private function make( array $args = array() ): int {
		return self::factory()->post->create( $args + array( 'post_status' => 'publish' ) );
	}

	public function test_reasons_for_the_default_site() {
		$ok  = array(
			$this->make(),
			$this->make(),
			$this->make(),
			$this->make( array( 'post_type' => 'page' ) ),
			$this->make( array( 'post_type' => 'page' ) ),
		);
		$bad = array(
			$this->make( array( 'post_status' => 'draft' ) ),
			$this->make(
				array(
					'post_type'   => 'page',
					'post_status' => 'private',
				)
			),
			$this->make(
				array(
					'post_status' => 'future',
					'post_date'   => gmdate( 'Y-m-d H:i:s', time() + DAY_IN_SECONDS ),
				)
			),
			$this->make(
				array(
					'post_type'     => 'page',
					'post_password' => 'secret',
				)
			),
		);
		foreach ( $ok as $id ) {
			$this->assertSame( 'listed', Listed::reason( get_post( $id ) ) );
		}
		$reasons = array_map(
			function ( $id ) {
				return Listed::reason( get_post( $id ) );
			},
			$bad
		);
		$this->assertSame( array( 'status', 'status', 'status', 'password' ), $reasons );
		$this->assertSame( 'Password protected', Listed::label( 'password' ) );
	}

	public function test_left_out_and_put_back() {
		$id   = $this->make();
		$post = get_post( $id );
		$res  = Listed::leave_out( get_permalink( $id ) );
		$this->assertSame(
			array(
				'left_out' => array( $id ),
				'changed'  => true,
			),
			$res
		);
		$this->assertSame( 'left_out', Listed::reason( $post ) );
		$this->assertFalse( Listed::leave_out( (string) $id )['changed'] );
		Listed::put_back( $id );
		$this->assertSame( 'listed', Listed::reason( $post ) );
	}

	public function test_put_back_of_unknown_id() {
		$err = Listed::put_back( 12345 );
		$this->assertWPError( $err );
		$this->assertSame( 'perfllms_not_left_out', $err->get_error_code() );
		$this->assertSame( 404, $err->get_error_data()['status'] );
	}

	public function test_posts_page() {
		$id = $this->make( array( 'post_type' => 'page' ) );
		update_option( 'page_for_posts', $id );
		$this->assertSame( 'posts_page', Listed::reason( get_post( $id ) ) );
		$this->assertNotContains( $id, wp_list_pluck( Listed::batch( 'page', 1 )['posts'], 'ID' ) );
	}

	public function test_custom_type_needs_choosing() {
		register_post_type( 'book', array( 'public' => true ) );
		$id = $this->make( array( 'post_type' => 'book' ) );
		$this->assertSame( 'type', Listed::reason( get_post( $id ) ) );
		$this->assertSame( array( array(), false ), array_values( Listed::batch( 'book', 1 ) ) );
		Settings::update( array( 'types' => array( 'page', 'post', 'book' ) ) );
		$this->assertSame( 'listed', Listed::reason( get_post( $id ) ) );
		$this->assertArrayHasKey( 'book', Listed::type_choices() );
		$this->assertArrayNotHasKey( 'attachment', Listed::type_choices() );
		unregister_post_type( 'book' );
	}

	public function test_filter_reason() {
		$id = $this->make( array( 'post_type' => 'page' ) );
		add_filter(
			'perfllms_is_listed',
			function ( $listed, $post ) use ( $id ) {
				return $post->ID === $id ? false : $listed;
			},
			10,
			2
		);
		$this->assertSame( 'filter', Listed::reason( get_post( $id ) ) );
		$this->assertSame( 'filter', Listed::explain( (string) $id ) );
	}

	public function test_full_list() {
		Settings::update( array( 'left_out' => range( 100001, 101000 ) ) );
		$id  = $this->make();
		$err = Listed::leave_out( (string) $id );
		$this->assertWPError( $err );
		$this->assertSame( 'perfllms_left_out_full', $err->get_error_code() );
		$this->assertSame( 409, $err->get_error_data()['status'] );
		$this->assertSame( 'The list holds 1,000 pages, the most it can. Put one back first, or use the `perfllms_is_listed` filter.', $err->get_error_message() );
		$this->assertCount( 1000, Settings::value( 'left_out' ) );
	}

	public function test_not_found_makes_no_request() {
		foreach ( array( 'https://other.example/some-page/', '999999' ) as $input ) {
			$err = Listed::leave_out( $input );
			$this->assertWPError( $err );
			$this->assertSame( 'perfllms_not_found', $err->get_error_code() );
			$this->assertSame( 400, $err->get_error_data()['status'] );
			$this->assertSame( 'not_found', Listed::explain( $input ) );
		}
		$this->assertSame( 0, $this->http );
	}

	public function test_draft_left_out_by_id() {
		$id = $this->make( array( 'post_status' => 'draft' ) );
		$this->assertSame( array( $id ), Listed::leave_out( (string) $id )['left_out'] );
	}

	public function test_url_to_postid_for_draft_and_posts_page_is_only_noted() {
		$draft = $this->make( array( 'post_status' => 'draft' ) );
		$page  = $this->make( array( 'post_type' => 'page' ) );
		update_option( 'page_for_posts', $page );
		// SPEC §15.6: nothing depends on these answers, so they are recorded, not asserted.
		$noted = array(
			'draft'      => url_to_postid( get_permalink( $draft ) ),
			'posts_page' => url_to_postid( get_permalink( $page ) ),
		);
		$this->assertIsArray( $noted );
	}

	public function test_batch_order_and_paging() {
		$old  = $this->make( array( 'post_modified_gmt' => '2020-01-01 00:00:00' ) );
		$a    = $this->make();
		$b    = $this->make();
		$time = '2024-01-01 00:00:00';
		global $wpdb;
		// phpcs:disable WordPress.DB.DirectDatabaseQuery
		$wpdb->update(
			$wpdb->posts,
			array( 'post_modified_gmt' => $time ),
			array( 'ID' => $a )
		);
		$wpdb->update(
			$wpdb->posts,
			array( 'post_modified_gmt' => $time ),
			array( 'ID' => $b )
		);
		$wpdb->update(
			$wpdb->posts,
			array( 'post_modified_gmt' => '2020-01-01 00:00:00' ),
			array( 'ID' => $old )
		);
		// phpcs:enable WordPress.DB.DirectDatabaseQuery
		$ids = array_map( 'intval', wp_list_pluck( Listed::batch( 'post', 1 )['posts'], 'ID' ) );
		$this->assertSame( array( $b, $a, $old ), array_slice( $ids, 0, 3 ) );
		$this->assertSame( $b, Listed::newest()->ID );
	}

	public function test_more_flag() {
		$ids = self::factory()->post->create_many( 250, array( 'post_status' => 'publish' ) );
		$one = Listed::batch( 'post', 1 );
		$two = Listed::batch( 'post', 2 );
		$this->assertCount( 200, $one['posts'] );
		$this->assertTrue( $one['more'] );
		$this->assertCount( 50, $two['posts'] );
		$this->assertFalse( $two['more'] );
		$this->assertCount( 250, $ids );
		foreach ( array_slice( $ids, 0, 50 ) as $id ) {
			wp_delete_post( $id, true );
		}
		$this->assertFalse( Listed::batch( 'post', 1 )['more'] );
		$this->assertCount( 200, Listed::batch( 'post', 1 )['posts'] );
	}

	public function test_batch_is_one_query() {
		$this->make();
		global $wpdb;
		$count = 0;
		$tap   = function ( $sql ) use ( &$count ) {
			if ( false !== strpos( $sql, 'ORDER BY post_modified_gmt DESC, ID DESC' ) ) {
				++$count;
			}
			return $sql;
		};
		add_filter( 'query', $tap );
		Listed::batch( 'post', 1 );
		remove_filter( 'query', $tap );
		$this->assertSame( 1, $count );
		$this->assertNotNull( $wpdb );
	}

	public function test_database_error_throws() {
		$this->make();
		global $wpdb;
		$break = function ( $sql ) {
			return false !== strpos( $sql, 'ORDER BY post_modified_gmt' ) ? 'SELECT nope FROM nowhere' : $sql;
		};
		add_filter( 'query', $break );
		// The broken query is on purpose; WordPress 6.8 would print its error as HTML, which makes the test risky.
		$was = $wpdb->suppress_errors( true );
		$this->expectException( \RuntimeException::class );
		try {
			Listed::batch( 'post', 1 );
		} finally {
			$wpdb->suppress_errors( $was );
			remove_filter( 'query', $break );
		}
	}

	public function tear_down() {
		global $wpdb;
		// The table is made by DDL, which the test transaction does not roll back.
		$wpdb->query( "DROP TABLE IF EXISTS `{$wpdb->prefix}aioseo_posts`" ); // phpcs:ignore WordPress.DB
		parent::tear_down();
	}

	private function aioseo_table(): void {
		global $wpdb;
		$wpdb->query( "DROP TABLE IF EXISTS `{$wpdb->prefix}aioseo_posts`" ); // phpcs:ignore WordPress.DB
		$wpdb->query( "CREATE TABLE `{$wpdb->prefix}aioseo_posts` ( post_id bigint unsigned NOT NULL, robots_default tinyint(1) NOT NULL DEFAULT 1, robots_noindex tinyint(1) NOT NULL DEFAULT 0, description text NULL )" ); // phpcs:ignore WordPress.DB
	}

	private function noindex_row( int $id ): array {
		return array(
			'post_id'        => $id,
			'robots_default' => 0,
			'robots_noindex' => 1,
		);
	}

	private function assert_not_listed( int $id ): void {
		$post = get_post( $id );
		$this->assertSame( 'noindex', Listed::reason( $post ) );
		$this->assertFalse( Listed::is_listed( $post ) );
		$this->assertNotContains( $id, wp_list_pluck( Listed::batch( 'post', 1 )['posts'], 'ID' ) );
	}

	/**
	 * Runs apart, so the constants stay local.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_seopress_noindex_post_and_type() {
		define( 'SEOPRESS_VERSION', '1' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals
		$id = $this->make();
		update_post_meta( $id, '_seopress_robots_index', 'yes' );
		$this->assert_not_listed( $id );
		delete_post_meta( $id, '_seopress_robots_index' );
		update_option( 'seopress_titles_option_name', array( 'seopress_titles_single_titles' => array( 'post' => array( 'noindex' => '1' ) ) ) );
		$this->assert_not_listed( $id );
	}

	/**
	 * Runs apart, so the constants stay local.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_aioseo_noindex_post_and_type() {
		define( 'AIOSEO_VERSION', '1' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals
		global $wpdb;
		$this->aioseo_table();
		$id = $this->make();
		$wpdb->insert( $wpdb->prefix . 'aioseo_posts', $this->noindex_row( $id ) ); // phpcs:ignore WordPress.DB
		$this->assert_not_listed( $id );
		$wpdb->delete( $wpdb->prefix . 'aioseo_posts', array( 'post_id' => $id ) ); // phpcs:ignore WordPress.DB
		update_option( 'aioseo_options_dynamic', '{"searchAppearance":{"postTypes":{"post":{"advanced":{"robotsMeta":{"default":false,"noindex":true}}}}}}' );
		$this->assert_not_listed( $id );
	}

	/**
	 * Runs apart, so the constants stay local.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_batch_of_200_with_only_aioseo_adds_at_most_one_query() {
		define( 'AIOSEO_VERSION', '1' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals
		$this->aioseo_table();
		for ( $i = 0; $i < 200; $i++ ) {
			$this->make();
		}
		$this->aioseo_queries = 0;
		add_filter( 'query', array( $this, 'count_aioseo_query' ) );
		Listed::batch( 'post', 1 );
		remove_filter( 'query', array( $this, 'count_aioseo_query' ) );
		$this->assertSame( 1, $this->aioseo_queries );
	}

	/**
	 * Runs apart, so the constant stays local. SPEC §10 v0.2: SEOPress adds at most one post-meta query per batch.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_batch_of_200_with_only_seopress_adds_at_most_one_query() {
		for ( $i = 0; $i < 200; $i++ ) {
			$this->make();
		}
		wp_cache_flush();
		$this->perfllms_sql = array();
		add_filter( 'query', array( $this, 'record_sql' ) );
		Listed::batch( 'post', 1 );
		remove_filter( 'query', array( $this, 'record_sql' ) );
		$without = count( $this->matching( 'postmeta' ) );

		define( 'SEOPRESS_VERSION', '1' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals
		wp_cache_flush();
		$this->perfllms_sql = array();
		add_filter( 'query', array( $this, 'record_sql' ) );
		Listed::batch( 'post', 1 );
		remove_filter( 'query', array( $this, 'record_sql' ) );
		$this->assertLessThanOrEqual( 1, count( $this->matching( 'postmeta' ) ) - $without, implode( "\n", $this->perfllms_sql ) );
	}

	/**
	 * With no SEO plugin the AIOSEO table is not touched.
	 */
	public function test_batch_with_no_plugin_makes_no_aioseo_query() {
		$this->make();
		$this->aioseo_queries = 0;
		add_filter( 'query', array( $this, 'count_aioseo_query' ) );
		Listed::batch( 'post', 1 );
		remove_filter( 'query', array( $this, 'count_aioseo_query' ) );
		$this->assertSame( 0, $this->aioseo_queries );
	}

	/**
	 * Counts queries on the AIOSEO table.
	 *
	 * @param string $sql The query.
	 */
	public function count_aioseo_query( $sql ) {
		if ( false !== strpos( $sql, 'aioseo_posts' ) ) {
			++$this->aioseo_queries;
		}
		return $sql;
	}

	/**
	 * Both plugins simulated: a batch of 200 products adds one term query and no meta query of ours.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_batch_of_200_products_adds_one_query() {
		define( 'WC_VERSION', '9' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals
		define( 'LLMS_PLUGIN_FILE', __FILE__ ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals
		register_post_type( 'product', array( 'public' => true ) );
		register_taxonomy( 'product_visibility', 'product' );
		\Performant\LlmsTxt\Core\Settings::update( array( 'types' => array( 'product', 'post' ) ) );
		self::factory()->post->create_many(
			200,
			array(
				'post_type'   => 'product',
				'post_status' => 'publish',
			)
		);
		$this->perfllms_sql = array();
		add_filter( 'query', array( $this, 'record_sql' ) );
		Listed::batch( 'product', 1 );
		remove_filter( 'query', array( $this, 'record_sql' ) );
		// The batch query and one term query for the whole batch, nothing per post.
		$this->assertCount( 2, $this->perfllms_sql, implode( "\n", $this->perfllms_sql ) );
		$this->assertCount( 0, $this->matching( '_llms_' ) );
		// Real posts, so the post batch has rows for the meta and term assertions below to look at.
		self::factory()->post->create_many( 5, array( 'post_status' => 'publish' ) );
		$this->perfllms_sql = array();
		add_filter( 'query', array( $this, 'record_sql' ) );
		$posts = Listed::batch( 'post', 1 )['posts'];
		remove_filter( 'query', array( $this, 'record_sql' ) );
		$this->assertCount( 5, $posts );
		// One batch query: no `_llms_` meta read and no `product_visibility` term read.
		$this->assertCount( 1, $this->perfllms_sql, implode( "\n", $this->perfllms_sql ) );
		$this->assertCount( 0, $this->matching( '_llms_' ) );
		$this->assertCount( 0, $this->matching( 'product_visibility' ) );
	}

	/**
	 * SQL seen by record_sql().
	 *
	 * @var string[]
	 */
	private array $perfllms_sql = array();

	/**
	 * Records every query.
	 *
	 * @param string $sql The query.
	 */
	public function record_sql( $sql ) {
		$this->perfllms_sql[] = $sql;
		return $sql;
	}

	/**
	 * The recorded queries that mention a string.
	 *
	 * @param string $needle What to look for.
	 * @return string[]
	 */
	private function matching( string $needle ): array {
		return array_filter( $this->perfllms_sql, static fn( $sql ) => false !== strpos( $sql, $needle ) );
	}
}
