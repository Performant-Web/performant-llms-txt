<?php
/**
 * Tests for Router (SPEC F3).
 *
 * @package Performant\LlmsTxt
 */

namespace Performant\LlmsTxt\Tests;

use Performant\LlmsTxt\Lifecycle;
use Performant\LlmsTxt\Listed;
use Performant\LlmsTxt\LlmsTxt\Store;
use Performant\LlmsTxt\Reads;
use Performant\LlmsTxt\Router;
use WP_UnitTestCase;

/**
 * Covers Router::answer_for().
 */
class RouterTest extends WP_UnitTestCase {

	public function set_up() {
		parent::set_up();
		$this->set_permalink_structure( '/%postname%/' );
		update_option( 'perfllms_llms_on', 1 );
		update_option( 'perfllms_full_on', 0 ); // Activation creates it, autoloaded.
		Store::replace(
			array(
				'body'  => "# Site\n\n- [A](https://example.test/a)\n",
				'built' => 1700000000,
			)
		);
	}

	public function test_serves_the_stored_body() {
		$answer = Router::answer_for( 'GET', '/llms.txt', array() );
		$this->assertSame( 200, $answer['status'] );
		$this->assertSame( "# Site\n\n- [A](https://example.test/a)\n", $answer['body'] );
		$this->assertSame( 'text/plain; charset=utf-8', $answer['headers']['Content-Type'] );
		$this->assertSame( 'llms', $answer['headers']['X-Performant-Llms'] );
		$this->assertSame( 'nosniff', $answer['headers']['X-Content-Type-Options'] );
		$this->assertArrayNotHasKey( 'Cache-Control', $answer['headers'] );
	}

	public function test_query_string_is_ignored() {
		$this->assertNotNull( Router::answer_for( 'GET', '/llms.txt?x=1', array() ) );
		$this->assertNotNull( Router::answer_for( 'HEAD', '/llms.txt', array() ) );
	}

	public function test_other_paths_methods_and_states_are_not_ours() {
		$this->assertNull( Router::answer_for( 'POST', '/llms.txt', array() ) );
		$this->assertNull( Router::answer_for( 'GET', '/llms.tx', array() ) );
		$this->assertNull( Router::answer_for( 'GET', '/LLMS.txt', array() ) );
		$this->assertNull( Router::answer_for( 'GET', '/sub/llms.txt', array() ) );

		$this->set_permalink_structure( '' );
		$this->assertNull( Router::answer_for( 'GET', '/llms.txt', array() ) );
		$this->set_permalink_structure( '/%postname%/' );

		update_option( 'perfllms_llms_on', 0 );
		$this->assertNull( Router::answer_for( 'GET', '/llms.txt', array() ) );
		update_option( 'perfllms_llms_on', 1 );

		$record         = Store::get();
		$record['held'] = true;
		update_option( Store::OPTION, $record, false );
		$this->assertNull( Router::answer_for( 'GET', '/llms.txt', array() ) );

		delete_option( Store::OPTION );
		$this->assertNull( Router::answer_for( 'GET', '/llms.txt', array() ) );
	}

	/**
	 * Activation leaves the copies option in place; without it the first read is a miss and costs a query.
	 */
	private function warm_options(): void {
		update_option( 'perfllms_md_on', 0 );
		wp_load_alloptions();
	}

	public function test_a_near_miss_path_makes_no_query() {
		$this->warm_options();
		$before = $GLOBALS['wpdb']->num_queries;
		$answer = Router::answer_for( 'GET', '/llms.tx', array() );
		$this->assertNull( $answer );
		$this->assertSame( $before, $GLOBALS['wpdb']->num_queries );
	}

	public function test_a_case_different_path_makes_no_query() {
		$this->warm_options();
		$before = $GLOBALS['wpdb']->num_queries;
		$answer = Router::answer_for( 'GET', '/LLMS.txt', array() );
		$this->assertNull( $answer );
		$this->assertSame( $before, $GLOBALS['wpdb']->num_queries );
	}

