<?php
/**
 * Tests for the Markdown copies tab (SPEC F4, F8).
 *
 * @package Performant\LlmsTxt
 */

namespace Performant\LlmsTxt\Tests\Admin;

// phpcs:disable WordPress.Security.NonceVerification.Recommended -- the tests set the tab a page load would.

use Performant\LlmsTxt\Admin\Screen;
use Performant\LlmsTxt\Core\Settings;
use Performant\LlmsTxt\Core\State;
use Performant\LlmsTxt\LlmsTxt\Store;
use WP_UnitTestCase;

/**
 * Covers Screen's markdown tab and views/markdown.php.
 */
class MarkdownTabTest extends WP_UnitTestCase {

	public function set_up() {
		parent::set_up();
		delete_option( Settings::OPTION );
		delete_option( Store::OPTION );
		delete_option( State::OPTION );
		delete_option( 'perfllms_md_on' );
		delete_option( 'perfllms_llms_on' );
		$this->set_permalink_structure( '/%postname%/' );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
	}

	public function tear_down() {
		$_GET = array();
		parent::tear_down();
	}

	private function render(): string {
		$_GET = array( 'tab' => 'markdown' );
		ob_start();
		Screen::render();
		return (string) ob_get_clean();
	}

	private function text( string $html ): string {
		return trim( (string) preg_replace( '/\s+/', ' ', wp_strip_all_tags( $html ) ) );
	}

	private function post( string $title, string $modified ): int {
		return self::factory()->post->create(
			array(
				'post_title'        => $title,
				'post_name'         => sanitize_title( $title ),
				'post_date'         => $modified,
				'post_date_gmt'     => $modified,
				'post_modified'     => $modified,
				'post_modified_gmt' => $modified,
			)
		);
	}

	public function test_tab_comes_after_llms() {
		$this->assertSame( array( 'llms', 'markdown', 'bots', 'reads' ), array_keys( Screen::tabs() ) );
		$this->assertSame( 'Markdown copies', Screen::tabs()['markdown'] );
	}

	public function test_off_shows_the_empty_text_with_the_newest_listed_post() {
		$this->post( 'Older', '2026-01-01 00:00:00' );
		$this->post( 'Newest', '2026-01-03 00:00:00' );
		$example = untrailingslashit( home_url() ) . '/newest.md';
		$html    = $this->render();
		$this->assertStringContainsString( 'data-perfllms-route="markdown"', $html );
		$this->assertMatchesRegularExpression( '/data-perfllms-field="on"\s*>/', $html );
		$this->assertStringContainsString( 'Publish a Markdown copy of every listed page', $html );
		$this->assertStringContainsString( '<a href="' . $example . '">', $html );
		$this->assertStringContainsString(
			'Markdown copies are off. When on, every listed page also answers at its address ending in .md, for example ' . $example . '. Each copy is made from the page as a logged-out visitor sees it.',
			$this->text( $html )
		);
	}

	public function test_off_without_a_listed_post_leaves_the_example_out() {
		$this->assertStringContainsString(
			'Markdown copies are off. When on, every listed page also answers at its address ending in .md. Each copy is made from the page as a logged-out visitor sees it.',
			$this->text( $this->render() )
		);
	}

	public function test_on_shows_the_example_and_the_live_state() {
		$this->post( 'Hello world', '2026-01-03 00:00:00' );
		update_option( 'perfllms_md_on', '1' );
		$html = $this->render();
		$this->assertMatchesRegularExpression( '/data-perfllms-field="on"\s+checked/', $html );
		$this->assertStringContainsString( 'Example: ' . untrailingslashit( home_url() ) . '/hello-world.md', $this->text( $html ) );
		$this->assertStringContainsString( 'Live state: Not checked Check live files', $this->text( $html ) );
		$this->assertStringNotContainsString( 'Markdown copies are off.', $html );
	}

	public function test_plain_permalinks_show_the_fix() {
		$this->set_permalink_structure( '' );
		$this->assertStringContainsString( 'Settings → Permalinks: choose any structure other than Plain', $this->text( $this->render() ) );
	}

	public function test_tab_stays_in_the_query_budget() {
		global $wpdb;
		if ( ! defined( 'SAVEQUERIES' ) ) {
			define( 'SAVEQUERIES', true ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- WordPress's own switch.
		}
		self::factory()->post->create_many( 30 );
		update_option( 'perfllms_md_on', '1' );
		$wpdb->queries = array();
		$this->render();
		$ours = array_filter(
			$wpdb->queries,
			static fn( $q ) => str_contains( (string) $q[2], 'Performant\\LlmsTxt' )
		);
		$this->assertLessThanOrEqual( 8, count( $ours ) );
	}
}
