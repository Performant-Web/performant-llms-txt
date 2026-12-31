<?php
/**
 * Tests for the llms.txt tab's settings form and left-out box (SPEC F1, F2, F8).
 *
 * @package Performant\LlmsTxt
 */

namespace Performant\LlmsTxt\Tests\Admin;

use Performant\LlmsTxt\Admin\Screen;
use Performant\LlmsTxt\Core\Settings;
use Performant\LlmsTxt\LlmsTxt\Store;
use WP_UnitTestCase;

/**
 * Covers the tab's two templates.
 */
class LlmsTabTest extends WP_UnitTestCase {

	public function set_up() {
		parent::set_up();
		delete_option( Settings::OPTION );
	}

	private function render(): string {
		ob_start();
		Screen::render();
		return (string) ob_get_clean();
	}

	public function test_one_checkbox_per_choice_and_none_for_attachment() {
		register_post_type(
			'book',
			array(
				'public' => true,
				'labels' => array( 'name' => 'Books' ),
			)
		);
		$html = $this->render();
		$this->assertMatchesRegularExpression( '/name="types" value="page"\s+checked/', $html );
		$this->assertMatchesRegularExpression( '/name="types" value="post"\s+checked/', $html );
		$this->assertMatchesRegularExpression( '/name="types" value="book"\s*>/', $html );
		$this->assertStringNotContainsString( 'value="attachment"', $html );
		unregister_post_type( 'book' );
	}

	public function test_stored_values_are_shown() {
		Settings::update(
			array(
				'summary'     => 'About us',
				'per_section' => 42,
			)
		);
		$html = $this->render();
		$this->assertStringContainsString( 'About us</textarea>', $html );
		$this->assertStringContainsString( 'value="42"', $html );
		$this->assertStringContainsString( 'maxlength="300"', $html );
	}

	public function test_empty_list() {
		$this->assertStringContainsString( 'No page is left out.', $this->render() );
	}

	public function test_rows_in_stored_order_with_draft_and_deleted() {
		$a     = self::factory()->post->create( array( 'post_title' => 'Alpha <i>one</i>' ) );
		$draft = self::factory()->post->create(
			array(
				'post_title'  => 'Beta',
				'post_status' => 'draft',
			)
		);
		$none  = self::factory()->post->create( array( 'post_title' => '' ) );
		Settings::update( array( 'left_out' => array( $draft, 999999, $a, $none ) ) );
		$html = $this->render();
		$this->assertStringNotContainsString( 'No page is left out.', $html );
		$this->assertStringContainsString( '(deleted page 999999)', $html );
		$this->assertStringContainsString( '(no title)', $html );
		$this->assertStringContainsString( 'Alpha one', $html );
		$this->assertMatchesRegularExpression( '/Beta<\/strong> ID ' . $draft . ' \(Draft\)/', $html );
		$this->assertStringContainsString( 'data-perfllms-route="left-out/' . $a . '"', $html );
		$this->assertLessThan( strpos( $html, '(deleted page' ), strpos( $html, 'Beta' ) );
		$this->assertLessThan( strpos( $html, 'Alpha' ), strpos( $html, '(deleted page' ) );
	}