	public function test_the_switch_off_makes_no_query() {
		update_option( 'perfllms_llms_on', 0 );
		$this->warm_options();
		$before = $GLOBALS['wpdb']->num_queries;
		$answer = Router::answer_for( 'GET', '/llms.txt', array() );
		$this->assertNull( $answer );
		$this->assertSame( $before, $GLOBALS['wpdb']->num_queries );
	}

	public function test_the_file_costs_at_most_three_queries() {
		wp_cache_flush();
		wp_load_alloptions();
		$before = $GLOBALS['wpdb']->num_queries;
		Router::answer_for( 'GET', '/llms.txt', array() );
		$this->assertLessThanOrEqual( 3, $GLOBALS['wpdb']->num_queries - $before );
	}

	public function test_sub_folder_home() {
		update_option( 'home', 'https://example.test/blog' );
		$this->assertNotNull( Router::answer_for( 'GET', '/blog/llms.txt', array() ) );
		$this->assertNull( Router::answer_for( 'GET', '/llms.txt', array() ) );
	}

	public function test_fresh_activation_serves_nothing() {
		delete_option( 'perfllms_llms_on' );
		delete_option( Store::OPTION );
		Lifecycle::activate();
		$this->assertNull( Router::answer_for( 'GET', '/llms.txt', array() ) );
	}

	private function copies_on(): void {
		update_option( 'perfllms_md_on', 1 );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
	}

	public function test_a_listed_post_answers_with_its_copy() {
		$this->copies_on();
		$id     = self::factory()->post->create(
			array(
				'post_name'    => 'hello-world',
				'post_title'   => 'Hello world',
				'post_content' => '<p>Hi</p>',
			)
		);
		$answer = Router::answer_for( 'GET', '/hello-world.md', array() );
		$this->assertSame( 200, $answer['status'] );
		$this->assertSame( 'text/markdown; charset=utf-8', $answer['headers']['Content-Type'] );
		$this->assertSame( 'md', $answer['headers']['X-Performant-Llms'] );
		$this->assertSame( '<' . get_permalink( $id ) . '>; rel="canonical"', $answer['headers']['Link'] );
		$this->assertSame( "# Hello world\n\nSource: " . get_permalink( $id ) . "\n\nHi\n", $answer['body'] );
		$this->assertSame( home_url( '/hello-world.md' ), Router::copy_url( get_post( $id ) ) );
	}

	public function test_addresses_that_are_not_a_listed_copy_give_null() {
		$this->copies_on();
		self::factory()->post->create( array( 'post_name' => 'hello-world' ) );
		self::factory()->post->create(
			array(
				'post_name'   => 'a-draft',
				'post_status' => 'draft',
			)
		);
		self::factory()->post->create(
			array(
				'post_name'   => 'next-week',
				'post_status' => 'future',
				'post_date'   => gmdate( 'Y-m-d H:i:s', time() + DAY_IN_SECONDS ),
			)
		);
		self::factory()->post->create(
			array(
				'post_name'     => 'secret',
				'post_type'     => 'page',
				'post_password' => 'x',
			)
		);
		foreach ( array( '/a-draft.md', '/next-week.md', '/secret.md', '/hello-world/.md', '/Hello-World.md', '/nothing.md' ) as $uri ) {
			$this->assertNull( Router::answer_for( 'GET', $uri, array() ), $uri );
		}
	}

	public function test_static_front_page_is_index_md() {
		$this->copies_on();
		$front = self::factory()->post->create( array( 'post_type' => 'page' ) );
		$this->assertNull( Router::answer_for( 'GET', '/index.md', array() ) );
		update_option( 'show_on_front', 'page' );
		update_option( 'page_on_front', $front );
		$this->assertSame( 200, Router::answer_for( 'GET', '/index.md', array() )['status'] );
		$this->assertSame( home_url( '/index.md' ), Router::copy_url( get_post( $front ) ) );
	}

	public function test_copies_off_is_null_with_no_queries() {
		self::factory()->post->create( array( 'post_name' => 'hello-world' ) );
		$this->warm_options();
		$before = $GLOBALS['wpdb']->num_queries;
		$this->assertNull( Router::answer_for( 'GET', '/hello-world.md', array() ) );
		$this->assertSame( $before, $GLOBALS['wpdb']->num_queries );
	}

