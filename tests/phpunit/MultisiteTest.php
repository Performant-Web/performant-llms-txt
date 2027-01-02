<?php
/**
 * The multisite group: every site on its own (SPEC §11, §12).
 *
 * @package Performant\LlmsTxt
 */

namespace Performant\LlmsTxt\Tests;

require_once dirname( __DIR__, 2 ) . '/tests/e2e/fixtures/llms-lab.php';

use Performant\LlmsTxt\Admin\Screen;
use Performant\LlmsTxt\Core\Settings;
use Performant\LlmsTxt\Lifecycle;
use Performant\LlmsTxt\LiveCheck;
use Performant\LlmsTxt\LlmsTxt\Builder;
use Performant\LlmsTxt\LlmsTxt\Store;
use Performant\LlmsTxt\Reads;
use Performant\LlmsTxt\Router;
use WP_UnitTestCase;

/**
 * A sub-folder network: the main site, /shop/ and /blog/.
 */
class MultisiteTest extends WP_UnitTestCase {

	/**
	 * The /shop/ site's ID.
	 *
	 * @var int
	 */
	private $shop = 0;

	/**
	 * The /blog/ site's ID.
	 *
	 * @var int
	 */
	private $blog = 0;

	public function set_up() {
		parent::set_up();
		if ( ! is_multisite() ) {
			$this->markTestSkipped( 'Multisite only.' );
		}
		$this->set_permalink_structure( '/%postname%/' );
	}

	/**
	 * Make the /shop/ and /blog/ sites. Not in set_up(): the lazy-table test commits DDL, which would keep them.
	 */
	private function network(): void {
		$this->shop = self::factory()->blog->create( array( 'path' => '/shop/' ) );
		$this->blog = self::factory()->blog->create( array( 'path' => '/blog/' ) );
		foreach ( array( $this->shop, $this->blog ) as $id ) {
			switch_to_blog( $id );
			$this->set_permalink_structure( '/%postname%/' );
			restore_current_blog();
		}
	}

	public function tear_down() {
		perfllms_lab_live_robots( 'off' );
		remove_all_filters( 'pre_http_request' );
		parent::tear_down();
	}

	/**
	 * Run a callback on a site.
	 *
	 * @param int      $id Site ID.
	 * @param callable $callback The callback.
	 * @return mixed
	 */
	private function on( int $id, callable $callback ) {
		switch_to_blog( $id );
		try {
			return $callback();
		} finally {
			restore_current_blog();
		}
	}

	/**
	 * What a site stores of ours.
	 *
	 * @param int $id Site ID.
	 * @return array<string,mixed>
	 */
	private function snapshot( int $id ): array {
		return $this->on(
			$id,
			static fn() => array(
				get_option( 'perfllms_llms_on', 'none' ),
				get_option( 'perfllms_file', 'none' ),
				get_option( 'perfllms_settings', 'none' ),
			)
		);
	}

	public function test_one_site_changes_leave_the_others_alone(): void {
		$this->network();
		$main_before = $this->snapshot( get_current_blog_id() );
		$blog_before = $this->snapshot( $this->blog );

		$this->on(
			$this->blog,
			function () use ( &$left ) {
				$left = self::factory()->post->create( array( 'post_title' => 'Left out' ) );
				Settings::update( array( 'left_out' => array( $left ) ) );
			}
		);
		$blog_before = $this->snapshot( $this->blog );

		$this->on(
			$this->shop,
			static function () {
				update_option( 'perfllms_llms_on', '1' );
				Store::replace( Builder::build() );
			}
		);

		$this->assertSame( '1', $this->snapshot( $this->shop )[0] );
		$this->assertSame( $main_before, $this->snapshot( get_current_blog_id() ) );
		$this->assertSame( $blog_before, $this->snapshot( $this->blog ) );
		$this->assertSame( array(), $this->on( $this->shop, static fn() => Settings::get()['left_out'] ) );
		$this->assertSame( array( $left ), $this->on( $this->blog, static fn() => Settings::get()['left_out'] ) );
	}

	public function test_the_file_answers_under_its_own_folder(): void {
		$this->network();
		$this->on(
			$this->shop,
			function () {
				update_option( 'perfllms_llms_on', '1' );
				Store::replace( Builder::build() );
				$body   = Store::get()['body'];
				$answer = Router::answer_for( 'GET', '/shop/llms.txt', array() );
				// Null for plain permalinks, another path, or a missing or held file: say which one was true here.
				$this->assertNotNull(
					$answer,
					sprintf(
						'No answer on site %d: permalink_structure=%s, home=%s, llms_on=%s, stored file=%s.',
						get_current_blog_id(),
						wp_json_encode( get_option( 'permalink_structure' ) ),
						home_url( '/' ),
						wp_json_encode( get_option( 'perfllms_llms_on' ) ),
						null === Store::get() ? 'none' : ( empty( Store::get()['held'] ) ? 'kept' : 'held' )
					)
				);
				$this->assertSame( 200, $answer['status'] );
				$this->assertSame( $body, $answer['body'] );
				$this->assertNull( Router::answer_for( 'GET', '/blog/llms.txt', array() ) );
				$this->assertNull( Router::answer_for( 'GET', '/llms.txt', array() ) );
			}
		);
		$this->on(
			$this->blog,
			function () {
				update_option( 'perfllms_llms_on', '0' );
				$this->assertNull( Router::answer_for( 'GET', '/blog/llms.txt', array() ) );
			}
		);
	}

