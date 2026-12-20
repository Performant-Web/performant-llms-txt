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
 * Covers Listed and the SeoPlugins stub.
 */
class ListedTest extends WP_UnitTestCase {

	/**
	 * Count of HTTP requests attempted.
	 *
	 * @var int
	 */
	private $http = 0;

	public function set_up() {
		parent::set_up();
		delete_option( 'perfllms_settings' );
		delete_option( 'page_for_posts' );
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
		$break = function ( $sql ) {
			return false !== strpos( $sql, 'ORDER BY post_modified_gmt' ) ? 'SELECT nope FROM nowhere' : $sql;
		};
		add_filter( 'query', $break );
		$this->expectException( \RuntimeException::class );
		try {
			Listed::batch( 'post', 1 );
		} finally {
			remove_filter( 'query', $break );
		}
	}
}