	public function test_private_left_out_and_posts_page_addresses_give_null() {
		$this->copies_on();
		self::factory()->post->create(
			array(
				'post_name'   => 'private-note',
				'post_status' => 'private',
			)
		);
		$left_out = self::factory()->post->create( array( 'post_name' => 'left-out-note' ) );
		$this->assertSame( 200, Router::answer_for( 'GET', '/left-out-note.md', array() )['status'] );
		Listed::leave_out( (string) $left_out );
		$posts_page = self::factory()->post->create(
			array(
				'post_type' => 'page',
				'post_name' => 'news',
			)
		);
		update_option( 'show_on_front', 'page' );
		update_option( 'page_for_posts', $posts_page );
		foreach ( array( '/private-note.md', '/left-out-note.md', '/news.md' ) as $uri ) {
			$this->assertNull( Router::answer_for( 'GET', $uri, array() ), $uri );
		}
	}

	public function test_index_md_is_null_when_the_front_shows_posts() {
		$this->copies_on();
		$front = self::factory()->post->create( array( 'post_type' => 'page' ) );
		update_option( 'page_on_front', $front );
		update_option( 'show_on_front', 'posts' );
		$this->assertNull( Router::answer_for( 'GET', '/index.md', array() ) );
	}

	public function test_sub_folder_home_copy_lives_under_the_folder() {
		update_option( 'home', 'https://example.test/blog' );
		$this->copies_on();
		self::factory()->post->create( array( 'post_name' => 'hello-world' ) );
		$this->assertSame( 200, Router::answer_for( 'GET', '/blog/hello-world.md', array() )['status'] );
		$this->assertNull( Router::answer_for( 'GET', '/hello-world.md', array() ) );
	}

	public function test_a_changed_slug_moves_the_copy_address() {
		$this->copies_on();
		$id = self::factory()->post->create( array( 'post_name' => 'old-slug' ) );
		$this->assertSame( 200, Router::answer_for( 'GET', '/old-slug.md', array() )['status'] );
		wp_update_post(
			array(
				'ID'        => $id,
				'post_name' => 'new-slug',
			)
		);
		$this->assertSame( 200, Router::answer_for( 'GET', '/new-slug.md', array() )['status'] );
		$this->assertNull( Router::answer_for( 'GET', '/old-slug.md', array() ) );
	}

	public function test_head_has_the_same_headers_as_get_and_renders_nothing() {
		$this->copies_on();
		self::factory()->post->create( array( 'post_name' => 'hello-world' ) );
		$calls = 0;
		add_filter(
			'the_content',
			static function ( $c ) use ( &$calls ) {
				++$calls;
				return $c;
			}
		);
		$get   = Router::answer_for( 'GET', '/hello-world.md', array() );
		$calls = 0;
		$head  = Router::answer_for( 'HEAD', '/hello-world.md', array() );
		$this->assertSame( 200, $head['status'] );
		$this->assertSame( $get['headers'], $head['headers'] );
		$this->assertSame( '', $head['body'] );
		$this->assertSame( 0, $calls );
	}

	public function test_if_modified_since_gives_304_without_rendering() {
		$this->copies_on();
		$id    = self::factory()->post->create( array( 'post_name' => 'hello-world' ) );
		$calls = 0;
		add_filter(
			'the_content',
			static function ( $c ) use ( &$calls ) {
				++$calls;
				return $c;
			}
		);
		$since  = gmdate( 'D, d M Y H:i:s', strtotime( get_post( $id )->post_modified_gmt . ' UTC' ) ) . ' GMT';
		$answer = Router::answer_for( 'GET', '/hello-world.md', array( 'If-Modified-Since' => $since ) );
		$this->assertSame( 304, $answer['status'] );
		$this->assertSame( '', $answer['body'] );
		$this->assertSame( '', Router::answer_for( 'HEAD', '/hello-world.md', array() )['body'] );
		$this->assertSame( 0, $calls );
	}