	public function test_a_thousand_left_out_pages_stay_in_the_query_budget() {
		global $wpdb;
		if ( ! defined( 'SAVEQUERIES' ) ) {
			define( 'SAVEQUERIES', true ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- WordPress's own switch.
		}
		$ids = self::factory()->post->create_many( 1000, array( 'post_status' => 'draft' ) );
		Settings::update( array( 'left_out' => $ids ) );
		$wpdb->queries = array();
		$html          = $this->render();
		$this->assertTrue( SAVEQUERIES, 'The query log is only filled when SAVEQUERIES is on.' );
		$this->assertNotEmpty( $wpdb->queries, 'An empty log would pass the budget without counting anything.' );
		$this->assertLessThanOrEqual( 8, count( $wpdb->queries ) );
		$this->assertSame( 1000, substr_count( $html, 'Put back' ) );
	}

	public function test_entries_empty_state() {
		$this->assertStringContainsString( 'No titles or notes changed. Each page is listed with its own title and, when it has one, its excerpt.', $this->render() );
	}

	public function test_five_hundred_entries_stay_in_the_query_budget() {
		global $wpdb;
		if ( ! defined( 'SAVEQUERIES' ) ) {
			define( 'SAVEQUERIES', true ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- WordPress's own switch.
		}
		$ids  = self::factory()->post->create_many( 500, array( 'post_status' => 'draft' ) );
		$list = array();
		foreach ( $ids as $id ) {
			$list[ $id ] = array(
				'title' => 'T',
				'note'  => '',
			);
		}
		Settings::update( array( 'entries' => $list ) );
		$wpdb->queries = array();
		$html          = $this->render();
		$this->assertNotEmpty( $wpdb->queries );
		$this->assertLessThanOrEqual( 8, count( $wpdb->queries ) );
		$this->assertSame( 500, substr_count( $html, 'Not in the file now: Not published' ) );
	}

	public function test_extra_sections_warning_and_empty_state() {
		$html = $this->render();
		$this->assertStringContainsString( 'Everything here becomes public in llms.txt. Only add addresses anyone can open. The plugin does not visit them.', $html );
		$this->assertStringContainsString( 'No extra sections. Add one', $html );
	}

	public function test_five_sections_of_fifty_links_stay_in_the_query_budget() {
		global $wpdb;
		if ( ! defined( 'SAVEQUERIES' ) ) {
			define( 'SAVEQUERIES', true ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- WordPress's own switch.
		}
		$links = array();
		for ( $i = 1; $i <= 50; $i++ ) {
			$links[] = array(
				'title' => 'L' . $i,
				'url'   => 'https://a.example.org/' . $i,
				'note'  => '',
			);
		}
		$sections = array();
		for ( $i = 1; $i <= 5; $i++ ) {
			$sections[] = array(
				'heading' => 'S' . $i,
				'links'   => $links,
			);
		}
		$this->assertIsArray( Settings::update( array( 'sections' => $sections ) ) );
		$wpdb->queries = array();
		$html          = $this->render();
		$this->assertNotEmpty( $wpdb->queries );
		$this->assertLessThanOrEqual( 8, count( $wpdb->queries ) );
		$this->assertSame( 250, substr_count( $html, 'name="link-url"' ) - 2 );
	}

	public function test_archives_off_sentence_and_category_pre_ticked() {
		$html = $this->render();
		$this->assertStringContainsString( 'Archives are not listed.', $html );
		$this->assertMatchesRegularExpression( '/name="taxonomies" value="category"\s+checked/', $html );
		$this->assertStringNotContainsString( 'value="post_format"', $html );
	}

	public function test_archives_on_stays_in_the_query_budget() {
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
		global $wpdb;
		if ( ! defined( 'SAVEQUERIES' ) ) {
			define( 'SAVEQUERIES', true ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- WordPress's own switch.
		}
		$wpdb->queries = array();
		$html          = $this->render();
		$this->assertNotEmpty( $wpdb->queries );
		$this->assertLessThanOrEqual( 8, count( $wpdb->queries ) );
		$this->assertStringContainsString( 'No archive to list yet.', $html );
	}

	public function test_full_off_sentence() {
		$this->assertStringContainsString( 'llms-full.txt is off. A preview shows what would be public. Nothing is published until you switch it on.', $this->render() );
	}

	public function test_full_box_shows_the_live_state_and_fix_when_on() {
		$this->set_permalink_structure( '/%postname%/' );
		update_option( 'perfllms_full_on', '1' );
		Store::replace_full(
			array(
				'body'  => "# A\n",
				'pages' => 1,
			)
		);
		\Performant\LlmsTxt\Core\State::update(
			array(
				'live' => array(
					'full' => array(
						'state'  => 'file',
						'detail' => 'x',
						'time'   => 1700000000,
					),
				),
			)
		);
		$html = $this->render();
		$this->assertStringContainsString( 'Live state: A file is in the way', $html );
		$this->assertStringContainsString( esc_html( \Performant\LlmsTxt\LiveCheck::fix( 'full', 'file', 'x' ) ), $html );
	}

	public function test_full_box_shows_no_live_state_in_preview() {
		update_option( 'perfllms_full_on', '0' );
		Store::replace_full(
			array(
				'body'  => "# A\n",
				'pages' => 1,
			)
		);
		$this->assertStringNotContainsString( 'Live state', $this->render() );
	}

	public function test_a_one_megabyte_full_text_stays_in_the_query_budget() {
		global $wpdb;
		if ( ! defined( 'SAVEQUERIES' ) ) {
			define( 'SAVEQUERIES', true ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- WordPress's own switch.
		}
		update_option( 'perfllms_full_on', '1' );
		Store::replace_full(
			array(
				'body'  => str_repeat( str_repeat( 'x', 99 ) . "\n", 10486 ),
				'pages' => 5,
			)
		);
		$wpdb->queries = array();
		$html          = $this->render();
		$this->assertNotEmpty( $wpdb->queries );
		$this->assertLessThanOrEqual( 8, count( $wpdb->queries ) );
		$this->assertStringContainsString( 'id="perfllms-full-file"', $html );
	}
}
