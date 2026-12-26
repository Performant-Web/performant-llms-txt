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
use Performant\LlmsTxt\Lifecycle;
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

	public function test_every_tab_has_the_copy_diagnostics_foot() {
		foreach ( array( 'llms', 'markdown', 'bots', 'reads' ) as $tab ) {
			$_GET['tab'] = $tab;
			ob_start();
			Screen::render();
			$html = (string) ob_get_clean();
			$this->assertStringContainsString( 'Copy diagnostics</summary>', $html );
			$this->assertMatchesRegularExpression( '/<textarea[^>]* readonly[^>]*>### Environment/', $html );
		}
		unset( $_GET['tab'] );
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

	private function render_reads( array $get = array() ): string {
		$_GET = array_merge( array( 'tab' => 'reads' ), $get );
		if ( ! current_user_can( 'manage_options' ) ) {
			$this->as_user( 'administrator' );
		}
		ob_start();
		Screen::render();
		$_GET = array();
		return (string) ob_get_clean();
	}

	public function test_reads_tab_is_last() {
		$this->assertSame( 'reads', array_key_last( Screen::tabs() ) );
	}

	public function test_reads_tab_empty_state_and_note() {
		Lifecycle::ensure_table();
		$html = $this->render_reads();
		$this->assertStringContainsString( 'No listed AI bot has read llms.txt or a copy in this period.', $html );
		$this->assertStringContainsString( 'Reads answered by a cache or CDN', $html );
		$this->assertStringNotContainsString( '<table', $html );
		$this->assertStringContainsString( 'Last 30 days', $html );
	}

	public function test_reads_tab_with_rows_and_period() {
		global $wpdb;
		Lifecycle::ensure_table();
		$id = self::factory()->post->create( array( 'post_title' => 'Hello world' ) );
		$wpdb->insert( // phpcs:ignore WordPress.DB
			$wpdb->prefix . 'perfllms_reads',
			array(
				'read_at'   => gmdate( 'Y-m-d H:i:s' ),
				'bot'       => 'claudebot',
				'kind'      => 'md',
				'object_id' => $id,
				'status'    => 200,
			)
		);
		$html = $this->render_reads( array( 'days' => '7' ) );
		$this->assertSame( 2, substr_count( $html, '<table' ) );
		$this->assertStringContainsString( 'Hello world', $html );
		$this->assertMatchesRegularExpression( '/aria-current="page">Last 7 days/', $html );
		$this->assertStringContainsString( 'A bot is recognised by the name it sends', $html );
	}

	public function test_reads_tab_has_the_full_column_last_and_shows_full_only_rows() {
		global $wpdb;
		Lifecycle::ensure_table();
		$wpdb->insert( // phpcs:ignore WordPress.DB
			$wpdb->prefix . 'perfllms_reads',
			array(
				'read_at'   => gmdate( 'Y-m-d H:i:s' ),
				'bot'       => 'gptbot',
				'kind'      => 'full',
				'object_id' => 0,
				'status'    => 200,
			)
		);
		$html = $this->render_reads();
		// Only the By bot table: Most-read copies lists md reads, and there are none here.
		$this->assertSame( 1, substr_count( $html, '<table' ) );
		$this->assertStringNotContainsString( 'No listed AI bot has read', $html );
		$this->assertMatchesRegularExpression( '/<th scope="col">Last read<\/th>\s*<th scope="col">llms-full\.txt reads<\/th>/', $html );
	}

	public function test_reads_tab_with_10500_rows_stays_in_the_query_budget() {
		global $wpdb;
		if ( ! defined( 'SAVEQUERIES' ) ) {
			define( 'SAVEQUERIES', true ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- WordPress's own switch.
		}
		Lifecycle::ensure_table();
		$table = $wpdb->prefix . 'perfllms_reads';
		$now   = gmdate( 'Y-m-d H:i:s' );
		$ids   = self::factory()->post->create_many( 20 );
		for ( $chunk = 0; $chunk < 21; $chunk++ ) {
			$values = array();
			for ( $i = 0; $i < 500; $i++ ) {
				$values[] = $wpdb->prepare( '(%s,%s,%s,%d,200)', $now, 0 === $i % 2 ? 'gptbot' : 'claudebot', 'md', $ids[ $i % 20 ] );
			}
			$wpdb->query( "INSERT INTO `{$table}` (read_at,bot,kind,object_id,status) VALUES " . implode( ',', $values ) ); // phpcs:ignore WordPress.DB
		}
		$this->as_user( 'administrator' );
		$wpdb->queries = array();
		$html          = $this->render_reads();
		$this->assertLessThanOrEqual( 8, count( $wpdb->queries ) );
		$this->assertStringContainsString( '5,250', $html );
	}

	public function test_a_file_in_the_site_folder_shows_the_note_without_a_request() {
		require_once dirname( __DIR__, 3 ) . '/tests/e2e/fixtures/llms-lab.php';
		$requests = 0;
		add_filter(
			'pre_http_request',
			static function ( $pre ) use ( &$requests ) {
				++$requests;
				return $pre;
			}
		);
		$this->assertStringNotContainsString( 'data-perfllms-notice="file"', $this->render() );

		perfllms_lab_file( 'llms.txt', true );
		$html = $this->render();
		perfllms_lab_live_off();
		$this->assertStringContainsString( 'data-perfllms-notice="file"', $html );
		$this->assertStringContainsString( 'A file named llms.txt is in your site folder: ', $html );
		$this->assertStringContainsString( 'The web server answers with that file and never asks WordPress.', $html );
		$this->assertStringContainsString( 'Check live files', $html );

		Lifecycle::ensure_site();
		self::factory()->post->create( array( 'post_status' => 'publish' ) );
		$this->assertSame( 0, $requests );
	}
}