	public function test_a_copy_request_makes_at_most_four_queries() {
		$this->copies_on();
		self::factory()->post->create( array( 'post_name' => 'hello-world' ) );
		if ( ! defined( 'SAVEQUERIES' ) ) {
			define( 'SAVEQUERIES', true ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- WordPress's own switch.
		}
		wp_cache_flush();
		$this->assertTrue( SAVEQUERIES, 'The query log must be on, or the count below proves nothing.' );
		$GLOBALS['wpdb']->queries = array();
		$this->assertSame( 200, Router::answer_for( 'GET', '/hello-world.md', array() )['status'] );
		// SPEC §10: ours are the queries whose stack passes through our code, not through the lookups of the post.
		// The lookups are whole frames (url_to_postid, get_post, the_content), so get_posts() and get_post_meta() still count.
		$ours = array_filter(
			$GLOBALS['wpdb']->queries,
			static fn( $q ) => false !== strpos( $q[2], 'Performant\\LlmsTxt' ) && ! preg_match( "/(?:^|, )(?:url_to_postid|get_post|apply_filters\\('the_content'\\))(?:, |\$)/", $q[2] )
		);
		$this->assertLessThanOrEqual( 4, count( $ours ), implode( "\n", array_column( $ours, 0 ) ) );
	}

	public function test_answers_carry_the_object_id() {
		$this->assertSame( 0, Router::answer_for( 'GET', '/llms.txt', array() )['object_id'] );
		$this->copies_on();
		$id = self::factory()->post->create( array( 'post_name' => 'hello-world' ) );
		$this->assertSame( $id, Router::answer_for( 'GET', '/hello-world.md', array() )['object_id'] );
	}

	public function test_a_recorded_read_stays_within_the_query_budget() {
		global $wpdb;
		$this->copies_on();
		$id = self::factory()->post->create( array( 'post_name' => 'hello-world' ) );
		Lifecycle::ensure_table();
		$ua = 'Mozilla/5.0 (compatible; GPTBot/1.4; +https://openai.com/gptbot)';
		// llms.txt: the file (1) and the read row (1), plus the trim on every 500th row: at most 3.
		$before = $wpdb->num_queries;
		$answer = Router::answer_for( 'GET', '/llms.txt', array() );
		Reads::record( 'llms', $answer['object_id'], $answer['status'], $ua );
		$this->assertLessThanOrEqual( 3, $wpdb->num_queries - $before );
		// A copy: the read adds one query (two on the trim) to the lookup of the post, which the Router tests do not count as ours.
		$answer = Router::answer_for( 'GET', '/hello-world.md', array() );
		$before = $wpdb->num_queries;
		Reads::record( 'md', $answer['object_id'], $answer['status'], $ua );
		$this->assertSame( 1, $wpdb->num_queries - $before );
		$this->assertSame( $id, $answer['object_id'] );
	}

	public function test_only_a_get_that_gets_200_or_304_is_recorded() {
		$this->assertTrue( Router::should_record( 'GET', 200 ) );
		$this->assertTrue( Router::should_record( 'GET', 304 ) );
		$this->assertFalse( Router::should_record( 'HEAD', 200 ) );
		$this->assertFalse( Router::should_record( 'HEAD', 304 ) );
		$this->assertFalse( Router::should_record( 'GET', 404 ) );
		$this->assertFalse( Router::should_record( 'POST', 200 ) );
	}

	public function test_a_head_answer_for_llms_txt_is_not_recorded() {
		$answer = Router::answer_for( 'HEAD', '/llms.txt', array() );
		$this->assertSame( 200, $answer['status'] );
		$this->assertFalse( Router::should_record( 'HEAD', $answer['status'] ) );
	}

	private function publish_full(): void {
		Store::replace_full( array( 'body' => "# Site\n\nOld text\n" ) );
		update_option( 'perfllms_full_on', '1' );
	}

	public function test_full_is_served_when_on() {
		$this->publish_full();
		$answer = Router::answer_for( 'GET', '/llms-full.txt', array() );
		$this->assertSame( 200, $answer['status'] );
		$this->assertSame( 'full', $answer['headers']['X-Performant-Llms'] );
		$this->assertSame( 'text/plain; charset=utf-8', $answer['headers']['Content-Type'] );
		$this->assertSame( "# Site\n\nOld text\n", $answer['body'] );
		$this->assertArrayNotHasKey( 'Cache-Control', $answer['headers'] );
		$again = Router::answer_for( 'GET', '/llms-full.txt', array( 'If-None-Match' => $answer['headers']['ETag'] ) );
		$this->assertSame( 304, $again['status'] );
		$this->assertSame( '', $again['body'] );
		$this->assertNull( Router::answer_for( 'POST', '/llms-full.txt', array() ) );
	}

	public function test_full_is_not_served_when_off_held_or_missing() {
		$this->assertNull( Router::answer_for( 'GET', '/llms-full.txt', array() ) );
		Store::replace_full( array( 'body' => "# Site\n" ) );
		$this->assertNull( Router::answer_for( 'GET', '/llms-full.txt', array() ) );
		update_option( 'perfllms_full_on', '1' );
		Store::hold_full();
		$this->assertNull( Router::answer_for( 'GET', '/llms-full.txt', array() ) );
		delete_option( Store::FULL_OPTION );
		$this->assertNull( Router::answer_for( 'GET', '/llms-full.txt', array() ) );
	}

	public function test_full_off_costs_no_query_and_sub_folder_home_works() {
		update_option( 'perfllms_md_on', 0 );
		wp_load_alloptions();
		$before = $GLOBALS['wpdb']->num_queries;
		Router::answer_for( 'GET', '/llms-full.txt', array() );
		$this->assertSame( $before, $GLOBALS['wpdb']->num_queries );
		$this->publish_full();
		update_option( 'home', 'https://example.test/blog' );
		$this->assertNotNull( Router::answer_for( 'GET', '/blog/llms-full.txt', array() ) );
		$this->assertNull( Router::answer_for( 'GET', '/llms-full.txt', array() ) );
	}

	public function test_a_post_drafted_after_the_preview_is_gone_after_the_rebuild_and_held_text_answers_nothing() {
		update_option( 'perfllms_full_on', '1' );
		$id    = self::factory()->post->create(
			array(
				'post_status'  => 'publish',
				'post_title'   => 'Secret turned draft',
				'post_content' => 'Words that must not leak.',
			)
		);
		$build = function (): void {
			$state = \Performant\LlmsTxt\LlmsTxt\Builder::start();
			do {
				$out   = \Performant\LlmsTxt\Jobs::build_batch( $state, microtime( true ) + 30 );
				$state = $out['state'];
			} while ( ! $out['done'] );
			\Performant\LlmsTxt\Jobs::build_ended( 'done', $state, '' );
		};
		\Performant\LlmsTxt\Core\Settings::update( array( 'full' => 'on' ) );
		$build();
		$answer = Router::answer_for( 'GET', '/llms-full.txt', array() );
		$this->assertStringContainsString( 'Words that must not leak.', $answer['body'] );

		wp_update_post(
			array(
				'ID'          => $id,
				'post_status' => 'draft',
			)
		);
		Store::hold_full();
		$this->assertNull( Router::answer_for( 'GET', '/llms-full.txt', array() ), 'Held text answers nothing.' );

		// The worst case: the entry list was read while the post was published, the full phase runs after it was drafted.
		wp_update_post(
			array(
				'ID'          => $id,
				'post_status' => 'publish',
			)
		);
		$state = \Performant\LlmsTxt\LlmsTxt\Builder::start();
		do {
			$out   = \Performant\LlmsTxt\LlmsTxt\Builder::step( $state, 200, microtime( true ) + 30 );
			$state = $out['state'];
		} while ( ! $out['done'] );
		$this->assertContains( $id, $state['ids'] );
		wp_update_post(
			array(
				'ID'          => $id,
				'post_status' => 'draft',
			)
		);
		$full = \Performant\LlmsTxt\LlmsTxt\Full::start( $state );
		do {
			$full = \Performant\LlmsTxt\LlmsTxt\Full::step( $full, microtime( true ) + 30 );
		} while ( ! $full['done'] );
		Store::replace_full( \Performant\LlmsTxt\LlmsTxt\Full::finish( $full ) );
		$answer = Router::answer_for( 'GET', '/llms-full.txt', array() );
		$this->assertNotNull( $answer );
		$this->assertStringNotContainsString( 'Words that must not leak.', $answer['body'] );
		$this->assertStringNotContainsString( 'Secret turned draft', $answer['body'] );
	}
}
