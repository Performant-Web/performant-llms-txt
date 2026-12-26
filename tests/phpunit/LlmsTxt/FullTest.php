<?php
/**
 * Tests for the text of llms-full.txt (SPEC F12).
 *
 * @package Performant\LlmsTxt
 */

namespace Performant\LlmsTxt\Tests\LlmsTxt;

use Performant\LlmsTxt\LlmsTxt\Builder;
use Performant\LlmsTxt\LlmsTxt\Full;
use Performant\LlmsTxt\Markdown\Renderer;
use Performant\LlmsTxt\Listed;
use WP_UnitTestCase;

require_once dirname( __DIR__, 3 ) . '/tests/e2e/fixtures/llms-lab.php';

/**
 * Covers Full.
 */
class FullTest extends WP_UnitTestCase {

	public function set_up() {
		parent::set_up();
		delete_option( 'perfllms_settings' );
		update_option( 'blogname', 'Example' );
		update_option( 'blogdescription', 'A site' );
		$this->set_permalink_structure( '/%postname%/' );
		remove_all_filters( 'perfllms_max_full_bytes' );
	}

	private function page( string $title, string $content, array $extra = array() ): int {
		return self::factory()->post->create(
			$extra + array(
				'post_type'    => 'page',
				'post_title'   => $title,
				'post_content' => $content,
				'post_status'  => 'publish',
			)
		);
	}

	private function build(): array {
		$state = Builder::start();
		do {
			$result = Builder::step( $state, PHP_INT_MAX, INF );
			$state  = $result['state'];
		} while ( ! $result['done'] );
		$full = Full::start( $state );
		while ( ! $full['done'] ) {
			$full = Full::step( $full, INF );
			$this->assertLessThanOrEqual( 10, $full['handled'] );
		}
		return Full::finish( $full );
	}

	public function test_text_is_title_summary_then_each_copy() {
		$a   = $this->page( 'Alpha', '<p>One</p>' );
		$b   = $this->page( 'Beta', '<p>Two</p>' );
		$out = $this->build();
		$exp = "# Example\n\n> A site\n\n";
		$ids = array( $a, $b );
		usort(
			$ids,
			function ( $x, $y ) use ( $out ) {
				return strpos( $out['body'], get_post( $x )->post_title ) <=> strpos( $out['body'], get_post( $y )->post_title );
			}
		);
		foreach ( $ids as $id ) {
			$exp .= "---\n\n" . Renderer::copy( get_post( $id ) ) . "\n";
		}
		$this->assertSame( rtrim( $exp ) . "\n", $out['body'] );
		$this->assertSame( 2, $out['pages'] );
		$this->assertFalse( $out['capped'] );
	}

	public function test_unlisted_pages_are_not_in_it_and_the_user_comes_back() {
		$this->page( 'Open', '<p>Visible</p>' );
		$this->page( 'Draft', '<p>Secret</p>', array( 'post_status' => 'draft' ) );
		$this->page( 'Private', '<p>Secret</p>', array( 'post_status' => 'private' ) );
		$this->page( 'Locked', '<p>Secret</p>', array( 'post_password' => 'pw' ) );
		$admin = self::factory()->user->create( array( 'role' => 'administrator' ) );
		wp_set_current_user( $admin );
		$out = $this->build();
		$this->assertSame( $admin, get_current_user_id() );
		$this->assertStringContainsString( 'Visible', $out['body'] );
		$this->assertStringNotContainsString( 'Secret', $out['body'] );
		$this->assertSame( 1, $out['pages'] );
	}

	public function test_a_long_copy_stops_at_64_kb_on_a_whole_line() {
		$line = str_repeat( 'é', 40 ) . "\n";
		$cut  = Full::limit( str_repeat( $line, 2000 ) );
		$this->assertLessThanOrEqual( 65536, strlen( $cut ) );
		$this->assertStringEndsWith( "\n\n(This copy stops here. The page is longer.)\n", $cut );
		$this->assertTrue( mb_check_encoding( $cut, 'UTF-8' ) );
	}

	public function test_the_byte_limit_leaves_out_whole_pages() {
		add_filter(
			'perfllms_max_full_bytes',
			function () {
				return 5000;
			}
		);
		for ( $i = 1; $i <= 5; $i++ ) {
			$this->page( 'Page ' . $i, '<p>' . str_repeat( 'word ', 400 ) . '</p>' );
		}
		$out = $this->build();
		$this->assertTrue( $out['capped'] );
		$this->assertLessThanOrEqual( 5000, strlen( $out['body'] ) );
		$this->assertGreaterThan( 0, $out['pages'] );
		$this->assertLessThan( 5, $out['pages'] );
	}

	public function test_a_left_out_page_is_not_in_it() {
		$this->page( 'Open', '<p>Visible</p>' );
		$out_id = $this->page( 'Hidden', '<p>Left out text</p>' );
		Listed::leave_out( (string) $out_id );
		$out = $this->build();
		$this->assertStringContainsString( 'Visible', $out['body'] );
		$this->assertStringNotContainsString( 'Left out text', $out['body'] );
		$this->assertSame( 1, $out['pages'] );
	}

	/**
	 * Runs apart, so the constant stays local.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_a_noindex_page_is_not_in_it() {
		define( 'WPSEO_VERSION', '1' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals
		$this->page( 'Open', '<p>Visible</p>' );
		$no = $this->page( 'Noindexed', '<p>Noindex text</p>' );
		update_post_meta( $no, '_yoast_wpseo_meta-robots-noindex', '1' );
		$out = $this->build();
		$this->assertStringContainsString( 'Visible', $out['body'] );
		$this->assertStringNotContainsString( 'Noindex text', $out['body'] );
		$this->assertSame( 1, $out['pages'] );
	}

	public function test_hidden_content_stays_hidden_in_an_administrators_build() {
		$ids = perfllms_lab_seed();
		add_filter( 'the_content', 'perfllms_lab_members_only' );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$out = $this->build();
		remove_filter( 'the_content', 'perfllms_lab_members_only' );
		$this->assertNotEmpty( $ids['lab-members'] );
		$this->assertStringContainsString( 'Members only', $out['body'] );
		$this->assertStringNotContainsString( 'Lab members text', $out['body'] );
	}
}
