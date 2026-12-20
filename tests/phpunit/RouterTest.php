<?php
/**
 * Tests for Router (SPEC F3).
 *
 * @package Performant\LlmsTxt
 */

namespace Performant\LlmsTxt\Tests;

use Performant\LlmsTxt\Lifecycle;
use Performant\LlmsTxt\LlmsTxt\Store;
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
		Store::replace(
			array(
				'body'  => "# Site\n\n- [A](https://example.test/a)\n",
				'built' => 1700000000,
			)
		);
	}

	public function test_serves_the_stored_body() {
		$GLOBALS['wpdb']->queries = array();
		$answer                   = Router::answer_for( 'GET', '/llms.txt', array() );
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

	public function test_requests_that_are_not_ours_make_no_query() {
		wp_load_alloptions();
		$before = $GLOBALS['wpdb']->num_queries;
		Router::answer_for( 'GET', '/llms.tx', array() );
		Router::answer_for( 'GET', '/LLMS.txt', array() );
		update_option( 'perfllms_llms_on', 0 );
		$before = $GLOBALS['wpdb']->num_queries;
		Router::answer_for( 'GET', '/llms.txt', array() );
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
}
