<?php
/**
 * Tests for the admin screen (SPEC F8, F2).
 *
 * @package Performant\LlmsTxt
 */

namespace Performant\LlmsTxt\Tests\Admin;

// phpcs:disable WordPress.WP.GlobalVariablesOverride -- the tests set the admin globals a page load would.

use Performant\LlmsTxt\Admin\Screen;
use Performant\LlmsTxt\Core\State;
use Performant\LlmsTxt\LlmsTxt\Store;
use WP_UnitTestCase;

/**
 * Covers Screen.
 */
class ScreenTest extends WP_UnitTestCase {

	public function set_up() {
		parent::set_up();
		delete_option( Store::OPTION );
		delete_option( State::OPTION );
		remove_all_filters( 'perfllms_capability' );
		$GLOBALS['submenu'] = array();
		$GLOBALS['menu']    = array();
		// The reads table is a real one here: Lifecycle::ensure_table() needs it created for real.
		remove_filter( 'query', array( $this, '_create_temporary_tables' ) );
		remove_filter( 'query', array( $this, '_drop_temporary_tables' ) );
		$this->drop_table();
	}

	public function tear_down() {
		$this->drop_table();
		parent::tear_down();
	}

	private function drop_table(): void {
		global $wpdb;
		$wpdb->query( 'DROP TABLE IF EXISTS `' . $wpdb->prefix . 'perfllms_reads`' ); // phpcs:ignore WordPress.DB
	}

	/**
	 * The capability our submenu entry asks for, or null when there is none.
	 */
	private function entry_capability(): ?string {
		foreach ( $GLOBALS['submenu']['options-general.php'] ?? array() as $item ) {
			if ( 'performant-llms-txt' === $item[2] ) {
				return $item[1];
			}
		}
		return null;
	}

	private function as_user( string $role ): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => $role ) ) );
	}

	private function menu(): void {
		set_current_screen( 'dashboard' );
		Screen::add_menu();
	}

	private function render(): string {
		ob_start();
		Screen::render();
		return (string) ob_get_clean();
	}

	public function test_administrator_has_the_submenu() {
		$this->as_user( 'administrator' );
		$this->menu();
		$this->assertSame( 'manage_options', $this->entry_capability() );
		$this->assertTrue( current_user_can( $this->entry_capability() ) );
	}

	public function test_subscriber_cannot_load_the_page() {
		$this->as_user( 'subscriber' );
		$this->menu();
		$GLOBALS['pagenow']     = 'options-general.php';
		$GLOBALS['plugin_page'] = 'performant-llms-txt';
		$GLOBALS['parent_file'] = 'options-general.php';
		$this->assertFalse( current_user_can( (string) $this->entry_capability() ) );
		$this->assertFalse( user_can_access_admin_page() );
	}

	public function test_filtered_capability_lets_an_editor_in() {
		add_filter( 'perfllms_capability', fn() => 'edit_posts' );
		$this->as_user( 'editor' );
		$this->menu();
		$this->assertSame( 'edit_posts', $this->entry_capability() );
		$this->assertTrue( current_user_can( (string) $this->entry_capability() ) );
	}

	public function test_empty_state() {
		$html = $this->render();
		$this->assertStringContainsString( 'No llms.txt yet. Build a preview to see exactly what would be public. Nothing is published until you switch it on.', $html );
		$this->assertStringContainsString( 'Build preview', $html );
		$this->assertStringNotContainsString( 'Rebuild now', $html );
	}

	public function test_stored_file_is_shown_escaped_once() {
		Store::replace(
			array(
				'body'  => "# Site & <b>\n",
				'built' => 1700000000,
				'total' => 3,
			)
		);
		$html = $this->render();
		$this->assertStringContainsString( "# Site &amp; &lt;b&gt;\n</textarea>", $html );
		$this->assertMatchesRegularExpression( '/Built [^<]+, 3 pages/', $html );
		$this->assertStringContainsString( 'Rebuild now', $html );
		$this->assertStringContainsString( 'readonly', $html );
	}

	public function test_fresh_state_renders_the_grey_header() {
		$html = $this->render();
		$this->assertStringContainsString( 'data-perfllms-notice', $html );
		$this->assertStringContainsString( 'notice-info', $html );
		$this->assertStringContainsString( 'Nothing is published yet.', $html );
	}

	public function test_a_visit_clears_table_error() {
		State::update( array( 'table_error' => 'Table is full' ) );
		Screen::visit();
		$this->assertSame( '', (string) State::value( 'table_error', '' ) );
	}

	public function test_script_only_on_our_screen() {
		$this->as_user( 'administrator' );
		$this->menu();
		$hook = get_plugin_page_hookname( 'performant-llms-txt', 'options-general.php' );
		Screen::enqueue( 'index.php' );
		$this->assertFalse( wp_script_is( Screen::SCRIPT, 'enqueued' ) );
		Screen::enqueue( $hook );
		$this->assertTrue( wp_script_is( Screen::SCRIPT, 'enqueued' ) );
	}
}