	public function test_copy_addresses_sit_under_the_site_folder(): void {
		$this->network();
		$this->on(
			$this->shop,
			function () {
				$post = get_post( self::factory()->post->create( array( 'post_name' => 'hello' ) ) );
				$this->assertSame( home_url( '/hello.md' ), Router::copy_url( $post ) );
				$this->assertStringEndsWith( '/shop/hello.md', Router::copy_url( $post ) );

				$front = get_post( self::factory()->post->create( array( 'post_type' => 'page' ) ) );
				update_option( 'show_on_front', 'page' );
				update_option( 'page_on_front', $front->ID );
				$this->assertSame( home_url( '/index.md' ), Router::copy_url( $front ) );
				$this->assertStringEndsWith( '/shop/index.md', Router::copy_url( $front ) );
			}
		);
	}

	public function test_bot_rules_are_not_at_the_root_except_on_the_main_site(): void {
		$this->network();
		$robots_for = function ( string $mode ): array {
			Settings::update( array( 'blocked' => array( 'gptbot' ) ) );
			update_option( 'perfllms_llms_on', '1' );
			perfllms_lab_live_robots( $mode );
			remove_all_filters( 'pre_http_request' );
			add_filter( 'pre_http_request', 'perfllms_lab_http', 10, 3 );
			return LiveCheck::run()['robots'];
		};

		$shop = $this->on( $this->shop, fn() => $robots_for( 'no-block' ) );
		$this->assertSame( 'not_root', $shop['state'] );
		$this->assertSame( ( is_ssl() ? 'https' : 'http' ) . '://' . wp_parse_url( get_home_url( $this->shop ), PHP_URL_HOST ) . '/robots.txt', $shop['detail'] );

		$main = $robots_for( 'live' );
		$this->assertSame( 'live', $main['state'] );
	}

	public function test_a_site_never_set_up_stays_untouched_until_its_screen_opens(): void {
		global $wpdb;
		remove_filter( 'query', array( $this, '_create_temporary_tables' ) );
		remove_filter( 'query', array( $this, '_drop_temporary_tables' ) );
		$active = (array) get_site_option( 'active_sitewide_plugins', array() );
		unset( $active[ plugin_basename( PERFLLMS_FILE ) ] );
		update_site_option( 'active_sitewide_plugins', $active );

		$id = self::factory()->blog->create( array( 'path' => '/lazy/' ) );
		switch_to_blog( $id );
		$this->set_permalink_structure( '/%postname%/' );
		$table  = $wpdb->prefix . Lifecycle::TABLE;
		$exists = static fn() => $table === $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) ); // phpcs:ignore WordPress.DB

		$this->assertFalse( $exists() );
		$this->assertFalse( get_option( 'perfllms_db_version', false ) );

		ob_start();
		$this->assertNull( Router::answer_for( 'GET', '/lazy/llms.txt', array() ) );
		Reads::record( 'llms', 0, 200, 'Mozilla/5.0 (compatible; GPTBot/1.2; +https://openai.com/gptbot)' );
		$printed = ob_get_clean();
		$this->assertSame( '', $printed );
		$this->assertFalse( $exists() );
		$this->assertFalse( get_option( 'perfllms_db_version', false ) );

		Screen::visit();
		$this->assertTrue( $exists() );
		$this->assertSame( '1', (string) get_option( 'perfllms_db_version' ) );

		$wpdb->query( "DROP TABLE IF EXISTS `{$table}`" ); // phpcs:ignore WordPress.DB
		$wpdb->query( 'COMMIT' ); // phpcs:ignore WordPress.DB -- DDL committed earlier.
		restore_current_blog();
		wp_delete_site( $id );
		$wpdb->query( 'COMMIT' ); // phpcs:ignore WordPress.DB -- Keep nothing of the site.
	}

	public function test_a_read_lands_in_its_own_sites_table(): void {
		$this->network();
		global $wpdb;
		$count = static function () use ( $wpdb ): int {
			return (int) $wpdb->get_var( 'SELECT COUNT(*) FROM `' . $wpdb->prefix . Lifecycle::TABLE . '`' ); // phpcs:ignore WordPress.DB
		};
		Lifecycle::ensure_table();
		$main_before = $count();
		$this->on(
			$this->shop,
			function () use ( $count ) {
				Lifecycle::ensure_table();
				$this->assertSame( 0, $count() );
				Reads::record( 'llms', 0, 200, 'Mozilla/5.0 (compatible; GPTBot/1.2; +https://openai.com/gptbot)' );
				$this->assertSame( 1, $count() );
			}
		);
		$this->assertSame( $main_before, $count() );
	}
}
