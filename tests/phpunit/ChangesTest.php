<?php
/**
 * Tests for Changes (SPEC F1, F2).
 *
 * @package Performant\LlmsTxt
 */

namespace Performant\LlmsTxt\Tests;

use Performant\LlmsTxt\Core\Settings;
use Performant\LlmsTxt\LlmsTxt\Store;
use WP_UnitTestCase;

/**
 * Covers Changes.
 */
class ChangesTest extends WP_UnitTestCase {

	/**
	 * HTTP requests seen.
	 *
	 * @var int
	 */
	private int $http = 0;

	public function set_up() {
		parent::set_up();
		delete_option( 'perfllms_settings' );
		delete_option( 'perfllms_state' );
		update_option( 'perfllms_llms_on', 1 );
		update_option( 'perfllms_full_on', 0 ); // Activation creates it, autoloaded.
		$this->http = 0;
		add_filter(
			'pre_http_request',
			function ( $pre ) {
				++$this->http;
				return $pre;
			}
		);
	}

	private function our_events(): array {
		$ours = array();
		foreach ( _get_cron_array() as $time => $hooks ) {
			foreach ( array_keys( $hooks ) as $hook ) {
				if ( 0 === strpos( $hook, 'perfllms' ) ) {
					$ours[] = $time . $hook;
				}
			}
		}
		return $ours;
	}

	/**
	 * Queries of ours made by an action, counted as SPEC §10 does.
	 *
	 * @param callable $action What to run.
	 */
	private function queries_of_ours( callable $action ): int {
		global $wpdb;
		if ( ! defined( 'SAVEQUERIES' ) ) {
			define( 'SAVEQUERIES', true ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- WordPress's own switch.
		}
		$this->assertTrue( SAVEQUERIES, 'The query log is only filled when SAVEQUERIES is on.' );
		$wpdb->queries = (array) $wpdb->queries;
		$start         = count( $wpdb->queries );
		$action();
		$count = 0;
		foreach ( array_slice( $wpdb->queries, $start ) as $entry ) {
			$stack = (string) $entry[2];
			if ( preg_match( '/url_to_postid|get_post\(|the_content/', $stack ) ) {
				continue;
			}
			// The test's own frames are in the namespace too, so leave them out.
			foreach ( explode( ', ', $stack ) as $frame ) {
				if ( false !== strpos( $frame, 'Performant\\LlmsTxt\\' ) && false === strpos( $frame, 'Performant\\LlmsTxt\\Tests\\' ) ) {
					++$count;
					break;
				}
			}
		}
		return $count;
	}

	private function reset(): void {
		Store::clear_stale();
	}

	public function test_publishing_flags_cheaply() {
		$id = self::factory()->post->create( array( 'post_status' => 'draft' ) );
		$this->reset();
		$crons = $this->our_events();
		$ours  = $this->queries_of_ours(
			function () use ( $id ) {
				wp_update_post(
					array(
						'ID'          => $id,
						'post_status' => 'publish',
					)
				);
			}
		);
		$this->assertLessThanOrEqual( 2, $ours );
		$this->assertTrue( Store::is_stale() );
		$this->assertSame( 0, $this->http );
		$this->assertSame( $crons, $this->our_events() );
	}

	public function test_publishing_flags_when_only_full_is_on() {
		update_option( 'perfllms_llms_on', 0 );
		update_option( 'perfllms_full_on', '1' );
		$id = self::factory()->post->create( array( 'post_status' => 'draft' ) );
		$this->reset();
		$ours = $this->queries_of_ours(
			function () use ( $id ) {
				wp_update_post(
					array(
						'ID'          => $id,
						'post_status' => 'publish',
					)
				);
			}
		);
		$this->assertLessThanOrEqual( 2, $ours );
		$this->assertTrue( Store::is_stale() );
	}

	public function test_saving_published_flags() {
		$id = self::factory()->post->create( array( 'post_status' => 'publish' ) );
		$this->reset();
		wp_update_post(
			array(
				'ID'         => $id,
				'post_title' => 'New',
			)
		);
		$this->assertTrue( Store::is_stale() );
	}

	public function test_unpublish_delete_and_site_options_flag() {
		$id = self::factory()->post->create( array( 'post_status' => 'publish' ) );
		$this->reset();
		wp_update_post(
			array(
				'ID'          => $id,
				'post_status' => 'draft',
			)
		);
		$this->assertTrue( Store::is_stale() );

		$id = self::factory()->post->create( array( 'post_status' => 'publish' ) );
		$this->reset();
		wp_delete_post( $id, true );
		$this->assertTrue( Store::is_stale() );

		update_option( 'permalink_structure', '/%category%/%postname%/' );
		foreach ( array(
			'blogname'            => 'A new name',
			'blogdescription'     => 'A new tagline',
			'permalink_structure' => '/archive/%postname%/',
		) as $name => $value ) {
			$this->reset();
			update_option( $name, $value );
			$this->assertTrue( Store::is_stale(), $name );
		}
	}

	public function test_drafts_autosaves_and_private_types_do_not_flag() {
		$this->reset();
		$draft = self::factory()->post->create( array( 'post_status' => 'draft' ) );
		wp_update_post(
			array(
				'ID'         => $draft,
				'post_title' => 'x',
			)
		);
		$this->assertFalse( Store::is_stale() );
		wp_insert_post(
			array(
				'post_type'   => 'revision',
				'post_status' => 'inherit',
				'post_parent' => $draft,
				'post_name'   => $draft . '-autosave-v1',
			)
		);
		$this->assertFalse( Store::is_stale() );
		register_post_type( 'perfllms_hidden', array( 'public' => false ) );
		self::factory()->post->create(
			array(
				'post_type'   => 'perfllms_hidden',
				'post_status' => 'publish',
			)
		);
		$this->assertFalse( Store::is_stale() );
	}

	public function test_off_flags_nothing() {
		update_option( 'perfllms_llms_on', 0 );
		$this->reset();
		self::factory()->post->create( array( 'post_status' => 'publish' ) );
		update_option( 'blogname', 'Something else' );
		$this->assertFalse( Store::is_stale() );
	}

	public function test_deleting_left_out_post_removes_it_even_when_off() {
		update_option( 'perfllms_llms_on', 0 );
		$id = self::factory()->post->create( array( 'post_status' => 'publish' ) );
		Settings::update( array( 'left_out' => array( $id ) ) );
		$ours = $this->queries_of_ours(
			function () use ( $id ) {
				wp_delete_post( $id, true );
			}
		);
		$this->assertLessThanOrEqual( 4, $ours );
		$this->assertSame( array(), Settings::value( 'left_out' ) );
	}

	public function test_deleting_a_page_removes_its_override_within_budget() {
		$id = self::factory()->post->create( array( 'post_status' => 'draft' ) );
		Settings::update(
			array(
				'entries' => array(
					$id => array(
						'title' => 'X',
						'note'  => '',
					),
				),
			)
		);
		$queries = $this->queries_of_ours( static fn() => wp_delete_post( $id, true ) );
		$this->assertSame( array(), Settings::value( 'entries' ) );
		$this->assertLessThanOrEqual( 4, $queries );
	}

	public function test_a_ticked_term_flags_cheaply_and_a_tag_does_not() {
		Settings::update(
			array(
				'archives' => array(
					'on'           => true,
					'taxonomies'   => array( 'category' ),
					'per_taxonomy' => 50,
					'posts_page'   => false,
				),
			)
		);
		$cat = self::factory()->term->create( array( 'taxonomy' => 'category' ) );
		$tag = self::factory()->term->create( array( 'taxonomy' => 'post_tag' ) );
		$this->reset();
		wp_cache_flush();
		$ours = $this->queries_of_ours(
			function () use ( $cat ) {
				wp_update_term( $cat, 'category', array( 'name' => 'Renamed' ) );
			}
		);
		$this->assertTrue( Store::is_stale() );
		$this->assertLessThanOrEqual( 2, $ours );
		$this->assertSame( 0, $this->http );
		$this->reset();
		wp_update_term( $tag, 'post_tag', array( 'name' => 'Renamed' ) );
		$this->assertFalse( Store::is_stale() );
	}

	public function test_a_term_with_llms_off_makes_no_query() {
		Settings::update(
			array(
				'archives' => array(
					'on'           => true,
					'taxonomies'   => array( 'category' ),
					'per_taxonomy' => 50,
					'posts_page'   => false,
				),
			)
		);
		$cat = self::factory()->term->create( array( 'taxonomy' => 'category' ) );
		update_option( 'perfllms_llms_on', 0 );
		$this->reset();
		$this->assertSame( 0, $this->queries_of_ours( static fn() => \Performant\LlmsTxt\Changes::term( $cat, 0, 'category' ) ) );
		$this->assertFalse( Store::is_stale() );
	}
}
